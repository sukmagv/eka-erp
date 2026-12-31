<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Session 11: CSV export on every index page. Export respects the
 * current search/status filters, streams with a UTF-8 BOM for Excel,
 * keeps money as plain numbers, and is read-only — viewer may export,
 * guests may not.
 */
class CsvExportTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Product $mie;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create(['name' => 'Toko Berkah Jaya', 'email' => 'berkah@example.test']);
        Customer::create(['name' => 'Minimarket Cahaya']);
        Supplier::create(['name' => 'PT Sumber Pangan']);
        Supplier::create(['name' => 'CV Aneka Sembako']);

        $category = Category::create(['name' => 'Makanan']);
        $this->mie = Product::create([
            'sku' => 'SKU-003', 'name' => 'Mie Instan Goreng', 'category_id' => $category->id,
            'cost_price' => 95000, 'selling_price' => 112000, 'reorder_level' => 8,
        ]);
        Product::create([
            'sku' => 'SKU-001', 'name' => 'Kopi Bubuk Robusta 200g', 'category_id' => $category->id,
            'cost_price' => 28000, 'selling_price' => 39000, 'reorder_level' => 20,
        ]);
        StockMovement::create(['product_id' => $this->mie->id, 'type' => 'in', 'quantity' => 5, 'reference_type' => 'manual', 'note' => 'Opening stock']);

        $supplier = Supplier::where('name', 'PT Sumber Pangan')->sole();
        PurchaseOrder::create([
            'code' => 'PO-2026-001', 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-01', 'status' => 'completed', 'total' => 476000,
        ]);
        PurchaseOrder::create([
            'code' => 'PO-2026-002', 'supplier_id' => $supplier->id,
            'order_date' => '2026-12-20', 'status' => 'draft', 'total' => 100000,
        ]);

        $confirmed = SalesOrder::create([
            'code' => 'SO-2026-001', 'customer_id' => $this->customer->id,
            'order_date' => '2026-12-10', 'status' => 'confirmed', 'total' => 462500,
        ]);
        SalesOrder::create([
            'code' => 'SO-2026-002', 'customer_id' => $this->customer->id,
            'order_date' => '2026-12-28', 'status' => 'draft', 'total' => 50000,
        ]);

        $partial = Invoice::create([
            'code' => 'INV-2026-001', 'sales_order_id' => $confirmed->id,
            'total' => 462500, 'due_date' => now()->subDay()->toDateString(),
        ]);
        Payment::create([
            'invoice_id' => $partial->id, 'amount' => 200000,
            'method' => 'transfer', 'paid_at' => now()->toDateString(),
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    private function exportAs(string $role, string $url): string
    {
        $response = $this->actingAs($this->userWithRole($role))->get($url);

        $response->assertOk();
        $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));

        return $response->streamedContent();
    }

    public function test_products_export_has_bom_header_derived_stock_and_plain_numbers(): void
    {
        $csv = $this->exportAs('staff', '/products/export');

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('SKU,Product,Category,"Cost price","Selling price","Current stock","Reorder level","Low stock"', $csv);
        // Mie: stock 5 derived from movements, below reorder 8, plain money.
        $this->assertStringContainsString('SKU-003,"Mie Instan Goreng",Makanan,95000,112000,5,8,yes', $csv);
        $this->assertStringNotContainsString('Rp', $csv);
    }

    public function test_export_respects_search_filter(): void
    {
        $csv = $this->exportAs('staff', '/products/export?search=mie');

        $this->assertStringContainsString('Mie Instan Goreng', $csv);
        $this->assertStringNotContainsString('Kopi Bubuk', $csv);

        $csv = $this->exportAs('staff', '/customers/export?search=berkah');
        $this->assertStringContainsString('Toko Berkah Jaya', $csv);
        $this->assertStringNotContainsString('Minimarket Cahaya', $csv);
    }

    public function test_customers_and_suppliers_export(): void
    {
        $csv = $this->exportAs('staff', '/customers/export');
        $this->assertStringContainsString('Name,Email,Phone,Address,"Sales orders"', $csv);
        $this->assertStringContainsString('"Toko Berkah Jaya",berkah@example.test,,,2', $csv);

        $csv = $this->exportAs('staff', '/suppliers/export');
        $this->assertStringContainsString('Name,Email,Phone,Address,"Purchase orders"', $csv);
        $this->assertStringContainsString('"PT Sumber Pangan",,,,2', $csv);
    }

    public function test_order_exports_respect_status_filter(): void
    {
        $csv = $this->exportAs('staff', '/purchase-orders/export?status=draft');
        $this->assertStringContainsString('PO-2026-002', $csv);
        $this->assertStringNotContainsString('PO-2026-001', $csv);
        $this->assertStringContainsString('Code,"Order date",Supplier,Status,Items,Total,Notes', $csv);

        $csv = $this->exportAs('staff', '/sales-orders/export?status=confirmed');
        $this->assertStringContainsString('SO-2026-001', $csv);
        $this->assertStringNotContainsString('SO-2026-002', $csv);
        $this->assertStringContainsString('462500', $csv);
    }

    public function test_invoice_export_has_derived_paid_remaining_status_and_overdue(): void
    {
        $csv = $this->exportAs('staff', '/invoices/export?status=partial');

        $this->assertStringContainsString('Invoice,"Sales order",Customer,Issued,"Due date",Total,Paid,Remaining,"Payment status",Overdue', $csv);
        $this->assertStringContainsString('INV-2026-001,SO-2026-001,"Toko Berkah Jaya"', $csv);
        $this->assertStringContainsString(',462500,200000,262500,partial,yes', $csv);

        // The same invoice is not in the paid export.
        $csv = $this->exportAs('staff', '/invoices/export?status=paid');
        $this->assertStringNotContainsString('INV-2026-001', $csv);
    }

    public function test_export_filename_is_dated(): void
    {
        $response = $this->actingAs($this->userWithRole('staff'))->get('/products/export');

        $response->assertOk();
        $this->assertStringContainsString(
            'products-'.now()->toDateString().'.csv',
            $response->headers->get('Content-Disposition'),
        );
    }

    public function test_viewer_may_export_but_guests_may_not(): void
    {
        // Exporting is read-only, so viewer is allowed on every resource.
        foreach (['products', 'customers', 'suppliers', 'purchase-orders', 'sales-orders', 'invoices'] as $section) {
            $this->exportAs('viewer', "/{$section}/export");
        }

        auth()->logout();
        foreach (['products', 'customers', 'suppliers', 'purchase-orders', 'sales-orders', 'invoices'] as $section) {
            $this->get("/{$section}/export")->assertRedirect('/login');
        }
    }
}
