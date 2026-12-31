<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Purchase orders (session 6: draft stage).
 *
 * Drafts can be created, edited and deleted. Confirming/cancelling a PO —
 * the part that moves stock — is session 7, so non-draft orders (the seeded
 * confirmed/completed ones) are read-only here. The total is always computed
 * server-side from the line items; any client-sent total/status/code is
 * ignored.
 */
class PurchaseOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        if (! in_array($status, PurchaseOrder::STATUSES, true)) {
            $status = '';
        }

        $purchaseOrders = PurchaseOrder::query()
            ->with('supplier:id,name')
            ->withCount('items')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('code', 'like', "%{$search}%")
                        ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('purchase-orders/index', [
            'purchaseOrders' => $purchaseOrders,
            'filters' => ['search' => $search, 'status' => $status],
            'statuses' => PurchaseOrder::STATUSES,
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('purchase-orders/create', $this->formOptions());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePurchaseOrder($request);

        $purchaseOrder = $this->createWithGeneratedCode($request, $data);

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('success', "Purchase order {$purchaseOrder->code} created as draft. Stock moves when it is confirmed (session 7).");
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): Response
    {
        $purchaseOrder->load(['supplier', 'items.product', 'creator:id,name']);

        return Inertia::render('purchase-orders/show', [
            'purchaseOrder' => $purchaseOrder,
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    public function edit(PurchaseOrder $purchaseOrder): Response|RedirectResponse
    {
        if ($purchaseOrder->status !== 'draft') {
            return $this->notDraftRedirect($purchaseOrder, 'edited');
        }

        $purchaseOrder->load('items');

        return Inertia::render('purchase-orders/edit', [
            ...$this->formOptions(),
            'purchaseOrder' => $purchaseOrder,
        ]);
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        if ($purchaseOrder->status !== 'draft') {
            return $this->notDraftRedirect($purchaseOrder, 'edited');
        }

        $data = $this->validatePurchaseOrder($request);

        DB::transaction(function () use ($purchaseOrder, $data) {
            $purchaseOrder->update([
                'supplier_id' => $data['supplier_id'],
                'order_date' => $data['order_date'],
                'notes' => $data['notes'] ?? null,
                'total' => $this->totalFromItems($data['items']),
            ]);
            $purchaseOrder->items()->delete();
            $purchaseOrder->items()->createMany($data['items']);
        });

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('success', "Purchase order {$purchaseOrder->code} updated.");
    }

    public function destroy(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        if ($purchaseOrder->status !== 'draft') {
            return $this->notDraftRedirect($purchaseOrder, 'deleted');
        }

        $code = $purchaseOrder->code;
        $purchaseOrder->delete(); // line items cascade on delete

        return redirect()->route('purchase-orders.index')
            ->with('success', "Draft purchase order {$code} deleted.");
    }

    private function notDraftRedirect(PurchaseOrder $purchaseOrder, string $verb): RedirectResponse
    {
        return redirect()->route('purchase-orders.show', $purchaseOrder)->with(
            'error',
            "{$purchaseOrder->code} is {$purchaseOrder->status} and can no longer be {$verb}. Only draft purchase orders can be changed."
        );
    }

    /** @return array{suppliers: mixed, products: mixed} */
    private function formOptions(): array
    {
        return [
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'products' => Product::orderBy('name')->get(['id', 'sku', 'name', 'cost_price']),
        ];
    }

    private function validatePurchaseOrder(Request $request): array
    {
        return $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'order_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            // One row per product: increase the quantity instead of adding
            // the same product twice (keeps unit cost unambiguous).
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ], [
            'items.required' => 'Add at least one line item.',
            'items.min' => 'Add at least one line item.',
            'items.*.product_id.distinct' => 'Each product can only appear once — increase its quantity instead.',
            'items.*.quantity.min' => 'Quantity must be at least 1.',
            'items.*.unit_cost.min' => 'Unit cost cannot be negative.',
        ]);
    }

    private function totalFromItems(array $items): float
    {
        return collect($items)->sum(fn ($item) => $item['quantity'] * (float) $item['unit_cost']);
    }

    /**
     * Generate the next PO-YYYY-NNN code (same format as the seeder) inside
     * a transaction, retrying if a concurrent create grabbed the code first
     * (the unique index on `code` is the final guard).
     */
    private function createWithGeneratedCode(Request $request, array $data): PurchaseOrder
    {
        $year = (int) date('Y', strtotime($data['order_date']));
        $prefix = "PO-{$year}-";

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($request, $data, $prefix) {
                    $lastSuffix = PurchaseOrder::query()
                        ->where('code', 'like', $prefix.'%')
                        ->lockForUpdate()
                        ->pluck('code')
                        ->map(fn (string $code) => (int) substr($code, strlen($prefix)))
                        ->max() ?? 0;

                    $purchaseOrder = PurchaseOrder::create([
                        'code' => sprintf('%s%03d', $prefix, $lastSuffix + 1),
                        'supplier_id' => $data['supplier_id'],
                        'order_date' => $data['order_date'],
                        'notes' => $data['notes'] ?? null,
                        'status' => 'draft',
                        'total' => $this->totalFromItems($data['items']),
                        'created_by' => $request->user()->id,
                    ]);
                    $purchaseOrder->items()->createMany($data['items']);

                    return $purchaseOrder;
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
