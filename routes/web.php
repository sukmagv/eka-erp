<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

// Portfolio demo: land straight on the dashboard (guests go to login).
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Everyone can read; viewer is blocked server-side on writes (can.write).
    foreach ([
        'products' => [ProductController::class, 'product'],
        'customers' => [CustomerController::class, 'customer'],
        'suppliers' => [SupplierController::class, 'supplier'],
        'purchase-orders' => [PurchaseOrderController::class, 'purchaseOrder'],
        'sales-orders' => [SalesOrderController::class, 'salesOrder'],
    ] as $section => [$controller, $param]) {
        Route::get($section, [$controller, 'index'])->name($section . '.index');
        // CSV export (session 11): read-only, so viewer may export too.
        // Defined before {param} show routes so "export" is not an id.
        Route::get($section . '/export', [$controller, 'export'])->name($section . '.export');
        Route::middleware('can.write')->group(function () use ($section, $controller, $param) {
            Route::get("{$section}/create", [$controller, 'create'])->name($section . '.create');
            Route::post($section, [$controller, 'store'])->name($section . '.store');
            Route::get("{$section}/{{$param}}/edit", [$controller, 'edit'])->name($section . '.edit');
            Route::put("{$section}/{{$param}}", [$controller, 'update'])->name($section . '.update');
            Route::delete("{$section}/{{$param}}", [$controller, 'destroy'])->name($section . '.destroy');
        });
    }

    // Product detail + stock movement history (session 5). Defined after the
    // loop so GET products/create still wins over products/{product}.
    Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
    Route::post('products/{product}/adjustments', [ProductController::class, 'storeAdjustment'])
        ->middleware('can.write')->name('products.adjustments.store');

    // Purchase order detail (session 6). Defined after the loop so
    // GET purchase-orders/create still wins over purchase-orders/{purchaseOrder}.
    Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');

    // Purchase order lifecycle (session 7): confirm moves stock in, cancel
    // reverses it, complete is status-only. Writes, so viewer gets 403.
    foreach (['confirm', 'complete', 'cancel'] as $action) {
        Route::post("purchase-orders/{purchaseOrder}/{$action}", [PurchaseOrderController::class, $action])
            ->middleware('can.write')->name("purchase-orders.{$action}");
    }

    // Sales order detail (session 8). Defined after the loop so
    // GET sales-orders/create still wins over sales-orders/{salesOrder}.
    Route::get('sales-orders/{salesOrder}', [SalesOrderController::class, 'show'])->name('sales-orders.show');

    // Sales order lifecycle (session 9): confirm moves stock out with
    // oversell protection, cancel reverses it, complete is status-only.
    foreach (['confirm', 'complete', 'cancel'] as $action) {
        Route::post("sales-orders/{salesOrder}/{$action}", [SalesOrderController::class, $action])
            ->middleware('can.write')->name("sales-orders.{$action}");
    }

    // Invoices & payments (session 10): generated from confirmed/completed
    // sales orders, payment status derived from payments. No create/edit/
    // delete of invoices themselves — generate + record payment are the
    // only writes, so viewer gets 403 on both.
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::post('sales-orders/{salesOrder}/invoice', [InvoiceController::class, 'generate'])
        ->middleware('can.write')->name('sales-orders.invoice.generate');
    Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'storePayment'])
        ->middleware('can.write')->name('invoices.payments.store');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
