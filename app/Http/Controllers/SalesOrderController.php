<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sales orders (session 8: draft stage; session 9 adds confirm/cancel).
 *
 * Drafts can be created, edited and deleted, and move no stock. A draft
 * may exceed current stock — the form only shows stock as a hint; the
 * oversell block belongs to confirmation (session 9), when stock would
 * actually leave. The total is always computed server-side from the line
 * items; any client-sent total/status/code is ignored.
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

        $salesOrders = SalesOrder::query()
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
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('sales-orders/index', [
            'salesOrders' => $salesOrders,
            'filters' => ['search' => $search, 'status' => $status],
            'statuses' => SalesOrder::STATUSES,
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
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
        $salesOrder->load(['customer', 'items.product', 'creator:id,name']);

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
            // it; overselling is blocked at confirmation (session 9).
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
