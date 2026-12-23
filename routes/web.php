<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Deliveries\DeliveryController;
use App\Http\Controllers\Fulfillment\FulfillmentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Orders\OrderController;
use App\Http\Controllers\Payments\PaymentController;
use App\Http\Controllers\Production\ProductionController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Settings\SettingController;
use App\Http\Controllers\Staff\StaffController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Guest-only authentication routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

// Authenticated & active staff routes
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    // Categories
    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', [CategoryController::class, 'index'])->middleware('permission:products.view')->name('index');
        Route::middleware('permission:products.manage')->group(function () {
            Route::get('/create', [CategoryController::class, 'create'])->name('create');
            Route::post('/', [CategoryController::class, 'store'])->name('store');
            Route::get('/{category}/edit', [CategoryController::class, 'edit'])->name('edit');
            Route::put('/{category}', [CategoryController::class, 'update'])->name('update');
            Route::patch('/{category}/toggle-active', [CategoryController::class, 'toggleActive'])->name('toggle-active');
            Route::delete('/{category}', [CategoryController::class, 'destroy'])->name('destroy');
        });
    });

    // Products & Variants
    Route::prefix('products')->name('products.')->group(function () {
        Route::middleware('permission:products.manage')->group(function () {
            Route::get('/create', [ProductController::class, 'create'])->name('create');
            Route::post('/', [ProductController::class, 'store'])->name('store');
            Route::get('/{product}/edit', [ProductController::class, 'edit'])->name('edit');
            Route::put('/{product}', [ProductController::class, 'update'])->name('update');
            Route::patch('/{product}/toggle-archive', [ProductController::class, 'toggleArchive'])->name('toggle-archive');
            Route::delete('/{product}', [ProductController::class, 'destroy'])->name('destroy');
        });
        Route::get('/', [ProductController::class, 'index'])->middleware('permission:products.view')->name('index');
        Route::get('/{product}', [ProductController::class, 'show'])->middleware('permission:products.view')->name('show');
    });

    // Customers
    Route::prefix('customers')->name('customers.')->group(function () {
        Route::middleware('permission:customers.manage')->group(function () {
            Route::get('/create', [CustomerController::class, 'create'])->name('create');
            Route::post('/', [CustomerController::class, 'store'])->name('store');
            Route::get('/{customer}/edit', [CustomerController::class, 'edit'])->name('edit');
            Route::put('/{customer}', [CustomerController::class, 'update'])->name('update');
        });
        Route::delete('/{customer}', [CustomerController::class, 'destroy'])->middleware('permission:customers.archive')->name('destroy');
        Route::get('/', [CustomerController::class, 'index'])->middleware('permission:customers.view')->name('index');
        Route::get('/{customer}', [CustomerController::class, 'show'])->middleware('permission:customers.view')->name('show');
    });

    // Orders
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::middleware('permission:orders.create')->group(function () {
            Route::get('/create', [OrderController::class, 'create'])->name('create');
            Route::post('/', [OrderController::class, 'store'])->name('store');
        });
        Route::get('/', [OrderController::class, 'index'])->middleware('permission:orders.view')->name('index');
        Route::get('/{order}', [OrderController::class, 'show'])->name('show');
        Route::get('/{order}/edit', [OrderController::class, 'edit'])->name('edit');
        Route::put('/{order}', [OrderController::class, 'update'])->name('update');
        Route::patch('/{order}/confirm', [OrderController::class, 'confirm'])->name('confirm');
        Route::patch('/{order}/cancel', [OrderController::class, 'cancel'])->name('cancel');
        Route::post('/{order}/payments', [PaymentController::class, 'store'])->name('payments.store');
    });

    // Payments
    Route::prefix('payments')->name('payments.')->group(function () {
        Route::get('/', [PaymentController::class, 'index'])->middleware('permission:payments.view')->name('index');
        Route::patch('/{payment}/void', [PaymentController::class, 'void'])->middleware('permission:payments.void_or_refund')->name('void');
    });

    // Kitchen Production
    Route::prefix('production')->name('production.')->middleware('permission:production.view')->group(function () {
        Route::get('/', [ProductionController::class, 'index'])->name('index');
        Route::get('/{task}', [ProductionController::class, 'show'])->name('show');
        Route::patch('/{task}/assign', [ProductionController::class, 'assign'])->name('assign');
        Route::patch('/{task}/progress', [ProductionController::class, 'recordProgress'])->name('progress');
    });

    // Fulfillment & Quality Checking
    Route::prefix('fulfillment')->name('fulfillment.')->middleware('permission:fulfillment.view')->scopeBindings()->group(function () {
        Route::get('/', [FulfillmentController::class, 'index'])->name('index');
        Route::get('/{order}', [FulfillmentController::class, 'show'])->name('show');
        Route::post('/{order}/items/{item}/checks', [FulfillmentController::class, 'storeCheck'])
            ->middleware('permission:fulfillment.verify')
            ->name('checks.store');
        Route::post('/{order}/items/{item}/exceptions', [FulfillmentController::class, 'approveException'])
            ->middleware('permission:fulfillment.approve_exception')
            ->name('exceptions.store');
    });

    // Delivery & Pickup
    Route::prefix('deliveries')->name('deliveries.')->middleware('permission:deliveries.view')->group(function () {
        Route::get('/', [DeliveryController::class, 'index'])->name('index');
        Route::get('/{delivery}', [DeliveryController::class, 'show'])->name('show');
        Route::patch('/{delivery}/assign', [DeliveryController::class, 'assign'])->name('assign');
        Route::patch('/{delivery}/status', [DeliveryController::class, 'updateStatus'])->name('status');
    });

    // Reports & Analytics (Admin only)
    Route::prefix('reports')->name('reports.')->middleware('permission:reports.view')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/print', [ReportController::class, 'print'])->name('print');
        Route::get('/export/{type}', [ReportController::class, 'export'])->name('export');
    });

    // Administrator-only Staff & Role Management
    Route::middleware('permission:staff.manage')
        ->prefix('staff')
        ->name('staff.')
        ->group(function () {
            Route::get('/', [StaffController::class, 'index'])->name('index');
            Route::get('/create', [StaffController::class, 'create'])->name('create');
            Route::post('/', [StaffController::class, 'store'])->name('store');
            Route::get('/{staff}/edit', [StaffController::class, 'edit'])->name('edit');
            Route::put('/{staff}', [StaffController::class, 'update'])->name('update');
            Route::patch('/{staff}/toggle-active', [StaffController::class, 'toggleActive'])->name('toggle-active');
        });

    // System Settings & Audit Logs (Admin only)
    Route::prefix('settings')->name('settings.')->middleware('permission:settings.manage')->group(function () {
        Route::get('/', [SettingController::class, 'edit'])->name('edit');
        Route::put('/', [SettingController::class, 'update'])->name('update');
        Route::get('/audit-logs', [SettingController::class, 'auditLogs'])->name('audit-logs');
    });
});
