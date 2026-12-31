<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockMovement;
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
 * Sales orders (sessions 8–10).
 *
 * Drafts can be created, edited and deleted, and move no stock; a draft
 * may exceed current stock (the form only shows stock as a hint).
 * Confirming a draft is where overselling is blocked: every line is
 * checked against derived stock first, and only then does stock leave,
 * one `out` stock_movement per line item (stock is derived from
 * movements, never a column). Completing a confirmed order changes only
 * the status; cancelling a confirmed order writes reversal `in`
 * movements. Every transition runs in a transaction with the SO row
 * locked and the status re-checked inside the lock, so a double click
 * or a second tab can never move stock twice. The total is always
 * computed server-side from the line items; any client-sent
 * total/status/code is ignored.
 */
class SalesOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        if (! in_array($status, SalesOrder::STATUSES, true)) {
            $status = '';
        }

        $salesOrders = $this->filteredQuery($search, $status)
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('sales-orders/index', [
            'salesOrders' => $salesOrders,
            'filters' => ['search' => $search, 'status' => $status],
            'statuses' => SalesOrder::STATUSES,
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    /** CSV export of the filtered list. Read-only, so viewer may export too. */
    public function export(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        if (! in_array($status, SalesOrder::STATUSES, true)) {
            $status = '';
        }

        return CsvExport::download(
            'sales-orders',
            ['Code', 'Order date', 'Customer', 'Status', 'Items', 'Total', 'Notes'],
            $this->filteredQuery($search, $status),
            fn (SalesOrder $o) => [
                $o->code, $o->order_date?->toDateString(), $o->customer?->name,
                $o->status, $o->items_count, CsvExport::money($o->total), $o->notes,
            ],
        );
    }

    private function filteredQuery(string $search, string $status): Builder
    {
        return SalesOrder::query()
            ->with('customer:id,name')
            ->withCount('items')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('order_date')
            ->orderByDesc('id');
    }

    public function create(): Response
    {
        return Inertia::render('sales-orders/create', $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateSalesOrder($request);

        $salesOrder = $this->createWithGeneratedCode($request, $data);

        return redirect()->route('sales-orders.show', $salesOrder)
            ->with('success', "Sales order {$salesOrder->code} created as draft. Stock moves when it is confirmed.");
    }

    public function show(Request $request, SalesOrder $salesOrder): Response
    {
        $salesOrder->load(['customer', 'items.product', 'creator:id,name', 'invoice.payments']);

        return Inertia::render('sales-orders/show', [
            'salesOrder' => $salesOrder,
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    public function edit(SalesOrder $salesOrder): Response|RedirectResponse
    {
        if ($salesOrder->status !== 'draft') {
            return $this->notDraftRedirect($salesOrder, 'edited');
        }

        $salesOrder->load('items');

        return Inertia::render('sales-orders/edit', [
            ...$this->formOptions(),
            'salesOrder' => $salesOrder,
        ]);
    }

    public function update(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        if ($salesOrder->status !== 'draft') {
            return $this->notDraftRedirect($salesOrder, 'edited');
        }

        $data = $this->validateSalesOrder($request);

        DB::transaction(function () use ($salesOrder, $data) {
            $salesOrder->update([
                'customer_id' => $data['customer_id'],
                'order_date' => $data['order_date'],
                'notes' => $data['notes'] ?? null,
                'total' => $this->totalFromItems($data['items']),
            ]);
            $salesOrder->items()->delete();
            $salesOrder->items()->createMany($data['items']);
        });

        return redirect()->route('sales-orders.show', $salesOrder)
            ->with('success', "Sales order {$salesOrder->code} updated.");
    }

    public function destroy(SalesOrder $salesOrder): RedirectResponse
    {
        if ($salesOrder->status !== 'draft') {
            return $this->notDraftRedirect($salesOrder, 'deleted');
        }

        $code = $salesOrder->code;
        $salesOrder->delete(); // line items cascade on delete

        return redirect()->route('sales-orders.index')
            ->with('success', "Draft sales order {$code} deleted.");
    }

    /**
     * Confirm a draft: oversell check first, then stock goes out.
     *
     * Every line is checked against derived current stock before anything
     * moves; if any line is short, the whole confirmation is refused —
     * status stays draft, zero movements, nothing changes (atomic).
     */
    public function confirm(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        [$ok, $message] = DB::transaction(function () use ($request, $salesOrder) {
            // Lock + re-read inside the transaction: a double click or a
            // second tab sees the new status and cannot take stock twice.
            $order = SalesOrder::whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== 'draft') {
                return [false, "{$order->code} is already {$order->status} and cannot be confirmed again. No stock was moved."];
            }

            $order->load(['items.product', 'customer:id,name']);
            // Lock product rows (in id order) so a concurrent adjustment or
            // order confirmation can't change stock between check and move.
            Product::whereIn('id', $order->items->pluck('product_id'))
                ->orderBy('id')->lockForUpdate()->get();

            $shortfalls = [];
            foreach ($order->items as $item) {
                $available = (int) $item->product->stockMovements()->sum('quantity');
                if ($available < $item->quantity) {
                    $shortfalls[] = "{$item->product->name}: {$item->quantity} requested, {$available} available";
                }
            }
            if ($shortfalls !== []) {
                return [false, "Cannot confirm {$order->code}: not enough stock — ".implode('; ', $shortfalls)
                    .'. Nothing was changed and the order stays draft. Edit the quantities or receive more stock first.'];
            }

            foreach ($order->items as $item) {
                StockMovement::create([
                    'product_id' => $item->product_id,
                    'type' => 'out',
                    'quantity' => -$item->quantity,
                    'reference_type' => 'sales_order',
                    'reference_id' => $order->id,
                    'note' => "{$order->code} confirmed — {$order->customer->name}",
                    'created_by' => $request->user()->id,
                ]);
            }
            $order->update(['status' => 'confirmed']);

            return [true, "{$order->code} confirmed — stock issued and movement rows logged."];
        });

        return redirect()->route('sales-orders.show', $salesOrder)
            ->with($ok ? 'success' : 'error', $message);
    }

    /** Complete a confirmed order: status only, stock already left. */
    public function complete(SalesOrder $salesOrder): RedirectResponse
    {
        [$ok, $message] = DB::transaction(function () use ($salesOrder) {
            $order = SalesOrder::whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== 'confirmed') {
                return [false, "{$order->code} is {$order->status} and cannot be completed. Only confirmed sales orders can be completed."];
            }

            $order->update(['status' => 'completed']);

            return [true, "{$order->code} completed."];
        });

        return redirect()->route('sales-orders.show', $salesOrder)
            ->with($ok ? 'success' : 'error', $message);
    }

    /**
     * Cancel a draft (no stock effect) or a confirmed order (reversal `in`
     * movements putting the issued stock back).
     */
    public function cancel(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        [$ok, $message] = DB::transaction(function () use ($request, $salesOrder) {
            $order = SalesOrder::whereKey($salesOrder->id)->lockForUpdate()->firstOrFail();

            if ($order->status === 'draft') {
                $order->update(['status' => 'cancelled']);

                return [true, "Draft {$order->code} cancelled. No stock had moved."];
            }

            if ($order->status !== 'confirmed') {
                return [false, "{$order->code} is {$order->status} and cannot be cancelled."];
            }

            // An invoiced order is a receivable: cancelling it would
            // strand the invoice (and any payments on it).
            $invoice = $order->invoice()->first();
            if ($invoice) {
                return [false, "Cannot cancel {$order->code}: invoice {$invoice->code} has already been generated from it. The invoice must be dealt with first — nothing was changed."];
            }

            $order->load('items');
            foreach ($order->items as $item) {
                StockMovement::create([
                    'product_id' => $item->product_id,
                    'type' => 'in',
                    'quantity' => $item->quantity,
                    'reference_type' => 'sales_order',
                    'reference_id' => $order->id,
                    'note' => "{$order->code} cancelled — stock reversal",
                    'created_by' => $request->user()->id,
                ]);
            }
            $order->update(['status' => 'cancelled']);

            return [true, "{$order->code} cancelled — issued stock returned with movement rows."];
        });

        return redirect()->route('sales-orders.show', $salesOrder)
            ->with($ok ? 'success' : 'error', $message);
    }

    private function notDraftRedirect(SalesOrder $salesOrder, string $verb): RedirectResponse
    {
        return redirect()->route('sales-orders.show', $salesOrder)->with(
            'error',
            "{$salesOrder->code} is {$salesOrder->status} and can no longer be {$verb}. Only draft sales orders can be changed."
        );
    }

    /** @return array{customers: mixed, products: mixed} */
    private function formOptions(): array
    {
        return [
            'customers' => Customer::orderBy('name')->get(['id', 'name']),
            // current_stock rides along as a hint only — drafts may exceed
            // it; overselling is blocked at confirmation.
            'products' => Product::withCurrentStock()->orderBy('name')
                ->get(['id', 'sku', 'name', 'selling_price', 'reorder_level']),
        ];
    }

    private function validateSalesOrder(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')],
            'order_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            // One row per product: increase the quantity instead of adding
            // the same product twice (keeps unit price unambiguous).
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ], [
            'items.required' => 'Add at least one line item.',
            'items.min' => 'Add at least one line item.',
            'items.*.product_id.distinct' => 'Each product can only appear once — increase its quantity instead.',
            'items.*.quantity.min' => 'Quantity must be at least 1.',
            'items.*.unit_price.min' => 'Unit price cannot be negative.',
        ]);
    }

    private function totalFromItems(array $items): float
    {
        return collect($items)->sum(fn ($item) => $item['quantity'] * (float) $item['unit_price']);
    }

    /**
     * Generate the next SO-YYYY-NNN code (same format as the seeder) inside
     * a transaction, retrying if a concurrent create grabbed the code first
     * (the unique index on `code` is the final guard).
     */
    private function createWithGeneratedCode(Request $request, array $data): SalesOrder
    {
        $year = (int) date('Y', strtotime($data['order_date']));
        $prefix = "SO-{$year}-";

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($request, $data, $prefix) {
                    $lastSuffix = SalesOrder::query()
                        ->where('code', 'like', $prefix.'%')
                        ->lockForUpdate()
                        ->pluck('code')
                        ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
                        ->max() ?? 0;

                    $salesOrder = SalesOrder::create([
                        'code' => sprintf('%s%03d', $prefix, $lastSuffix + 1),
                        'customer_id' => $data['customer_id'],
                        'order_date' => $data['order_date'],
                        'notes' => $data['notes'] ?? null,
                        'status' => 'draft',
                        'total' => $this->totalFromItems($data['items']),
                        'created_by' => $request->user()->id,
                    ]);
                    $salesOrder->items()->createMany($data['items']);

                    return $salesOrder;
                });
            } catch (QueryException $e) {
                if ($attempt >= 5 || ! $this->isUniqueViolation($e)) {
                    throw $e;
                }
            }
        }
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        // MySQL 1062, SQLite 19 (SQLSTATE 23000 for both).
        return in_array($e->getCode(), ['23000', 23000], true)
            || str_contains(strtolower($e->getMessage()), 'unique');
    }
}
