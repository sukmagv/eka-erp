<?php

namespace Database\Seeders;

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
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Deterministic demo data: Indonesian distributor, prices in Rupiah.
 * Stock is seeded ONLY as stock_movements (opening + PO in + SO out),
 * so derived stock, low-stock alerts and dashboard revenue are all real.
 * Ends with exactly two products below reorder level:
 * Mie Instan Goreng (5 <= 8) and Deterjen Cair 1.8L (11 <= 15).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // --- Demo users (password: "password" for all) ---
        $users = [];
        foreach ([
            ['Admin Demo', 'admin@erp.test', 'admin'],
            ['Staff Demo', 'staff@erp.test', 'staff'],
            ['Viewer Demo', 'viewer@erp.test', 'viewer'],
        ] as [$name, $email, $role]) {
            $user = User::firstOrNew(['email' => $email]);
            $user->forceFill([
                'name' => $name,
                'password' => Hash::make('password'),
                'role' => $role,
                'email_verified_at' => now(),
            ])->save();
            $users[$role] = $user;
        }
        $admin = $users['admin'];

        // --- Master data ---
        $categories = collect(['Minuman', 'Makanan Ringan', 'Kebutuhan Rumah', 'Perawatan Diri'])
            ->mapWithKeys(fn ($name) => [$name => Category::updateOrCreate(['name' => $name])]);

        // sku, name, category, cost, selling, reorder, opening stock
        $productRows = [
            ['SKU-001', 'Kopi Bubuk Robusta 200g', 'Minuman', 28000, 39000, 20, 20],
            ['SKU-002', 'Teh Melati Celup 25s', 'Minuman', 9000, 14500, 30, 50],
            ['SKU-003', 'Susu UHT Coklat 1L', 'Minuman', 16500, 22500, 24, 12],
            ['SKU-004', 'Keripik Singkong Balado', 'Makanan Ringan', 7000, 12000, 40, 120],
            ['SKU-005', 'Biskuit Kelapa 300g', 'Makanan Ringan', 11000, 17500, 30, 110],
            ['SKU-006', 'Mie Instan Goreng (karton)', 'Makanan Ringan', 98000, 118000, 8, 7],
            ['SKU-007', 'Sabun Cuci Piring 800ml', 'Kebutuhan Rumah', 13500, 19800, 20, 42],
            ['SKU-008', 'Deterjen Cair 1.8L', 'Kebutuhan Rumah', 34000, 47500, 15, 11],
            ['SKU-009', 'Shampo Herbal 340ml', 'Perawatan Diri', 27000, 38500, 15, 16],
            ['SKU-010', 'Pasta Gigi Mint 190g', 'Perawatan Diri', 14000, 21000, 25, 137],
        ];
        $products = [];
        foreach ($productRows as [$sku, $name, $cat, $cost, $selling, $reorder, $opening]) {
            $products[$sku] = Product::updateOrCreate(['sku' => $sku], [
                'name' => $name,
                'category_id' => $categories[$cat]->id,
                'cost_price' => $cost,
                'selling_price' => $selling,
                'reorder_level' => $reorder,
            ]);
            $products[$sku]->opening_stock = $opening; // seeder-only, not a DB column
        }

        $customers = [];
        foreach ([
            ['Toko Berkah Jaya', 'berkah@example.com', '081200000001'],
            ['Warung Bu Sari', 'sari@example.com', '081200000002'],
            ['Minimarket Cahaya', 'cahaya@example.com', '081200000003'],
            ['Kafe Senja', 'senja@example.com', '081200000004'],
            ['Toko Makmur Abadi', 'makmur@example.com', '081200000005'],
        ] as [$name, $email, $phone]) {
            $customers[$name] = Customer::updateOrCreate(['email' => $email], ['name' => $name, 'phone' => $phone]);
        }

        $suppliers = [];
        foreach ([
            ['PT Sumber Pangan', 'sales@sumberpangan.example.com', '0215550101'],
            ['CV Distribusi Timur', 'order@distimur.example.com', '04115550102'],
            ['PT Nusantara FMCG', 'hello@nusantarafmcg.example.com', '0215550103'],
        ] as [$name, $email, $phone]) {
            $suppliers[$name] = Supplier::updateOrCreate(['email' => $email], ['name' => $name, 'phone' => $phone]);
        }

        if (SalesOrder::exists()) {
            return; // transactions already seeded; keep re-seeding idempotent
        }

        $year = now()->year;
        $move = function (Product $p, string $type, int $qty, ?string $refType, ?int $refId, string $note, Carbon $at) use ($admin) {
            $m = new StockMovement();
            $m->forceFill([
                'product_id' => $p->id, 'type' => $type, 'quantity' => $qty,
                'reference_type' => $refType, 'reference_id' => $refId,
                'note' => $note, 'created_by' => $admin->id,
                'created_at' => $at, 'updated_at' => $at,
            ])->save();
        };

        // Opening stock (~3 months ago) — as movements, never a column.
        foreach ($products as $product) {
            $move($product, 'in', $product->opening_stock, 'manual', null, 'Opening stock', now()->subDays(90));
        }

        // --- Purchase orders: confirmed/completed = stock in ---
        $purchaseOrders = [
            // code suffix, supplier, status, days ago, [sku => qty]
            [1, 'PT Sumber Pangan', 'completed', 70, ['SKU-001' => 60, 'SKU-006' => 20, 'SKU-008' => 30]],
            [2, 'CV Distribusi Timur', 'completed', 35, ['SKU-004' => 100, 'SKU-007' => 40, 'SKU-002' => 60]],
            [3, 'PT Nusantara FMCG', 'confirmed', 6, ['SKU-001' => 40, 'SKU-003' => 48, 'SKU-009' => 24]],
        ];
        foreach ($purchaseOrders as [$n, $supplierName, $status, $daysAgo, $items]) {
            $at = now()->subDays($daysAgo);
            $po = new PurchaseOrder();
            $po->forceFill([
                'code' => sprintf('PO-%d-%03d', $year, $n),
                'supplier_id' => $suppliers[$supplierName]->id,
                'status' => $status, 'total' => 0, 'created_by' => $admin->id,
                'order_date' => $at->toDateString(),
                'created_at' => $at, 'updated_at' => $at,
            ])->save();
            foreach ($items as $sku => $qty) {
                $po->items()->create([
                    'product_id' => $products[$sku]->id,
                    'quantity' => $qty,
                    'unit_cost' => $products[$sku]->cost_price,
                ]);
                $move($products[$sku], 'in', $qty, 'purchase_order', $po->id, "{$po->code} confirmed — {$supplierName}", $at);
            }
            $po->recalculateTotal();
        }

        // --- Sales orders: confirmed/completed = stock out + invoice ---
        // code suffix, customer, status, days ago, [sku => qty], payments [[daysAgo, amount], ...] ('full' = pay in full)
        $salesOrders = [
            [1, 'Toko Berkah Jaya', 'completed', 85, ['SKU-010' => 40, 'SKU-005' => 30], [[82, 'full']]],
            [2, 'Minimarket Cahaya', 'completed', 60, ['SKU-003' => 24, 'SKU-007' => 22], [[58, 'full']]],
            [3, 'Minimarket Cahaya', 'completed', 50, ['SKU-001' => 36, 'SKU-004' => 40, 'SKU-006' => 12], [[48, 'full']]],
            [4, 'Kafe Senja', 'completed', 28, ['SKU-001' => 20, 'SKU-002' => 25, 'SKU-009' => 12], [[25, 800000]]],
            [5, 'Toko Berkah Jaya', 'confirmed', 12, ['SKU-004' => 60, 'SKU-005' => 24, 'SKU-010' => 30], [[10, 900000]]],
            [6, 'Warung Bu Sari', 'confirmed', 3, ['SKU-006' => 10, 'SKU-008' => 30, 'SKU-007' => 18], [[2, 1500000]]],
            [7, 'Toko Makmur Abadi', 'draft', 1, ['SKU-003' => 12, 'SKU-001' => 10], []],
        ];
        foreach ($salesOrders as [$n, $customerName, $status, $daysAgo, $items, $payments]) {
            $at = now()->subDays($daysAgo);
            $so = new SalesOrder();
            $so->forceFill([
                'code' => sprintf('SO-%d-%03d', $year, $n),
                'customer_id' => $customers[$customerName]->id,
                'status' => $status, 'total' => 0, 'created_by' => $admin->id,
                'order_date' => $at->toDateString(),
                'created_at' => $at, 'updated_at' => $at,
            ])->save();
            foreach ($items as $sku => $qty) {
                $so->items()->create([
                    'product_id' => $products[$sku]->id,
                    'quantity' => $qty,
                    'unit_price' => $products[$sku]->selling_price,
                ]);
                if ($status !== 'draft') {
                    $move($products[$sku], 'out', -$qty, 'sales_order', $so->id, "{$so->code} confirmed — {$customerName}", $at);
                }
            }
            $so->recalculateTotal();

            if ($status !== 'draft') {
                $invoice = new Invoice();
                $invoice->forceFill([
                    'code' => sprintf('INV-%d-%03d', $year, $n),
                    'sales_order_id' => $so->id,
                    'total' => $so->total,
                    'due_date' => $at->copy()->addDays(14)->toDateString(),
                    'created_at' => $at, 'updated_at' => $at,
                ])->save();
                foreach ($payments as [$payDaysAgo, $amount]) {
                    $paidAt = now()->subDays($payDaysAgo);
                    $payment = new Payment();
                    $payment->forceFill([
                        'invoice_id' => $invoice->id,
                        'amount' => $amount === 'full' ? $so->total : $amount,
                        'method' => 'transfer',
                        'paid_at' => $paidAt,
                        'created_at' => $paidAt, 'updated_at' => $paidAt,
                    ])->save();
                }
            }
        }

        // One manual adjustment (stock opname) for a realistic activity feed.
        $move($products['SKU-005'], 'adjustment', -2, 'manual', null, 'Stock opname adjustment', now()->subDays(15));
    }
}
