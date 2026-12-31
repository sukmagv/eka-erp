<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SalesOrderTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $kopi;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create(['name' => 'Toko Berkah Jaya', 'email' => 'berkah@example.test']);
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
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-26',
            'notes' => 'Deliver on Friday',
            'items' => [
                ['product_id' => $this->kopi->id, 'quantity' => 10, 'unit_price' => 39000],
                ['product_id' => $this->teh->id, 'quantity' => 5, 'unit_price' => 14500],
            ],
        ], $overrides);
    }

    private function makeOrder(string $status = 'draft', string $code = 'SO-2026-001'): SalesOrder
    {
        $order = SalesOrder::create([
            'code' => $code,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-20',
            'status' => $status,
            'total' => 390000,
        ]);
        $order->items()->create(['product_id' => $this->kopi->id, 'quantity' => 10, 'unit_price' => 39000]);

        return $order;
    }

    public function test_staff_can_create_draft_with_items_total_and_generated_code(): void
    {
        $staff = $this->userWithRole('staff');
        $this->makeOrder('completed', 'SO-2026-003'); // seeded-style history

        // Client-sent code/status/total must be ignored.
        $response = $this->actingAs($staff)->post('/sales-orders', $this->validPayload([
            'code' => 'SO-HACKED',
            'status' => 'completed',
            'total' => 1,
        ]));

        $order = SalesOrder::where('status', 'draft')->firstOrFail();
        $response->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('success');

        // Next code after SO-2026-003; total = 10*39000 + 5*14500, server-side.
        $this->assertSame('SO-2026-004', $order->code);
        $this->assertSame('462500.00', $order->total);
        $this->assertSame('2026-12-26', $order->order_date->format('Y-m-d'));
        $this->assertSame($staff->id, $order->created_by);
        $this->assertDatabaseCount('sales_order_items', 3);
        $this->assertDatabaseHas('sales_order_items', [
            'sales_order_id' => $order->id, 'product_id' => $this->teh->id, 'quantity' => 5,
        ]);
        // Drafts do not move stock.
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_code_sequence_restarts_for_a_new_year(): void
    {
        $staff = $this->userWithRole('staff');
        $this->makeOrder('completed', 'SO-2026-003');

        $this->actingAs($staff)->post('/sales-orders', $this->validPayload(['order_date' => '2027-01-05']));

        $this->assertDatabaseHas('sales_orders', ['code' => 'SO-2027-001', 'status' => 'draft']);
    }

    public function test_validation_rejects_bad_orders(): void
    {
        $staff = $this->userWithRole('staff');

        $cases = [
            'no items' => [$this->validPayload(['items' => []]), 'items'],
            'missing customer' => [$this->validPayload(['customer_id' => '']), 'customer_id'],
            'unknown customer' => [$this->validPayload(['customer_id' => 9999]), 'customer_id'],
            'unknown product' => [$this->validPayload(['items' => [['product_id' => 9999, 'quantity' => 1, 'unit_price' => 100]]]), 'items.0.product_id'],
            'zero quantity' => [$this->validPayload(['items' => [['product_id' => $this->kopi->id, 'quantity' => 0, 'unit_price' => 39000]]]), 'items.0.quantity'],
            'negative price' => [$this->validPayload(['items' => [['product_id' => $this->kopi->id, 'quantity' => 1, 'unit_price' => -5]]]), 'items.0.unit_price'],
            'duplicate product' => [$this->validPayload(['items' => [
                ['product_id' => $this->kopi->id, 'quantity' => 1, 'unit_price' => 39000],
                ['product_id' => $this->kopi->id, 'quantity' => 2, 'unit_price' => 39000],
            ]]), 'items.1.product_id'],
            'bad date' => [$this->validPayload(['order_date' => 'not-a-date']), 'order_date'],
        ];

        foreach ($cases as [$payload, $field]) {
            $this->actingAs($staff)->post('/sales-orders', $payload)
                ->assertSessionHasErrors([$field]);
        }

        $this->assertDatabaseCount('sales_orders', 0);
    }

    public function test_staff_can_edit_and_delete_a_draft(): void
    {
        $staff = $this->userWithRole('staff');
        $order = $this->makeOrder();

        $this->actingAs($staff)->get("/sales-orders/{$order->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sales-orders/edit')
                ->where('salesOrder.code', 'SO-2026-001')
                ->has('salesOrder.items', 1)
                ->has('customers', 1)
                ->has('products', 2)
                ->where('products.0.current_stock', 0) // stock hint rides along
                ->etc());

        $this->actingAs($staff)->put("/sales-orders/{$order->id}", $this->validPayload([
            'items' => [['product_id' => $this->teh->id, 'quantity' => 20, 'unit_price' => 14000]],
        ]))->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('SO-2026-001', $order->code); // code never changes on edit
        $this->assertSame('280000.00', $order->total); // 20 * 14000
        $this->assertSame(1, $order->items()->count());
        $this->assertSame($this->teh->id, $order->items()->first()->product_id);

        $this->actingAs($staff)->delete("/sales-orders/{$order->id}")
            ->assertRedirect('/sales-orders')->assertSessionHas('success');
        $this->assertDatabaseMissing('sales_orders', ['id' => $order->id]);
        $this->assertDatabaseCount('sales_order_items', 0); // cascade
    }

    public function test_non_draft_orders_cannot_be_edited_or_deleted(): void
    {
        $staff = $this->userWithRole('staff');

        foreach (['confirmed', 'completed', 'cancelled'] as $i => $status) {
            $order = $this->makeOrder($status, sprintf('SO-2026-%03d', $i + 1));

            $this->actingAs($staff)->get("/sales-orders/{$order->id}/edit")
                ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('error');

            $this->actingAs($staff)->put("/sales-orders/{$order->id}", $this->validPayload())
                ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('error');

            $this->actingAs($staff)->delete("/sales-orders/{$order->id}")
                ->assertRedirect("/sales-orders/{$order->id}")->assertSessionHas('error');

            $this->assertDatabaseHas('sales_orders', ['id' => $order->id, 'status' => $status, 'total' => '390000.00']);
        }
    }

    public function test_index_search_status_filter_and_show_page(): void
    {
        $staff = $this->userWithRole('staff');
        $other = Customer::create(['name' => 'Minimarket Cahaya']);
        $draft = $this->makeOrder('draft', 'SO-2026-001');
        $completed = SalesOrder::create([
            'code' => 'SO-2026-002', 'customer_id' => $other->id, 'order_date' => '2026-12-21',
            'status' => 'completed', 'total' => 14500,
        ]);
        $completed->items()->create(['product_id' => $this->teh->id, 'quantity' => 1, 'unit_price' => 14500]);

        // Search by code and by customer name.
        $this->actingAs($staff)->get('/sales-orders?search=SO-2026-002')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sales-orders/index')
                ->has('salesOrders.data', 1)
                ->where('salesOrders.data.0.code', 'SO-2026-002')
                ->where('salesOrders.data.0.customer.name', 'Minimarket Cahaya')
                ->where('salesOrders.data.0.items_count', 1)
                ->etc());

        $this->actingAs($staff)->get('/sales-orders?search=berkah+jaya')
            ->assertInertia(fn (Assert $page) => $page
                ->has('salesOrders.data', 1)
                ->where('salesOrders.data.0.code', 'SO-2026-001')
                ->etc());

        // Status filter.
        $this->actingAs($staff)->get('/sales-orders?status=draft')
            ->assertInertia(fn (Assert $page) => $page
                ->has('salesOrders.data', 1)
                ->where('salesOrders.data.0.status', 'draft')
                ->where('filters.status', 'draft')
                ->etc());

        $this->actingAs($staff)->get("/sales-orders/{$draft->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sales-orders/show')
                ->where('salesOrder.code', 'SO-2026-001')
                ->where('salesOrder.customer.name', 'Toko Berkah Jaya')
                ->where('salesOrder.items.0.product.sku', 'SKU-001')
                ->where('canWrite', true)
                ->etc());
    }

    public function test_viewer_can_read_but_writes_are_forbidden(): void
    {
        $viewer = $this->userWithRole('viewer');
        $order = $this->makeOrder();

        $this->actingAs($viewer)->get('/sales-orders')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canWrite', false)->etc());
        $this->actingAs($viewer)->get("/sales-orders/{$order->id}")->assertOk();

        $this->actingAs($viewer)->get('/sales-orders/create')->assertForbidden();
        $this->actingAs($viewer)->post('/sales-orders', $this->validPayload())->assertForbidden();
        $this->actingAs($viewer)->get("/sales-orders/{$order->id}/edit")->assertForbidden();
        $this->actingAs($viewer)->put("/sales-orders/{$order->id}", $this->validPayload())->assertForbidden();
        $this->actingAs($viewer)->delete("/sales-orders/{$order->id}")->assertForbidden();

        $this->assertDatabaseCount('sales_orders', 1);
    }

    public function test_draft_may_exceed_current_stock_without_moving_it(): void
    {
        $staff = $this->userWithRole('staff');
        // Only 5 kopi in stock; a draft for 999 is allowed (hint only).
        // The oversell block belongs to confirmation in session 9.
        $this->kopi->stockMovements()->create([
            'type' => 'in', 'quantity' => 5, 'reference_type' => 'manual', 'note' => 'Opening stock',
        ]);

        $this->actingAs($staff)->post('/sales-orders', $this->validPayload([
            'items' => [['product_id' => $this->kopi->id, 'quantity' => 999, 'unit_price' => 39000]],
        ]))->assertSessionHas('success');

        $this->assertDatabaseHas('sales_orders', ['status' => 'draft', 'total' => '38961000.00']);
        $this->assertSame(5, $this->kopi->fresh()->current_stock);
        $this->assertDatabaseCount('stock_movements', 1); // opening only
    }
}
