<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductStockHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    private function product(): Product
    {
        return Product::create([
            'sku' => 'SKU-TEST', 'name' => 'Mie Instan Goreng',
            'cost_price' => 2500, 'selling_price' => 3500, 'reorder_level' => 8,
        ]);
    }

    private function move(Product $product, User $by, string $type, int $qty, ?string $refType, ?int $refId, string $note, int $daysAgo): StockMovement
    {
        $at = now()->subDays($daysAgo);
        $movement = new StockMovement();
        $movement->forceFill([
            'product_id' => $product->id, 'type' => $type, 'quantity' => $qty,
            'reference_type' => $refType, 'reference_id' => $refId,
            'note' => $note, 'created_by' => $by->id,
            'created_at' => $at, 'updated_at' => $at,
        ])->save();

        return $movement;
    }

    /** Opening +100, PO +50, SO -30, adjustment -2 => stock 118. */
    private function seededProduct(User $admin): Product
    {
        $product = $this->product();
        $supplier = Supplier::create(['name' => 'PT Sumber Pangan']);
        $customer = Customer::create(['name' => 'Toko Berkah Jaya']);
        $po = PurchaseOrder::create(['code' => 'PO-2026-001', 'supplier_id' => $supplier->id, 'status' => 'completed', 'total' => 125000]);
        $so = SalesOrder::create(['code' => 'SO-2026-001', 'customer_id' => $customer->id, 'status' => 'completed', 'total' => 105000]);

        $this->move($product, $admin, 'in', 100, 'manual', null, 'Opening stock', 30);
        $this->move($product, $admin, 'in', 50, 'purchase_order', $po->id, 'PO-2026-001 confirmed', 20);
        $this->move($product, $admin, 'out', -30, 'sales_order', $so->id, 'SO-2026-001 confirmed', 10);
        $this->move($product, $admin, 'adjustment', -2, 'manual', null, 'Stock opname — 2 damaged', 5);

        return $product;
    }

    public function test_history_page_shows_movements_newest_first_with_running_balance_and_references(): void
    {
        $admin = $this->userWithRole('admin');
        $product = $this->seededProduct($admin);

        $this->actingAs($admin)->get("/products/{$product->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/show')
                ->where('product.sku', 'SKU-TEST')
                ->where('product.current_stock', 118)
                ->where('product.is_low_stock', false)
                ->where('totals.total_in', 150)
                ->where('totals.total_out', 32)
                ->where('totals.movements_count', 4)
                ->where('filters.type', 'all')
                ->where('canWrite', true)
                ->has('movements.data', 4)
                // Newest first, balance after each movement.
                ->where('movements.data.0.type', 'adjustment')
                ->where('movements.data.0.quantity', -2)
                ->where('movements.data.0.balance_after', 118)
                ->where('movements.data.0.reference', 'Manual adjustment')
                ->where('movements.data.0.created_by', $admin->name)
                ->where('movements.data.1.type', 'out')
                ->where('movements.data.1.balance_after', 120)
                ->where('movements.data.1.reference', 'Sales order SO-2026-001')
                ->where('movements.data.2.type', 'in')
                ->where('movements.data.2.balance_after', 150)
                ->where('movements.data.2.reference', 'Purchase order PO-2026-001')
                ->where('movements.data.3.balance_after', 100)
                ->where('movements.data.3.reference', 'Opening stock')
                ->etc());
    }

    public function test_type_filter_keeps_running_balance_correct(): void
    {
        $admin = $this->userWithRole('admin');
        $product = $this->seededProduct($admin);

        $this->actingAs($admin)->get("/products/{$product->id}?type=out")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.type', 'out')
                ->has('movements.data', 1)
                ->where('movements.data.0.type', 'out')
                // Balance is over ALL movements, not just the filtered ones.
                ->where('movements.data.0.balance_after', 120)
                ->etc());

        // Unknown filter values fall back to showing everything.
        $this->actingAs($admin)->get("/products/{$product->id}?type=bogus")
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.type', 'all')
                ->has('movements.data', 4)
                ->etc());
    }

    public function test_running_balance_is_correct_on_later_pages(): void
    {
        $admin = $this->userWithRole('admin');
        $product = $this->product();
        for ($i = 1; $i <= 20; $i++) {
            $this->move($product, $admin, 'in', 1, 'manual', null, "Batch {$i}", 21 - $i);
        }

        // 15 per page: page 2 holds movements 5..1 (newest of them first).
        $this->actingAs($admin)->get("/products/{$product->id}?page=2")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('product.current_stock', 20)
                ->has('movements.data', 5)
                ->where('movements.data.0.balance_after', 5)
                ->where('movements.data.4.balance_after', 1)
                ->etc());
    }

    public function test_staff_can_record_adjustment_and_stock_is_derived(): void
    {
        $staff = $this->userWithRole('staff');
        $product = $this->product();
        $this->move($product, $staff, 'in', 20, 'manual', null, 'Opening stock', 10);

        $this->actingAs($staff)->post("/products/{$product->id}/adjustments", [
            'quantity' => -3, 'note' => 'Stock opname — 3 expired',
        ])->assertRedirect("/products/{$product->id}")->assertSessionHas('success');

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id, 'type' => 'adjustment', 'quantity' => -3,
            'reference_type' => 'manual', 'note' => 'Stock opname — 3 expired',
            'created_by' => $staff->id,
        ]);
        $this->assertSame(17, $product->fresh()->current_stock);
    }

    public function test_adjustment_cannot_drive_stock_negative_or_be_zero(): void
    {
        $staff = $this->userWithRole('staff');
        $product = $this->product();
        $this->move($product, $staff, 'in', 20, 'manual', null, 'Opening stock', 10);

        $this->actingAs($staff)->post("/products/{$product->id}/adjustments", [
            'quantity' => -21, 'note' => 'Too much',
        ])->assertSessionHasErrors('quantity');

        $this->actingAs($staff)->post("/products/{$product->id}/adjustments", [
            'quantity' => 0, 'note' => 'Nothing',
        ])->assertSessionHasErrors('quantity');

        $this->actingAs($staff)->post("/products/{$product->id}/adjustments", [
            'quantity' => 5,
        ])->assertSessionHasErrors('note');

        // Only the opening movement exists; stock unchanged.
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertSame(20, $product->fresh()->current_stock);
    }

    public function test_viewer_can_read_history_but_cannot_adjust(): void
    {
        $admin = $this->userWithRole('admin');
        $product = $this->seededProduct($admin);
        $viewer = $this->userWithRole('viewer');

        $this->actingAs($viewer)->get("/products/{$product->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('products/show')
                ->where('canWrite', false)
                ->has('movements.data', 4)
                ->etc());

        $this->actingAs($viewer)->post("/products/{$product->id}/adjustments", [
            'quantity' => 5, 'note' => 'Nope',
        ])->assertForbidden();

        $this->assertDatabaseCount('stock_movements', 4);
    }
}
