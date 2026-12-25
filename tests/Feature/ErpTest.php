<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ErpTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    private function productWithStock(int $stock, int $reorderLevel = 10): Product
    {
        $product = Product::create([
            'sku' => 'SKU-TEST',
            'name' => 'Test Product',
            'category_id' => Category::create(['name' => 'Test'])->id,
            'cost_price' => 1000,
            'selling_price' => 2000,
            'reorder_level' => $reorderLevel,
        ]);
        StockMovement::create([
            'product_id' => $product->id, 'type' => 'in', 'quantity' => $stock + 5,
            'reference_type' => 'manual', 'note' => 'Opening stock',
        ]);
        StockMovement::create([
            'product_id' => $product->id, 'type' => 'out', 'quantity' => -5,
            'reference_type' => 'manual', 'note' => 'Sale',
        ]);

        return $product;
    }

    public function test_stock_is_derived_from_movements(): void
    {
        $product = $this->productWithStock(7, reorderLevel: 10);

        $this->assertSame(7, $product->current_stock);
        $this->assertTrue($product->is_low_stock);
        $this->assertSame(7, (int) Product::withCurrentStock()->find($product->id)->current_stock);
        $this->assertTrue(Product::lowStock()->whereKey($product->id)->exists());
    }

    public function test_viewer_is_read_only_server_side(): void
    {
        $product = $this->productWithStock(50);
        $viewer = $this->userWithRole('viewer');

        $this->actingAs($viewer)->get('/products')->assertOk();
        $this->actingAs($viewer)->get('/products/create')->assertForbidden();
        $this->actingAs($viewer)->post('/products', [
            'sku' => 'SKU-NEW', 'name' => 'Nope', 'cost_price' => 1, 'selling_price' => 2, 'reorder_level' => 1,
        ])->assertForbidden();
        $this->actingAs($viewer)->put("/products/{$product->id}", [
            'sku' => 'SKU-TEST', 'name' => 'Changed', 'cost_price' => 1, 'selling_price' => 2, 'reorder_level' => 1,
        ])->assertForbidden();
        $this->actingAs($viewer)->delete("/products/{$product->id}")->assertForbidden();
        $this->assertDatabaseHas('products', ['sku' => 'SKU-TEST', 'name' => 'Test Product']);
    }

    public function test_staff_can_create_product_with_opening_stock_movement(): void
    {
        $staff = $this->userWithRole('staff');

        $this->actingAs($staff)->post('/products', [
            'sku' => 'SKU-100', 'name' => 'Kopi Baru', 'cost_price' => 10000,
            'selling_price' => 15000, 'reorder_level' => 5, 'opening_stock' => 25,
        ])->assertRedirect('/products');

        $product = Product::where('sku', 'SKU-100')->firstOrFail();
        $this->assertSame(25, $product->current_stock);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id, 'quantity' => 25]);
    }

    public function test_dashboard_props_are_derived(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@erp.test')->firstOrFail();

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('stats.low_stock_count', 2)
                ->where('stats.active_products', 10)
                ->has('lowStock', 2)
                ->has('recentSalesOrders')
                ->has('recentMovements')
                ->etc());
    }

    public function test_seeded_demo_users_and_low_stock(): void
    {
        $this->seed();

        foreach (['admin@erp.test' => 'admin', 'staff@erp.test' => 'staff', 'viewer@erp.test' => 'viewer'] as $email => $role) {
            $this->assertDatabaseHas('users', ['email' => $email, 'role' => $role]);
        }
        $mie = Product::where('sku', 'SKU-006')->firstOrFail();
        $this->assertSame(5, $mie->current_stock);
        $this->assertTrue($mie->is_low_stock);
    }
}
