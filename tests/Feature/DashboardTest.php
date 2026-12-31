<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $this->actingAs($user = User::factory()->create());

        $this->get('/dashboard')->assertOk();
    }

    public function test_dashboard_shows_receivables_overdue_top_products_and_recent_payments(): void
    {
        $customer = Customer::create(['name' => 'Toko Berkah Jaya']);
        $category = Category::create(['name' => 'Minuman']);
        $kopi = Product::create([
            'sku' => 'SKU-001', 'name' => 'Kopi Bubuk Robusta 200g', 'category_id' => $category->id,
            'cost_price' => 28000, 'selling_price' => 39000, 'reorder_level' => 20,
        ]);
        $teh = Product::create([
            'sku' => 'SKU-002', 'name' => 'Teh Melati Celup 25s', 'category_id' => $category->id,
            'cost_price' => 9000, 'selling_price' => 14500, 'reorder_level' => 30,
        ]);

        // Confirmed order counts toward top products; the draft does not.
        $confirmed = SalesOrder::create([
            'code' => 'SO-2026-001', 'customer_id' => $customer->id,
            'order_date' => now()->toDateString(), 'status' => 'confirmed', 'total' => 462500,
        ]);
        $confirmed->items()->createMany([
            ['product_id' => $kopi->id, 'quantity' => 10, 'unit_price' => 39000],
            ['product_id' => $teh->id, 'quantity' => 5, 'unit_price' => 14500],
        ]);
        $draft = SalesOrder::create([
            'code' => 'SO-2026-002', 'customer_id' => $customer->id,
            'order_date' => now()->toDateString(), 'status' => 'draft', 'total' => 3900000,
        ]);
        $draft->items()->create(['product_id' => $kopi->id, 'quantity' => 100, 'unit_price' => 39000]);

        // Partially paid and overdue: 462500 - 200000 = 262500 outstanding.
        $invoice = Invoice::create([
            'code' => 'INV-2026-001', 'sales_order_id' => $confirmed->id,
            'total' => 462500, 'due_date' => now()->subDay()->toDateString(),
        ]);
        Payment::create([
            'invoice_id' => $invoice->id, 'amount' => 200000,
            'method' => 'transfer', 'paid_at' => now()->toDateString(),
        ]);

        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('stats.receivables_outstanding', 262500)
                ->where('stats.overdue_invoices', 1)
                ->where('stats.unpaid_invoices', 1)
                ->where('topProducts.0.name', 'Kopi Bubuk Robusta 200g')
                ->where('topProducts.0.quantity_sold', 10)
                ->where('topProducts.1.quantity_sold', 5)
                ->where('recentPayments.0.invoice_code', 'INV-2026-001')
                ->where('recentPayments.0.amount', 200000)
                ->where('recentPayments.0.customer', 'Toko Berkah Jaya'));
    }
}
