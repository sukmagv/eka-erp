<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Session 10: invoices generated from confirmed/completed sales orders,
 * payments recorded against them, payment status derived from payments.
 */
class InvoicePaymentTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $kopi;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create(['name' => 'Toko Berkah Jaya']);
        $category = Category::create(['name' => 'Minuman']);
        $this->kopi = Product::create([
            'sku' => 'SKU-001', 'name' => 'Kopi Bubuk Robusta 200g', 'category_id' => $category->id,
            'cost_price' => 28000, 'selling_price' => 39000, 'reorder_level' => 20,
        ]);
        $this->teh = Product::create([
            'sku' => 'SKU-002', 'name' => 'Teh Melati Celup 25s', 'category_id' => $category->id,
            'cost_price' => 9000, 'selling_price' => 14500, 'reorder_level' => 30,
        ]);
        StockMovement::create(['product_id' => $this->kopi->id, 'type' => 'in', 'quantity' => 64, 'reference_type' => 'manual', 'note' => 'Opening stock']);
        StockMovement::create(['product_id' => $this->teh->id, 'type' => 'in', 'quantity' => 85, 'reference_type' => 'manual', 'note' => 'Opening stock']);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    /** Kopi x10 + Teh x5 = Rp 462.500, like the session 8 test order. */
    private function makeOrder(string $status = 'confirmed', string $code = 'SO-2026-008'): SalesOrder
    {
        $order = SalesOrder::create([
            'code' => $code, 'customer_id' => $this->customer->id,
            'order_date' => '2026-12-31', 'status' => $status, 'total' => 462500,
        ]);
        $order->items()->createMany([
            ['product_id' => $this->kopi->id, 'quantity' => 10, 'unit_price' => 39000],
            ['product_id' => $this->teh->id, 'quantity' => 5, 'unit_price' => 14500],
        ]);

        return $order;
    }

    private function makeInvoice(SalesOrder $order, string $code = 'INV-2026-007', ?string $dueDate = null): Invoice
    {
        return Invoice::create([
            'code' => $code, 'sales_order_id' => $order->id,
            'total' => $order->total, 'due_date' => $dueDate ?? now()->addDays(14)->toDateString(),
        ]);
    }

    public function test_generate_invoice_from_confirmed_order(): void
    {
        $order = $this->makeOrder('confirmed');

        $this->actingAs($this->userWithRole('staff'))
            ->post(route('sales-orders.invoice.generate', $order))
            ->assertRedirect();

        $invoice = Invoice::sole();
        $this->assertSame($order->id, $invoice->sales_order_id);
        $this->assertSame('462500.00', $invoice->total);
        $this->assertMatchesRegularExpression('/^INV-\d{4}-001$/', $invoice->code);
        $this->assertSame(now()->addDays(14)->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame('unpaid', $invoice->payment_status);
        $this->assertSame(462500.0, $invoice->amount_remaining);
    }

    public function test_generate_invoice_from_completed_order_and_code_continues_sequence(): void
    {
        $seeded = $this->makeOrder('completed', 'SO-2026-001');
        $this->makeInvoice($seeded, 'INV-'.now()->format('Y').'-006');
        $order = $this->makeOrder('completed', 'SO-2026-009');

        $this->actingAs($this->userWithRole('admin'))
            ->post(route('sales-orders.invoice.generate', $order));

        $this->assertSame('INV-'.now()->format('Y').'-007', $order->invoice->code);
    }

    public function test_draft_and_cancelled_orders_cannot_be_invoiced(): void
    {
        foreach (['draft', 'cancelled'] as $i => $status) {
            $order = $this->makeOrder($status, 'SO-2026-01'.$i);

            $this->actingAs($this->userWithRole('staff'))
                ->post(route('sales-orders.invoice.generate', $order))
                ->assertRedirect(route('sales-orders.show', $order))
                ->assertSessionHas('error');
        }

        $this->assertSame(0, Invoice::count());
    }

    public function test_duplicate_invoice_is_blocked_and_redirects_to_existing(): void
    {
        $order = $this->makeOrder('confirmed');
        $existing = $this->makeInvoice($order);

        $this->actingAs($this->userWithRole('staff'))
            ->post(route('sales-orders.invoice.generate', $order))
            ->assertRedirect(route('invoices.show', $existing))
            ->assertSessionHas('error');

        $this->assertSame(1, Invoice::count());
    }

    public function test_partial_then_full_payment_derives_status(): void
    {
        $invoice = $this->makeInvoice($this->makeOrder('confirmed'));
        $staff = $this->userWithRole('staff');

        $this->actingAs($staff)->post(route('invoices.payments.store', $invoice), [
            'amount' => 200000, 'paid_at' => now()->toDateString(), 'method' => 'transfer', 'note' => 'DP',
        ])->assertSessionHas('success');

        $invoice->refresh()->load('payments');
        $this->assertSame('partial', $invoice->payment_status);
        $this->assertSame(200000.0, $invoice->amount_paid);
        $this->assertSame(262500.0, $invoice->amount_remaining);

        $this->actingAs($staff)->post(route('invoices.payments.store', $invoice), [
            'amount' => 262500, 'paid_at' => now()->toDateString(), 'method' => 'cash',
        ])->assertSessionHas('success');

        $invoice->refresh()->load('payments');
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertSame(0.0, $invoice->amount_remaining);
        $this->assertSame(2, Payment::count());
    }

    public function test_overpayment_is_blocked_naming_remaining(): void
    {
        $invoice = $this->makeInvoice($this->makeOrder('confirmed'));
        $staff = $this->userWithRole('staff');

        $this->actingAs($staff)->post(route('invoices.payments.store', $invoice), [
            'amount' => 200000, 'paid_at' => now()->toDateString(), 'method' => 'transfer',
        ]);

        $this->actingAs($staff)->post(route('invoices.payments.store', $invoice), [
            'amount' => 300000, 'paid_at' => now()->toDateString(), 'method' => 'transfer',
        ])->assertSessionHas('error', fn ($m) => str_contains($m, '262.500'));

        $this->assertSame(1, Payment::count());
        $this->assertSame('partial', $invoice->fresh()->payment_status);
    }

    public function test_payment_on_fully_paid_invoice_is_blocked(): void
    {
        $invoice = $this->makeInvoice($this->makeOrder('completed'));
        Payment::create(['invoice_id' => $invoice->id, 'amount' => 462500, 'method' => 'transfer', 'paid_at' => now()]);

        $this->actingAs($this->userWithRole('staff'))
            ->post(route('invoices.payments.store', $invoice), [
                'amount' => 1000, 'paid_at' => now()->toDateString(), 'method' => 'cash',
            ])->assertSessionHas('error');

        $this->assertSame(1, Payment::count());
    }

    public function test_payment_validation(): void
    {
        $invoice = $this->makeInvoice($this->makeOrder('confirmed'));
        $staff = $this->userWithRole('staff');

        $this->actingAs($staff)->post(route('invoices.payments.store', $invoice), [
            'amount' => 0, 'paid_at' => now()->toDateString(), 'method' => 'transfer',
        ])->assertSessionHasErrors('amount');

        $this->actingAs($staff)->post(route('invoices.payments.store', $invoice), [
            'amount' => 1000, 'paid_at' => now()->toDateString(), 'method' => 'barter',
        ])->assertSessionHasErrors('method');

        $this->assertSame(0, Payment::count());
    }

    public function test_index_search_and_payment_status_filter(): void
    {
        $unpaid = $this->makeInvoice($this->makeOrder('confirmed', 'SO-2026-008'), 'INV-2026-007');
        $partial = $this->makeInvoice($this->makeOrder('confirmed', 'SO-2026-009'), 'INV-2026-008');
        Payment::create(['invoice_id' => $partial->id, 'amount' => 100000, 'method' => 'transfer', 'paid_at' => now()]);
        $paid = $this->makeInvoice($this->makeOrder('completed', 'SO-2026-010'), 'INV-2026-009');
        Payment::create(['invoice_id' => $paid->id, 'amount' => 462500, 'method' => 'transfer', 'paid_at' => now()]);

        $staff = $this->userWithRole('staff');

        foreach (['unpaid' => $unpaid->code, 'partial' => $partial->code, 'paid' => $paid->code] as $status => $code) {
            $this->actingAs($staff)->get(route('invoices.index', ['status' => $status]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('invoices/index')
                    ->has('invoices.data', 1)
                    ->where('invoices.data.0.code', $code)
                    ->where('invoices.data.0.payment_status', $status));
        }

        $this->actingAs($staff)->get(route('invoices.index', ['search' => 'berkah']))
            ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 3));

        $this->actingAs($staff)->get(route('invoices.index', ['search' => 'SO-2026-009']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('invoices.data', 1)
                ->where('invoices.data.0.code', 'INV-2026-008'));
    }

    public function test_overdue_flag_only_for_unpaid_past_due(): void
    {
        $overdue = $this->makeInvoice($this->makeOrder('confirmed', 'SO-2026-008'), 'INV-2026-007', now()->subDay()->toDateString());
        $paidLate = $this->makeInvoice($this->makeOrder('completed', 'SO-2026-009'), 'INV-2026-008', now()->subDay()->toDateString());
        Payment::create(['invoice_id' => $paidLate->id, 'amount' => 462500, 'method' => 'transfer', 'paid_at' => now()]);

        $this->assertTrue($overdue->fresh()->is_overdue);
        $this->assertFalse($paidLate->fresh()->is_overdue);
    }

    public function test_cancelling_invoiced_confirmed_order_is_blocked(): void
    {
        $order = $this->makeOrder('confirmed');
        $this->makeInvoice($order);
        $stockBefore = (int) StockMovement::sum('quantity');

        $this->actingAs($this->userWithRole('staff'))
            ->post(route('sales-orders.cancel', $order))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'invoice'));

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame($stockBefore, (int) StockMovement::sum('quantity'));
    }

    public function test_completing_invoiced_order_is_allowed(): void
    {
        $order = $this->makeOrder('confirmed');
        $this->makeInvoice($order);

        $this->actingAs($this->userWithRole('staff'))
            ->post(route('sales-orders.complete', $order))
            ->assertSessionHas('success');

        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_viewer_is_read_only(): void
    {
        $order = $this->makeOrder('confirmed');
        $invoice = $this->makeInvoice($this->makeOrder('confirmed', 'SO-2026-009'), 'INV-2026-008');
        $viewer = $this->userWithRole('viewer');

        $this->actingAs($viewer)->get(route('invoices.index'))->assertOk();
        $this->actingAs($viewer)->get(route('invoices.show', $invoice))->assertOk();
        $this->actingAs($viewer)->post(route('sales-orders.invoice.generate', $order))->assertForbidden();
        $this->actingAs($viewer)->post(route('invoices.payments.store', $invoice), [
            'amount' => 1000, 'paid_at' => now()->toDateString(), 'method' => 'cash',
        ])->assertForbidden();

        $this->assertSame(1, Invoice::count());
        $this->assertSame(0, Payment::count());
    }
}
