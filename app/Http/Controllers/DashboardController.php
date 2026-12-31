<?php
namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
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

        // Receivables: what customers still owe across all invoices,
        // derived as invoice total minus payments (never stored).
        $invoices = Invoice::withSum('payments', 'amount')->with('payments')->get();
        $receivablesOutstanding = $invoices->sum(fn (Invoice $i) => $i->amount_remaining);
        $unpaidInvoices = $invoices->filter(fn (Invoice $i) => $i->payment_status !== 'paid')->count();
        $overdueInvoices = $invoices->filter(fn (Invoice $i) => $i->is_overdue)->count();

        // Top products by quantity actually sold (confirmed/completed
        // orders only — drafts and cancellations never issued stock).
        $topProducts = SalesOrderItem::query()
            ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_items.sales_order_id')
            ->join('products', 'products.id', '=', 'sales_order_items.product_id')
            ->whereIn('sales_orders.status', ['confirmed', 'completed'])
            ->groupBy('products.id', 'products.sku', 'products.name')
            ->selectRaw('products.id, products.sku, products.name')
            ->selectRaw('sum(sales_order_items.quantity) as quantity_sold')
            ->selectRaw('sum(sales_order_items.quantity * sales_order_items.unit_price) as revenue')
            ->orderByDesc('quantity_sold')
            ->limit(5)
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id, 'sku' => $row->sku, 'name' => $row->name,
                'quantity_sold' => (int) $row->quantity_sold,
                'revenue' => (float) $row->revenue,
            ])->values();

        $recentPayments = Payment::with(['invoice:id,code,sales_order_id', 'invoice.salesOrder:id,customer_id', 'invoice.salesOrder.customer:id,name'])
            ->orderByDesc('paid_at')->orderByDesc('id')->limit(5)->get()
            ->map(fn (Payment $p) => [
                'id' => $p->id,
                'invoice_id' => $p->invoice_id,
                'invoice_code' => $p->invoice?->code,
                'customer' => $p->invoice?->salesOrder?->customer?->name,
                'amount' => (float) $p->amount,
                'method' => $p->method,
                'paid_at' => $p->paid_at?->toDateString(),
            ])->values();

        return Inertia::render('dashboard', [
            'stats' => [
                'revenue_this_month' => $revenueThisMonth,
                'revenue_last_month' => $revenueLastMonth,
                'revenue_change_percent' => $revenueLastMonth > 0
                    ? round((($revenueThisMonth - $revenueLastMonth) / $revenueLastMonth) * 100, 1) : null,
                'open_orders' => SalesOrder::whereIn('status', ['draft', 'confirmed'])->count(),
                'unpaid_invoices' => $unpaidInvoices,
                'overdue_invoices' => $overdueInvoices,
                'receivables_outstanding' => (float) $receivablesOutstanding,
                'inventory_value' => (float) $inventoryValue,
                'active_products' => $products->count(),
                'low_stock_count' => $lowStock->count(),
            ],
            'lowStock' => $lowStock,
            'revenueByMonth' => $revenueByMonth,
            'recentSalesOrders' => $recentSalesOrders,
            'recentMovements' => $recentMovements,
            'topProducts' => $topProducts,
            'recentPayments' => $recentPayments,
        ]);
    }
}
