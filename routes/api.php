<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\SyncController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;


/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/
Route::post('/receive-sync', [SyncController::class, 'receiveSync'])->name('api.receive_sync');
Route::post('/pull-sales', [SyncController::class, 'exportSales'])->name('api.pull_sales');
Route::post('/pull-purchases', [SyncController::class, 'exportPurchases'])->name('api.pull_purchases');
Route::post('/pull-inward-gatepasses', [SyncController::class, 'exportInwardGatepasses'])->name('api.pull_inward_gatepasses');
Route::post('/pull-stock-transfers', [SyncController::class, 'exportStockTransfers'])->name('api.pull_stock_transfers');
Route::post('/pull-stock-adjustments', [SyncController::class, 'exportStockAdjustments'])->name('api.pull_stock_adjustments');
Route::post('/pull-categories', [SyncController::class, 'exportCategories'])->name('api.pull_categories');
Route::post('/pull-masters', [SyncController::class, 'exportMasters'])->name('api.pull_masters');
Route::post('/pull-sale-returns', [SyncController::class, 'exportSaleReturns'])->name('api.pull_sale_returns');
Route::post('/pull-sale-exchanges', [SyncController::class, 'exportSaleExchanges'])->name('api.pull_sale_exchanges');

// ---------------------------------------------------------
// FRONTEND HEADLESS API ROUTES
// ---------------------------------------------------------

// Public Routes
Route::post('/register', [\App\Http\Controllers\Api\AuthApiController::class, 'register']);
Route::post('/login', [\App\Http\Controllers\Api\AuthApiController::class, 'login']);

Route::get('/settings', [\App\Http\Controllers\Api\WebsiteSettingsApiController::class, 'index']);
Route::get('/categories', [\App\Http\Controllers\Api\CategoryApiController::class, 'index']);
Route::get('/products', [\App\Http\Controllers\Api\ProductApiController::class, 'index']);
Route::get('/products/{id}', [\App\Http\Controllers\Api\ProductApiController::class, 'show']);
Route::post('/checkout', [\App\Http\Controllers\Api\CheckoutApiController::class, 'placeOrder']);
Route::post('/checkout/validate-coupon', [\App\Http\Controllers\Api\CheckoutApiController::class, 'validateCoupon']);

// Authenticated Routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [\App\Http\Controllers\Api\AuthApiController::class, 'logout']);
    Route::get('/user', [\App\Http\Controllers\Api\AuthApiController::class, 'user']);
    Route::get('/customer/orders', [\App\Http\Controllers\Api\CustomerDashboardController::class, 'getOrders']);
});