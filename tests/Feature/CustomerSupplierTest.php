<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerSupplierTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    public function test_staff_can_create_and_search_customers(): void
    {
        $staff = $this->userWithRole('staff');
        Customer::create(['name' => 'Minimarket Cahaya', 'email' => 'order@cahaya.test', 'phone' => '0811-111']);

        $this->actingAs($staff)->post('/customers', [
            'name' => 'Kafe Senja', 'email' => 'halo@kafesenja.test',
            'phone' => '0812-222', 'address' => 'Jl. Senja No. 1, Makassar',
        ])->assertRedirect('/customers')->assertSessionHas('success');

        $this->assertDatabaseHas('customers', ['name' => 'Kafe Senja', 'email' => 'halo@kafesenja.test']);

        // Search matches name, email and phone; non-matches are excluded.
        $this->actingAs($staff)->get('/customers?search=senja')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('customers/index')
                ->has('customers.data', 1)
                ->where('customers.data.0.name', 'Kafe Senja')
                ->where('customers.data.0.sales_orders_count', 0)
                ->etc());

        $this->actingAs($staff)->get('/customers?search=0811')
            ->assertInertia(fn (Assert $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.name', 'Minimarket Cahaya')
                ->etc());
    }

    public function test_staff_can_create_and_search_suppliers(): void
    {
        $staff = $this->userWithRole('staff');
        Supplier::create(['name' => 'PT Sumber Pangan', 'email' => 'sales@sumberpangan.test']);

        $this->actingAs($staff)->post('/suppliers', [
            'name' => 'CV Kopi Nusantara', 'phone' => '0821-333',
        ])->assertRedirect('/suppliers')->assertSessionHas('success');

        $this->assertDatabaseHas('suppliers', ['name' => 'CV Kopi Nusantara', 'email' => null]);

        $this->actingAs($staff)->get('/suppliers?search=kopi')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('suppliers/index')
                ->has('suppliers.data', 1)
                ->where('suppliers.data.0.name', 'CV Kopi Nusantara')
                ->where('suppliers.data.0.purchase_orders_count', 0)
                ->etc());
    }

    public function test_validation_requires_name_and_valid_email(): void
    {
        $staff = $this->userWithRole('staff');

        $this->actingAs($staff)->post('/customers', ['name' => '', 'email' => 'not-an-email'])
            ->assertSessionHasErrors(['name', 'email']);
        $this->actingAs($staff)->post('/suppliers', ['email' => 'also-not-an-email'])
            ->assertSessionHasErrors(['name', 'email']);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('suppliers', 0);
    }

    public function test_viewer_is_read_only_for_customers_and_suppliers(): void
    {
        $customer = Customer::create(['name' => 'Minimarket Cahaya']);
        $supplier = Supplier::create(['name' => 'PT Sumber Pangan']);
        $viewer = $this->userWithRole('viewer');

        foreach (['customers' => $customer, 'suppliers' => $supplier] as $section => $record) {
            $this->actingAs($viewer)->get("/{$section}")->assertOk();
            $this->actingAs($viewer)->get("/{$section}/create")->assertForbidden();
            $this->actingAs($viewer)->post("/{$section}", ['name' => 'Nope'])->assertForbidden();
            $this->actingAs($viewer)->get("/{$section}/{$record->id}/edit")->assertForbidden();
            $this->actingAs($viewer)->put("/{$section}/{$record->id}", ['name' => 'Changed'])->assertForbidden();
            $this->actingAs($viewer)->delete("/{$section}/{$record->id}")->assertForbidden();
        }

        $this->assertDatabaseHas('customers', ['name' => 'Minimarket Cahaya']);
        $this->assertDatabaseHas('suppliers', ['name' => 'PT Sumber Pangan']);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('suppliers', 1);
    }

    public function test_customer_with_sales_orders_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $customer = Customer::create(['name' => 'Kafe Senja']);
        SalesOrder::create(['code' => 'SO-TEST-001', 'customer_id' => $customer->id, 'status' => 'confirmed', 'total' => 100000]);

        $this->actingAs($admin)->delete("/customers/{$customer->id}")
            ->assertRedirect('/customers')
            ->assertSessionHas('error');

        $this->assertDatabaseHas('customers', ['id' => $customer->id]);
    }

    public function test_supplier_with_purchase_orders_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $supplier = Supplier::create(['name' => 'PT Sumber Pangan']);
        PurchaseOrder::create(['code' => 'PO-TEST-001', 'supplier_id' => $supplier->id, 'status' => 'confirmed', 'total' => 500000]);

        $this->actingAs($admin)->delete("/suppliers/{$supplier->id}")
            ->assertRedirect('/suppliers')
            ->assertSessionHas('error');

        $this->assertDatabaseHas('suppliers', ['id' => $supplier->id]);
    }

    public function test_customer_and_supplier_without_orders_can_be_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $customer = Customer::create(['name' => 'Toko Sepi']);
        $supplier = Supplier::create(['name' => 'CV Sepi']);

        $this->actingAs($admin)->delete("/customers/{$customer->id}")
            ->assertRedirect('/customers')->assertSessionHas('success');
        $this->actingAs($admin)->delete("/suppliers/{$supplier->id}")
            ->assertRedirect('/suppliers')->assertSessionHas('success');

        $this->assertDatabaseMissing('customers', ['id' => $customer->id]);
        $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
    }
}
