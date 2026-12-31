<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    private Product $kopi;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supplier = Supplier::create(['name' => 'PT Sumber Pangan', 'email' => 'sales@sumberpangan.test']);
        $category = Category::create(['name' => 'Minuman']);
        $this->kopi = Product::create([
            'sku' => 'SKU-001', 'name' => 'Kopi Bubuk Robusta 200g', 'category_id' => $category->id,
            'cost_price' => 28000, 'selling_price' => 39000, 'reorder_level' => 20,
        ]);
        $this->teh = Product::create([
            'sku' => 'SKU-002', 'name' => 'Teh Melati Celup 25s', 'category_id' => $category->id,
            'cost_price' => 9000, 'selling_price' => 14500, 'reorder_level' => 30,
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-26',
            'notes' => 'Deliver to warehouse B',
            'items' => [
                ['product_id' => $this->kopi->id, 'quantity' => 10, 'unit_cost' => 28000],
                ['product_id' => $this->teh->id, 'quantity' => 5, 'unit_cost' => 9000],
            ],
        ], $overrides);
    }

    private function makeOrder(string $status = 'draft', string $code = 'PO-2026-001'): PurchaseOrder
    {
        $order = PurchaseOrder::create([
            'code' => $code,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-20',
            'status' => $status,
            'total' => 280000,
        ]);
        $order->items()->create(['product_id' => $this->kopi->id, 'quantity' => 10, 'unit_cost' => 28000]);

        return $order;
    }

    public function test_staff_can_create_draft_with_items_total_and_generated_code(): void
    {
        $staff = $this->userWithRole('staff');
        $this->makeOrder('completed', 'PO-2026-003'); // seeded-style history

        // Client-sent code/status/total must be ignored.
        $response = $this->actingAs($staff)->post('/purchase-orders', $this->validPayload([
            'code' => 'PO-HACKED',
            'status' => 'completed',
            'total' => 1,
        ]));

        $order = PurchaseOrder::where('status', 'draft')->firstOrFail();
        $response->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('success');

        // Next code after PO-2026-003; total = 10*28000 + 5*9000, server-side.
        $this->assertSame('PO-2026-004', $order->code);
        $this->assertSame('325000.00', $order->total);
        $this->assertSame('2026-12-26', $order->order_date->format('Y-m-d'));
        $this->assertSame($staff->id, $order->created_by);
        $this->assertDatabaseCount('purchase_order_items', 3);
        $this->assertDatabaseHas('purchase_order_items', [
            'purchase_order_id' => $order->id, 'product_id' => $this->teh->id, 'quantity' => 5,
        ]);
        // Drafts do not move stock.
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_code_sequence_restarts_for_a_new_year(): void
    {
        $staff = $this->userWithRole('staff');
        $this->makeOrder('completed', 'PO-2026-003');

        $this->actingAs($staff)->post('/purchase-orders', $this->validPayload(['order_date' => '2027-01-05']));

        $this->assertDatabaseHas('purchase_orders', ['code' => 'PO-2027-001', 'status' => 'draft']);
    }

    public function test_validation_rejects_bad_orders(): void
    {
        $staff = $this->userWithRole('staff');

        $cases = [
            'no items' => [$this->validPayload(['items' => []]), 'items'],
            'missing supplier' => [$this->validPayload(['supplier_id' => '']), 'supplier_id'],
            'unknown supplier' => [$this->validPayload(['supplier_id' => 9999]), 'supplier_id'],
            'unknown product' => [$this->validPayload(['items' => [['product_id' => 9999, 'quantity' => 1, 'unit_cost' => 100]]]), 'items.0.product_id'],
            'zero quantity' => [$this->validPayload(['items' => [['product_id' => $this->kopi->id, 'quantity' => 0, 'unit_cost' => 28000]]]), 'items.0.quantity'],
            'negative cost' => [$this->validPayload(['items' => [['product_id' => $this->kopi->id, 'quantity' => 1, 'unit_cost' => -5]]]), 'items.0.unit_cost'],
            'duplicate product' => [$this->validPayload(['items' => [
                ['product_id' => $this->kopi->id, 'quantity' => 1, 'unit_cost' => 28000],
                ['product_id' => $this->kopi->id, 'quantity' => 2, 'unit_cost' => 28000],
            ]]), 'items.1.product_id'],
            'bad date' => [$this->validPayload(['order_date' => 'not-a-date']), 'order_date'],
        ];

        foreach ($cases as [$payload, $field]) {
            $this->actingAs($staff)->post('/purchase-orders', $payload)
                ->assertSessionHasErrors([$field]);
        }

        $this->assertDatabaseCount('purchase_orders', 0);
    }

    public function test_staff_can_edit_and_delete_a_draft(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeOrder();

        $this->actingAs($staff)->get("/purchase-orders/{$order->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('purchase-orders/edit')
                ->where('purchaseOrder.code', 'PO-2026-001')
                ->has('purchaseOrder.items', 1)
                ->has('suppliers', 1)
                ->has('products', 2)
                ->etc());

        $this->actingAs($staff)->put("/purchase-orders/{$order->id}", $this->validPayload([
            'items' => [['product_id' => $this->teh->id, 'quantity' => 20, 'unit_cost' => 8500]],
        ]))->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('PO-2026-001', $order->code); // code never changes on edit
        $this->assertSame('170000.00', $order->total); // 20 * 8500
        $this->assertSame(1, $order->items()->count());
        $this->assertSame($this->teh->id, $order->items()->first()->product_id);

        $this->actingAs($staff)->delete("/purchase-orders/{$order->id}")
            ->assertRedirect('/purchase-orders')->assertSessionHas('success');
        $this->assertDatabaseMissing('purchase_orders', ['id' => $order->id]);
        $this->assertDatabaseCount('purchase_order_items', 0); // cascade
    }

    public function test_non_draft_orders_cannot_be_edited_or_deleted(): void
    {
        $staff = $this->userWithRole('staff');

        foreach (['confirmed', 'completed', 'cancelled'] as $i => $status) {
            $order = $this->makeOrder($status, sprintf('PO-2026-%03d', $i + 1));

            $this->actingAs($staff)->get("/purchase-orders/{$order->id}/edit")
                ->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('error');

            $this->actingAs($staff)->put("/purchase-orders/{$order->id}", $this->validPayload())
                ->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('error');

            $this->actingAs($staff)->delete("/purchase-orders/{$order->id}")
                ->assertRedirect("/purchase-orders/{$order->id}")->assertSessionHas('error');

            $this->assertDatabaseHas('purchase_orders', ['id' => $order->id, 'status' => $status, 'total' => '280000.00']);
        }
    }

    public function test_index_search_status_filter_and_show_page(): void
    {
        $staff = $this->userWithRole('staff');
        $other = Supplier::create(['name' => 'CV Distribusi Timur']);
        $draft = $this->makeOrder('draft', 'PO-2026-001');
        $completed = PurchaseOrder::create([
            'code' => 'PO-2026-002', 'supplier_id' => $other->id, 'order_date' => '2026-12-21',
            'status' => 'completed', 'total' => 9000,
        ]);
        $completed->items()->create(['product_id' => $this->teh->id, 'quantity' => 1, 'unit_cost' => 9000]);

        // Search by code and by supplier name.
        $this->actingAs($staff)->get('/purchase-orders?search=PO-2026-002')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('purchase-orders/index')
                ->has('purchaseOrders.data', 1)
                ->where('purchaseOrders.data.0.code', 'PO-2026-002')
                ->where('purchaseOrders.data.0.supplier.name', 'CV Distribusi Timur')
                ->where('purchaseOrders.data.0.items_count', 1)
                ->etc());

        $this->actingAs($staff)->get('/purchase-orders?search=sumber+pangan')
            ->assertInertia(fn (Assert $page) => $page
                ->has('purchaseOrders.data', 1)
                ->where('purchaseOrders.data.0.code', 'PO-2026-001')
                ->etc());

        // Status filter.
        $this->actingAs($staff)->get('/purchase-orders?status=draft')
            ->assertInertia(fn (Assert $page) => $page
                ->has('purchaseOrders.data', 1)
                ->where('purchaseOrders.data.0.status', 'draft')
                ->where('filters.status', 'draft')
                ->etc());

        $this->actingAs($staff)->get("/purchase-orders/{$draft->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('purchase-orders/show')
                ->where('purchaseOrder.code', 'PO-2026-001')
                ->where('purchaseOrder.supplier.name', 'PT Sumber Pangan')
                ->where('purchaseOrder.items.0.product.sku', 'SKU-001')
                ->where('canWrite', true)
                ->etc());
    }

    public function test_viewer_can_read_but_writes_are_forbidden(): void
    {
        $viewer = $this->userWithRole('viewer');
        $order = $this->makeOrder();

        $this->actingAs($viewer)->get('/purchase-orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canWrite', false)->etc());
        $this->actingAs($viewer)->get("/purchase-orders/{$order->id}")->assertOk();

        $this->actingAs($viewer)->get('/purchase-orders/create')->assertForbidden();
        $this->actingAs($viewer)->post('/purchase-orders', $this->validPayload())->assertForbidden();
        $this->actingAs($viewer)->get("/purchase-orders/{$order->id}/edit")->assertForbidden();
        $this->actingAs($viewer)->put("/purchase-orders/{$order->id}", $this->validPayload())->assertForbidden();
        $this->actingAs($viewer)->delete("/purchase-orders/{$order->id}")->assertForbidden();

        $this->assertDatabaseCount('purchase_orders', 1);
    }
}
