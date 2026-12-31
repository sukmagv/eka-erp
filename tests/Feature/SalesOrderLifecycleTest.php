<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Session 9: confirm / complete / cancel moving stock through the
 * stock_movements ledger, with oversell protection at confirmation.
 */
class SalesOrderLifecycleTest extends TestCase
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
        // Opening stock, as movements like the seeder.
        $this->move($this->kopi, 'in', 10, 'manual', null, 'Opening stock');
        $this->move($this->teh, 'in', 3, 'manual', null, 'Opening stock');
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    private function move(Product $product, string $type, int $quantity, ?string $refType, ?int $refId, string $note): void
    {
        StockMovement::create([
            'product_id' => $product->id, 'type' => $type, 'quantity' => $quantity,
            'reference_type' => $refType, 'reference_id' => $refId, 'note' => $note,
        ]);
    }

    /** @param array<int, array{0: Product, 1: int, 2: int}> $lines [product, qty, unit price] */
    private function makeDraft(string $code = 'SO-2026-008', array $lines = []): SalesOrder
    {
        if ($lines === []) {
            $lines = [[$this->kopi, 4, 39000], [$this->teh, 2, 14500]];
        }

        $order = SalesOrder::create([
            'code' => $code, 'customer_id' => $this->customer->id,
            'order_date' => '2026-12-31', 'status' => 'draft',
            'total' => collect($lines)->sum(fn ($l) => $l[1] * $l[2]),
        ]);
        foreach ($lines as [$product, $quantity, $unitPrice]) {
            $order->items()->create([
                'product_id' => $product->id, 'quantity' => $quantity, 'unit_price' => $unitPrice,
            ]);
        }

        return $order;
    }

    public function test_confirming_a_draft_issues_stock_and_logs_movements(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();

        $this->actingAs($staff)->post("/sales-orders/{$order->id}/confirm")
            ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('success');

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame(6, $this->kopi->fresh()->current_stock); // 10 - 4
        $this->assertSame(1, $this->teh->fresh()->current_stock); // 3 - 2
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->kopi->id, 'type' => 'out', 'quantity' => -4,
            'reference_type' => 'sales_order', 'reference_id' => $order->id,
            'note' => 'SO-2026-008 confirmed — Toko Berkah Jaya', 'created_by' => $staff->id,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->teh->id, 'type' => 'out', 'quantity' => -2,
            'reference_type' => 'sales_order', 'reference_id' => $order->id,
        ]);
    }

    public function test_oversell_is_blocked_atomically_with_a_clear_error(): void
    {
        $staff = $this->userWithRole('staff');
        // Kopi line is fine (4 of 10); teh line oversells (10 of 3). The
        // whole confirmation must be refused — kopi must not move either.
        $order = $this->makeDraft('SO-2026-008', [[$this->kopi, 4, 39000], [$this->teh, 10, 14500]]);
        $movements = StockMovement::count();

        $this->actingAs($staff)->post("/sales-orders/{$order->id}/confirm")
            ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('error');
        $error = session('error');
        $this->assertStringContainsString('Teh Melati Celup 25s: 10 requested, 3 available', $error);
        $this->assertStringContainsString('stays draft', $error);

        $this->assertSame('draft', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(10, $this->kopi->fresh()->current_stock);
        $this->assertSame(3, $this->teh->fresh()->current_stock);
    }

    public function test_oversell_error_names_every_short_product(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft('SO-2026-008', [[$this->kopi, 11, 39000], [$this->teh, 4, 14500]]);

        $this->actingAs($staff)->post("/sales-orders/{$order->id}/confirm")->assertSessionHas('error');
        $error = session('error');
        $this->assertStringContainsString('Kopi Bubuk Robusta 200g: 11 requested, 10 available', $error);
        $this->assertStringContainsString('Teh Melati Celup 25s: 4 requested, 3 available', $error);
        $this->assertSame('draft', $order->fresh()->status);
        $this->assertDatabaseCount('stock_movements', 2); // opening only
    }

    public function test_confirming_exactly_the_available_stock_succeeds(): void
    {
        $staff = $this->userWithRole('staff');
        // Quantity == stock is allowed; stock lands on exactly zero.
        $order = $this->makeDraft('SO-2026-008', [[$this->teh, 3, 14500]]);

        $this->actingAs($staff)->post("/sales-orders/{$order->id}/confirm")
            ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('success');

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame(0, $this->teh->fresh()->current_stock);
    }

    public function test_double_confirm_cannot_take_stock_twice(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();

        $this->actingAs($staff)->post("/sales-orders/{$order->id}/confirm")->assertSessionHas('success');
        $movements = StockMovement::count();

        // Second confirm (double click / second tab): friendly error, no change.
        $this->actingAs($staff)->post("/sales-orders/{$order->id}/confirm")
            ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('error');

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(6, $this->kopi->fresh()->current_stock);
    }

    public function test_completing_a_confirmed_order_moves_no_stock(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();
        $this->actingAs($staff)->post("/sales-orders/{$order->id}/confirm");
        $movements = StockMovement::count();

        $this->actingAs($staff)->post("/sales-orders/{$order->id}/complete")
            ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('success');

        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(6, $this->kopi->fresh()->current_stock);
    }

    public function test_cancelling_a_draft_moves_no_stock(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();
        $movements = StockMovement::count();

        $this->actingAs($staff)->post("/sales-orders/{$order->id}/cancel")
            ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(10, $this->kopi->fresh()->current_stock);
    }

    public function test_cancelling_a_confirmed_order_returns_stock(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();
        $this->actingAs($staff)->post("/sales-orders/{$order->id}/confirm");
        $this->assertSame(6, $this->kopi->fresh()->current_stock);

        $this->actingAs($staff)->post("/sales-orders/{$order->id}/cancel")
            ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(10, $this->kopi->fresh()->current_stock); // back to opening
        $this->assertSame(3, $this->teh->fresh()->current_stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->kopi->id, 'type' => 'in', 'quantity' => 4,
            'reference_type' => 'sales_order', 'reference_id' => $order->id,
            'note' => 'SO-2026-008 cancelled — stock reversal', 'created_by' => $staff->id,
        ]);
    }

    public function test_invalid_transitions_are_rejected_without_state_change(): void
    {
        $staff = $this->userWithRole('staff');

        // Draft cannot be completed.
        $draft = $this->makeDraft('SO-2026-008');
        $this->actingAs($staff)->post("/sales-orders/{$draft->id}/complete")->assertSessionHas('error');
        $this->assertSame('draft', $draft->fresh()->status);

        // Completed cannot be confirmed, completed again, or cancelled.
        $completed = $this->makeDraft('SO-2026-009');
        $completed->update(['status' => 'completed']);
        foreach (['confirm', 'complete', 'cancel'] as $action) {
            $this->actingAs($staff)->post("/sales-orders/{$completed->id}/{$action}")->assertSessionHas('error');
            $this->assertSame('completed', $completed->fresh()->status);
        }

        // Cancelled cannot be confirmed, completed, or cancelled again.
        $cancelled = $this->makeDraft('SO-2026-010');
        $cancelled->update(['status' => 'cancelled']);
        foreach (['confirm', 'complete', 'cancel'] as $action) {
            $this->actingAs($staff)->post("/sales-orders/{$cancelled->id}/{$action}")->assertSessionHas('error');
            $this->assertSame('cancelled', $cancelled->fresh()->status);
        }

        // Only the two opening movements exist — nothing moved.
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_confirmed_order_stays_locked_for_edit_and_delete(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();
        $this->actingAs($staff)->post("/sales-orders/{$order->id}/confirm");

        $this->actingAs($staff)->get("/sales-orders/{$order->id}/edit")->assertSessionHas('error');
        $this->actingAs($staff)->delete("/sales-orders/{$order->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('sales_orders', ['id' => $order->id, 'status' => 'confirmed']);
    }

    public function test_viewer_cannot_run_lifecycle_actions(): void
    {
        $viewer = $this->userWithRole('viewer');
        $order = $this->makeDraft();

        foreach (['confirm', 'complete', 'cancel'] as $action) {
            $this->actingAs($viewer)->post("/sales-orders/{$order->id}/{$action}")->assertForbidden();
        }

        $this->assertSame('draft', $order->fresh()->status);
        $this->assertDatabaseCount('stock_movements', 2); // opening only
    }
}
