<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PlaceholderController;
use App\Http\Controllers\ProductController;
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
    ] as $section => [$controller, $param]) {
        Route::get($section, [$controller, 'index'])->name($section . '.index');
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

    // Tables/models exist; UI arrives in later build sessions (see README).
    foreach (['purchase-orders', 'sales-orders', 'invoices'] as $section) {
        Route::get($section, fn () => app(PlaceholderController::class)($section))->name($section . '.index');
    }
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
