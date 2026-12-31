<?php
namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Support\CsvExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $products = $this->filteredQuery($search)
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('products/index', [
            'products' => $products,
            'filters' => ['search' => $search],
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    /** CSV export of the filtered list. Read-only, so viewer may export too. */
    public function export(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        return CsvExport::download(
            'products',
            ['SKU', 'Product', 'Category', 'Cost price', 'Selling price', 'Current stock', 'Reorder level', 'Low stock'],
            $this->filteredQuery($search),
            fn (Product $p) => [
                $p->sku, $p->name, $p->category?->name,
                CsvExport::money($p->cost_price), CsvExport::money($p->selling_price),
                $p->current_stock, $p->reorder_level, $p->is_low_stock ? 'yes' : 'no',
            ],
        );
    }

    private function filteredQuery(string $search): Builder
    {
        return Product::query()
            ->with('category')
            ->withCurrentStock()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('sku', 'like', "%{$search}%")
                      ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderBy('name');
    }

    public function create(Request $request): Response
    {
        return Inertia::render('products/create', [
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateProduct($request);
        $openingStock = (int) ($data['opening_stock'] ?? 0);
        unset($data['opening_stock']);

        $product = Product::create($data);

        if ($openingStock !== 0) {
            StockMovement::create([
                'product_id' => $product->id,
                'type' => 'in',
                'quantity' => $openingStock,
                'reference_type' => 'manual',
                'note' => 'Opening stock',
                'created_by' => $request->user()->id,
            ]);
        }

        return redirect()->route('products.index')->with('success', "Product {$product->sku} created.");
    }

    public function show(Request $request, Product $product): Response
    {
        $type = (string) $request->query('type', 'all');
        if (! in_array($type, ['all', ...StockMovement::TYPES], true)) {
            $type = 'all';
        }

        $product->load('category');
        $currentStock = $product->current_stock;

        // Totals over ALL movements (not the filtered page): in = positive
        // quantities, out = negative ones, so total_in - total_out = stock.
        $totals = $product->stockMovements()
            ->selectRaw('coalesce(sum(case when quantity > 0 then quantity else 0 end), 0) as total_in')
            ->selectRaw('coalesce(sum(case when quantity < 0 then -quantity else 0 end), 0) as total_out')
            ->selectRaw('count(*) as movements_count')
            ->first();

        $movements = $product->stockMovements()
            ->with('creator:id,name')
            ->when($type !== 'all', fn ($q) => $q->where('type', $type))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        // Running balance after each movement. The newest movement overall
        // leaves the balance at current stock; walking this page newest-first,
        // each older movement's balance is the previous balance minus the
        // previous movement's quantity. Seed the walk with the sum of all
        // movements newer than this page's first row (unfiltered, so the
        // balance stays correct under type filters and on later pages).
        $balances = [];
        $first = $movements->first();
        if ($first) {
            $newerSum = (int) $product->stockMovements()
                ->where(function ($q) use ($first) {
                    $q->where('created_at', '>', $first->created_at)
                      ->orWhere(fn ($q) => $q->where('created_at', $first->created_at)->where('id', '>', $first->id));
                })
                ->sum('quantity');
            $balance = $currentStock - $newerSum;
            foreach ($movements as $movement) {
                $balances[$movement->id] = $balance;
                $balance -= $movement->quantity;
            }
        }

        // Resolve PO/SO codes for references in two queries (no N+1).
        $poCodes = PurchaseOrder::whereIn('id', $movements->where('reference_type', 'purchase_order')->pluck('reference_id'))
            ->pluck('code', 'id');
        $soCodes = SalesOrder::whereIn('id', $movements->where('reference_type', 'sales_order')->pluck('reference_id'))
            ->pluck('code', 'id');

        $movements->through(fn (StockMovement $m) => [
            'id' => $m->id,
            'created_at' => $m->created_at?->format('d M Y, H:i'),
            'type' => $m->type,
            'quantity' => $m->quantity,
            'balance_after' => $balances[$m->id] ?? null,
            'reference' => $this->referenceLabel($m, $poCodes, $soCodes),
            'note' => $m->note,
            'created_by' => $m->creator?->name,
        ]);

        return Inertia::render('products/show', [
            'product' => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'category' => $product->category ? ['id' => $product->category->id, 'name' => $product->category->name] : null,
                'cost_price' => $product->cost_price,
                'selling_price' => $product->selling_price,
                'reorder_level' => $product->reorder_level,
                'current_stock' => $currentStock,
                'is_low_stock' => $product->is_low_stock,
            ],
            'totals' => [
                'total_in' => (int) $totals->total_in,
                'total_out' => (int) $totals->total_out,
                'movements_count' => (int) $totals->movements_count,
            ],
            'movements' => $movements,
            'filters' => ['type' => $type],
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    public function storeAdjustment(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'not_in:0'],
            'note' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($request, $product, $data) {
            // Lock the product row so concurrent adjustments can't both pass
            // the negative-stock check against the same starting balance.
            Product::whereKey($product->id)->lockForUpdate()->first();
            $currentStock = (int) $product->stockMovements()->sum('quantity');

            if ($currentStock + $data['quantity'] < 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Adjustment of {$data['quantity']} would drive stock negative — current stock is {$currentStock}.",
                ]);
            }

            StockMovement::create([
                'product_id' => $product->id,
                'type' => 'adjustment',
                'quantity' => $data['quantity'],
                'reference_type' => 'manual',
                'note' => $data['note'],
                'created_by' => $request->user()->id,
            ]);
        });

        $signed = ($data['quantity'] > 0 ? '+' : '') . $data['quantity'];

        return redirect()->route('products.show', $product)
            ->with('success', "Stock adjustment {$signed} recorded for {$product->sku}.");
    }

    private function referenceLabel(StockMovement $movement, $poCodes, $soCodes): string
    {
        return match ($movement->reference_type) {
            'purchase_order' => 'Purchase order ' . ($poCodes[$movement->reference_id] ?? "#{$movement->reference_id}"),
            'sales_order' => 'Sales order ' . ($soCodes[$movement->reference_id] ?? "#{$movement->reference_id}"),
            default => match (true) {
                $movement->type === 'adjustment' => 'Manual adjustment',
                str_contains(strtolower((string) $movement->note), 'opening') => 'Opening stock',
                default => 'Manual',
            },
        };
    }

    public function edit(Product $product): Response
    {
        return Inertia::render('products/edit', [
            'product' => $product->load('category'),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validateProduct($request, $product);
        unset($data['opening_stock']);
        $product->update($data);

        return redirect()->route('products.index')->with('success', "Product {$product->sku} updated.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        $sku = $product->sku;
        $product->delete(); // stock_movements cascade; order items restrict via FK

        return redirect()->route('products.index')->with('success', "Product {$sku} deleted.");
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'sku' => ['required', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($product?->id)],
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'opening_stock' => ['nullable', 'integer', 'min:0'],
        ]);
    }
}
