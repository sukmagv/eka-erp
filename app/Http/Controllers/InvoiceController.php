<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesOrder;
use App\Support\CsvExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Invoices & payments (session 10) — closing the core loop.
 *
 * An invoice is generated from a confirmed or completed sales order
 * (one per order, enforced by a unique index), snapshotting the order
 * total. Payment status (unpaid | partial | paid) is always derived
 * from the sum of payments, never stored. Recording a payment runs in
 * a transaction with the invoice row locked and the remaining balance
 * re-checked inside the lock, so concurrent payments can never
 * overpay an invoice.
 */
class InvoiceController extends Controller
{
    public const PAYMENT_STATUSES = ['unpaid', 'partial', 'paid'];

    public const METHODS = ['transfer', 'cash', 'card'];

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        if (! in_array($status, self::PAYMENT_STATUSES, true)) {
            $status = '';
        }

        $invoices = $this->filteredQuery($search, $status)
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('invoices/index', [
            'invoices' => $invoices,
            'filters' => ['search' => $search, 'status' => $status],
            'statuses' => self::PAYMENT_STATUSES,
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    /** CSV export of the filtered list. Read-only, so viewer may export too. */
    public function export(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        if (! in_array($status, self::PAYMENT_STATUSES, true)) {
            $status = '';
        }

        return CsvExport::download(
            'invoices',
            ['Invoice', 'Sales order', 'Customer', 'Issued', 'Due date', 'Total', 'Paid', 'Remaining', 'Payment status', 'Overdue'],
            $this->filteredQuery($search, $status),
            fn (Invoice $i) => [
                $i->code, $i->salesOrder?->code, $i->salesOrder?->customer?->name,
                $i->created_at?->toDateString(), $i->due_date?->toDateString(),
                CsvExport::money($i->total), CsvExport::money($i->amount_paid),
                CsvExport::money($i->amount_remaining), $i->payment_status,
                $i->is_overdue ? 'yes' : 'no',
            ],
        );
    }

    private function filteredQuery(string $search, string $status): Builder
    {
        return Invoice::query()
            ->with(['salesOrder:id,code,customer_id', 'salesOrder.customer:id,name', 'payments'])
            ->withSum('payments', 'amount')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                        ->orWhereHas('salesOrder', fn ($s) => $s->where('code', 'like', "%{$search}%"))
                        ->orWhereHas('salesOrder.customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            // Payment status is derived, so filter on the payments sum:
            // unpaid = nothing paid, partial = some but not all,
            // paid = payments cover the total.
            ->when($status === 'unpaid', fn ($q) => $q->whereDoesntHave('payments'))
            ->when($status === 'partial', fn ($q) => $q
                ->whereHas('payments')
                ->whereRaw('(select coalesce(sum(amount), 0) from payments where payments.invoice_id = invoices.id) < invoices.total'))
            ->when($status === 'paid', fn ($q) => $q
                ->whereRaw('(select coalesce(sum(amount), 0) from payments where payments.invoice_id = invoices.id) >= invoices.total'))
            ->orderByDesc('id');
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        $invoice->load([
            'salesOrder.customer',
            'salesOrder.items.product',
            'payments' => fn ($q) => $q->orderBy('paid_at')->orderBy('id'),
        ]);

        return Inertia::render('invoices/show', [
            'invoice' => $invoice,
            'methods' => self::METHODS,
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    /**
     * Generate the invoice for a confirmed/completed sales order.
     * Double-generate safe: the SO row is locked, an existing invoice
     * redirects to itself, and the unique index is the final guard.
     */
    public function generate(SalesOrder $salesOrder): RedirectResponse
    {
        [$invoice, $ok, $message] = DB::transaction(function () use ($salesOrder) {
            $order = SalesOrder::whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();

            $existing = Invoice::where('sales_order_id', $order->id)->first();
            if ($existing) {
                return [$existing, false, "{$order->code} already has invoice {$existing->code} — one invoice per sales order."];
            }

            if (! in_array($order->status, ['confirmed', 'completed'], true)) {
                return [null, false, "Cannot invoice {$order->code}: it is {$order->status}. Only confirmed or completed sales orders can be invoiced."];
            }

            $invoice = $this->createWithGeneratedCode($order);

            return [$invoice, true, "Invoice {$invoice->code} generated from {$order->code} — due ".$invoice->due_date->format('d M Y').'.'];
        });

        if ($invoice) {
            return redirect()->route('invoices.show', $invoice)
                ->with($ok ? 'success' : 'error', $message);
        }

        return redirect()->route('sales-orders.show', $salesOrder)->with('error', $message);
    }

    /**
     * Record a payment. Overpayment is refused inside the lock, naming
     * the remaining balance; a fully-paid invoice takes no more.
     */
    public function storePayment(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'paid_at' => ['required', 'date'],
            'method' => ['required', Rule::in(self::METHODS)],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.gt' => 'Payment amount must be more than zero.',
        ]);

        [$ok, $message] = DB::transaction(function () use ($invoice, $data) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $paid = (float) $locked->payments()->sum('amount');
            $remaining = round((float) $locked->total - $paid, 2);

            if ($remaining <= 0) {
                return [false, "{$locked->code} is already paid in full — no further payment can be recorded."];
            }

            if ((float) $data['amount'] > $remaining) {
                return [false, 'Payment of Rp '.number_format((float) $data['amount'], 0, ',', '.')
                    .' exceeds the remaining balance of Rp '.number_format($remaining, 0, ',', '.')
                    ." on {$locked->code}. Nothing was recorded."];
            }

            Payment::create([
                'invoice_id' => $locked->id,
                'amount' => $data['amount'],
                'method' => $data['method'],
                'note' => $data['note'] ?? null,
                'paid_at' => $data['paid_at'],
            ]);

            $newRemaining = round($remaining - (float) $data['amount'], 2);
            $status = $newRemaining <= 0 ? 'paid in full' : 'partially paid — Rp '.number_format($newRemaining, 0, ',', '.').' remaining';

            return [true, "Payment recorded on {$locked->code} — invoice is now {$status}."];
        });

        return redirect()->route('invoices.show', $invoice)
            ->with($ok ? 'success' : 'error', $message);
    }

    /**
     * Next INV-YYYY-NNN code (same format as the seeder; the year follows
     * the issue date, i.e. today), retrying if a concurrent generate
     * grabbed the code first.
     */
    private function createWithGeneratedCode(SalesOrder $order): Invoice
    {
        $prefix = 'INV-'.now()->format('Y').'-';

        for ($attempt = 1; ; $attempt++) {
            try {
                $lastSuffix = Invoice::query()
                    ->where('code', 'like', $prefix.'%')
                    ->lockForUpdate()
                    ->pluck('code')
                    ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
                    ->max() ?? 0;

                return Invoice::create([
                    'code' => sprintf('%s%03d', $prefix, $lastSuffix + 1),
                    'sales_order_id' => $order->id,
                    'total' => $order->total,
                    // Seeded convention: due 14 days after issue.
                    'due_date' => now()->addDays(14)->toDateString(),
                ]);
            } catch (QueryException $e) {
                if ($attempt >= 5 || ! $this->isUniqueViolation($e)) {
                    throw $e;
                }
            }
        }
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return in_array($e->getCode(), ['23000', 23000], true)
            || str_contains(strtolower($e->getMessage()), 'unique');
    }
}
