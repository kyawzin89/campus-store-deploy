<?php

use App\Http\Controllers\WebStoreController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

Route::get('/login', [WebStoreController::class, 'showLogin'])->name('login');
Route::post('/login', [WebStoreController::class, 'login'])->name('login.post');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [WebStoreController::class, 'logout'])->name('logout');

    // POS Terminal (Cashier & Admin)
    Route::get('/pos', [WebStoreController::class, 'pos'])->name('pos.index');
    Route::post('/pos/promptpay-qr', [WebStoreController::class, 'generatePromptPayQr'])->name('pos.promptpay.qr');
    Route::post('/pos/checkout', [WebStoreController::class, 'checkout'])->name('pos.checkout');
    Route::post('/pos/orders/{order}/void', [WebStoreController::class, 'voidOrder'])->name('pos.orders.void');
    Route::post('/pos/orders/{order}/items/{item}/remove', [WebStoreController::class, 'removeOrderItem'])->name('pos.orders.items.remove');

    // Inventory & Sales Dashboard (Admin only)
    Route::middleware('admin')->group(function () {
        Route::get('/inventory', [WebStoreController::class, 'inventory'])->name('admin.inventory');
        Route::post('/inventory/products', [WebStoreController::class, 'storeProduct'])->name('admin.products.store');
        Route::put('/inventory/products/{product}', [WebStoreController::class, 'updateProduct'])->name('admin.products.update');
        Route::delete('/inventory/products/{product}', [WebStoreController::class, 'destroyProduct'])->name('admin.products.destroy');
    });
});

Route::view('/spa', 'spa')->name('spa.index');
