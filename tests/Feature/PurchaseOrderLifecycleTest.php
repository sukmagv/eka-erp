<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Session 7: confirm / complete / cancel moving stock through the
 * stock_movements ledger.
 */
class PurchaseOrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Product $kopi;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supplier = Supplier::create(['name' => 'PT Sumber Pangan']);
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
        $this->move($this->kopi, 'in', 5, 'manual', null, 'Opening stock');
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

    private function makeDraft(string $code = 'PO-2026-004'): PurchaseOrder
    {
        $order = PurchaseOrder::create([
            'code' => $code, 'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-31', 'status' => 'draft', 'total' => 325000,
        ]);
        $order->items()->create(['product_id' => $this->kopi->id, 'quantity' => 10, 'unit_cost' => 28000]);
        $order->items()->create(['product_id' => $this->teh->id, 'quantity' => 5, 'unit_cost' => 9000]);

        return $order;
    }

    public function test_confirming_a_draft_receives_stock_and_logs_movements(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();

        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/confirm")
            ->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('success');

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame(15, $this->kopi->fresh()->current_stock); // 5 + 10
        $this->assertSame(8, $this->teh->fresh()->current_stock); // 3 + 5
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->kopi->id, 'type' => 'in', 'quantity' => 10,
            'reference_type' => 'purchase_order', 'reference_id' => $order->id,
            'note' => 'PO-2026-004 confirmed — PT Sumber Pangan', 'created_by' => $staff->id,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->teh->id, 'type' => 'in', 'quantity' => 5,
            'reference_type' => 'purchase_order', 'reference_id' => $order->id,
        ]);
    }

    public function test_double_confirm_cannot_add_stock_twice(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();

        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/confirm")->assertSessionHas('success');
        $movements = StockMovement::count();

        // Second confirm (double click / second tab): friendly error, no change.
        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/confirm")
            ->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('error');

        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(15, $this->kopi->fresh()->current_stock);
    }

    public function test_completing_a_confirmed_order_moves_no_stock(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();
        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/confirm");
        $movements = StockMovement::count();

        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/complete")
            ->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('success');

        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(15, $this->kopi->fresh()->current_stock);
    }

    public function test_cancelling_a_draft_moves_no_stock(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();
        $movements = StockMovement::count();

        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/cancel")
            ->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(5, $this->kopi->fresh()->current_stock);
    }

    public function test_cancelling_a_confirmed_order_reverses_stock(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();
        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/confirm");
        $this->assertSame(15, $this->kopi->fresh()->current_stock);

        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/cancel")
            ->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('success');

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(5, $this->kopi->fresh()->current_stock); // back to opening
        $this->assertSame(3, $this->teh->fresh()->current_stock);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $this->kopi->id, 'type' => 'out', 'quantity' => -10,
            'reference_type' => 'purchase_order', 'reference_id' => $order->id,
            'note' => 'PO-2026-004 cancelled — stock reversal', 'created_by' => $staff->id,
        ]);
    }

    public function test_cancel_is_blocked_when_reversal_would_drive_stock_negative(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();
        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/confirm");

        // Most of the received kopi is sold/adjusted away: 15 - 12 = 3 left,
        // so reversing 10 would go to -7.
        $this->move($this->kopi, 'adjustment', -12, 'manual', null, 'Damaged stock written off');
        $movements = StockMovement::count();

        $response = $this->actingAs($staff)->post("/purchase-orders/{$order->id}/cancel")
            ->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('error');
        $this->assertStringContainsString('Kopi Bubuk Robusta 200g', session('error'));

        // Nothing changed: still confirmed, no reversal rows, stock intact.
        $this->assertSame('confirmed', $order->fresh()->status);
        $this->assertSame($movements, StockMovement::count());
        $this->assertSame(3, $this->kopi->fresh()->current_stock);
        $this->assertSame(8, $this->teh->fresh()->current_stock);
    }

    public function test_invalid_transitions_are_rejected_without_state_change(): void
    {
        $staff = $this->userWithRole('staff');

        // Draft cannot be completed.
        $draft = $this->makeDraft('PO-2026-004');
        $this->actingAs($staff)->post("/purchase-orders/{$draft->id}/complete")->assertSessionHas('error');
        $this->assertSame('draft', $draft->fresh()->status);

        // Completed cannot be confirmed, completed again, or cancelled.
        $completed = $this->makeDraft('PO-2026-005');
        $completed->update(['status' => 'completed']);
        foreach (['confirm', 'complete', 'cancel'] as $action) {
            $this->actingAs($staff)->post("/purchase-orders/{$completed->id}/{$action}")->assertSessionHas('error');
            $this->assertSame('completed', $completed->fresh()->status);
        }

        // Cancelled cannot be confirmed, completed, or cancelled again.
        $cancelled = $this->makeDraft('PO-2026-006');
        $cancelled->update(['status' => 'cancelled']);
        foreach (['confirm', 'complete', 'cancel'] as $action) {
            $this->actingAs($staff)->post("/purchase-orders/{$cancelled->id}/{$action}")->assertSessionHas('error');
            $this->assertSame('cancelled', $cancelled->fresh()->status);
        }

        // Only the two opening movements exist — nothing moved.
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_confirmed_order_stays_locked_for_edit_and_delete(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeDraft();
        $this->actingAs($staff)->post("/purchase-orders/{$order->id}/confirm");

        $this->actingAs($staff)->get("/purchase-orders/{$order->id}/edit")->assertSessionHas('error');
        $this->actingAs($staff)->delete("/purchase-orders/{$order->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id, 'status' => 'confirmed']);
    }

    public function test_viewer_cannot_run_lifecycle_actions(): void
    {
        $viewer = $this->userWithRole('viewer');
        $order = $this->makeDraft();

        foreach (['confirm', 'complete', 'cancel'] as $action) {
            $this->actingAs($viewer)->post("/purchase-orders/{$order->id}/{$action}")->assertForbidden();
        }

        $this->assertSame('draft', $order->fresh()->status);
        $this->assertDatabaseCount('stock_movements', 2); // opening only
    }
}
