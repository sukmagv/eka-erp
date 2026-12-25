<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PlaceholderController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

// Portfolio demo: land straight on the dashboard (guests go to login).
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Products: everyone can read; viewer is blocked server-side on writes.
    Route::get('products', [ProductController::class, 'index'])->name('products.index');
    Route::middleware('can.write')->group(function () {
        Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('products', [ProductController::class, 'store'])->name('products.store');
        Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
    });

    // Tables/models exist; UI arrives in later build sessions (see README).
    foreach (['customers', 'suppliers', 'purchase-orders', 'sales-orders', 'invoices'] as $section) {
        Route::get($section, fn () => app(PlaceholderController::class)($section))->name($section . '.index');
    }
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
