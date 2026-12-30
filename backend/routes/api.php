<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\UploadController;
use Illuminate\Support\Facades\Route;

// Public health & auth endpoints
Route::get('/health', HealthController::class);
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Protected Sanctum API endpoints
Route::middleware(['auth:sanctum', 'active', 'throttle:120,1'])->group(function () {
    // Auth
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::put('/auth/password', [AuthController::class, 'updatePassword']);

    // Dashboard KPIs
    Route::get('/dashboard', DashboardController::class);

    // Customers
    Route::apiResource('customers', CustomerController::class);

    // Products & Variants
    Route::apiResource('products', ProductController::class);

    // Orders & Fulfillment Checklists
    Route::apiResource('orders', OrderController::class);
    Route::patch('/orders/{order}/confirm', [OrderController::class, 'confirm']);
    Route::patch('/orders/{order}/cancel', [OrderController::class, 'cancel']);
    Route::patch('/orders/{order}/checklist/{stepKey}', [OrderController::class, 'toggleChecklistStep']);

    // Payments
    Route::get('/payments', [PaymentController::class, 'index']);
    Route::post('/orders/{order}/payments', [PaymentController::class, 'store']);
    Route::patch('/payments/{payment}/void', [PaymentController::class, 'void']);

    // Expenses
    Route::apiResource('expenses', ExpenseController::class);

    // Inventory
    Route::apiResource('inventory', InventoryController::class)->parameters(['inventory' => 'inventoryItem']);
    Route::patch('/inventory/{inventoryItem}/adjust', [InventoryController::class, 'adjust']);

    // Supabase S3 Uploads (up to 10 MB)
    Route::post('/uploads', UploadController::class);

    // Delta Sync Engine (Offline-First)
    Route::post('/sync/push', [SyncController::class, 'push']);
    Route::get('/sync/pull', [SyncController::class, 'pull']);
});
