<?php
namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $now = now();

        // Every number below is derived from orders / payments / movements.
        $revenueThisMonth = (float) Payment::whereBetween('paid_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])->sum('amount');
        $revenueLastMonth = (float) Payment::whereBetween('paid_at', [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()])->sum('amount');

        $products = Product::withCurrentStock()->get();
        $inventoryValue = $products->sum(fn (Product $p) => $p->current_stock * (float) $p->cost_price);

        $lowStock = Product::withCurrentStock()->lowStock()->orderBy('name')->get()
            ->map(fn (Product $p) => [
                'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name,
                'current_stock' => $p->current_stock, 'reorder_level' => $p->reorder_level,
            ])->values();

        // Last 6 months of revenue (from payments), oldest first.
        $revenueByMonth = collect(range(5, 0))->map(function ($monthsAgo) use ($now) {
            $month = $now->copy()->subMonthsNoOverflow($monthsAgo);
            return [
                'label' => $month->translatedFormat('M'),
                'total' => (float) Payment::whereBetween('paid_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])->sum('amount'),
            ];
        })->values();

        $recentSalesOrders = SalesOrder::with(['customer', 'invoice.payments'])
            ->latest()->limit(5)->get()
            ->map(fn (SalesOrder $o) => [
                'id' => $o->id, 'code' => $o->code, 'customer' => $o->customer?->name,
                'status' => $o->status, 'total' => (float) $o->total,
                'payment_status' => $o->invoice?->payment_status,
                'created_at' => $o->created_at?->toDateString(),
            ])->values();

        $recentMovements = StockMovement::with('product')->latest()->limit(6)->get()
            ->map(fn (StockMovement $m) => [
                'id' => $m->id, 'product' => $m->product?->name, 'type' => $m->type,
                'quantity' => $m->quantity, 'note' => $m->note,
                'reference_type' => $m->reference_type,
                'created_at' => $m->created_at?->toDateString(),
            ])->values();

        return Inertia::render('dashboard', [
            'stats' => [
                'revenue_this_month' => $revenueThisMonth,
                'revenue_change_percent' => $revenueLastMonth > 0
                    ? round((($revenueThisMonth - $revenueLastMonth) / $revenueLastMonth) * 100, 1) : null,
                'open_orders' => SalesOrder::whereIn('status', ['draft', 'confirmed'])->count(),
                'unpaid_invoices' => \App\Models\Invoice::with('payments')->get()
                    ->filter(fn ($i) => $i->payment_status !== 'paid')->count(),
                'inventory_value' => (float) $inventoryValue,
                'active_products' => $products->count(),
                'low_stock_count' => $lowStock->count(),
            ],
            'lowStock' => $lowStock,
            'revenueByMonth' => $revenueByMonth,
            'recentSalesOrders' => $recentSalesOrders,
            'recentMovements' => $recentMovements,
        ]);
    }
}
