<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\QueueMonitorController;
use App\Http\Controllers\InventoryPageController;
use App\Http\Controllers\ProductPageController;
use App\Http\Controllers\ReportPageController;
use App\Http\Controllers\FinancialPageController;
use App\Http\Controllers\BillsPageController;
use App\Http\Controllers\OrderDetailPageController;
use App\Http\Controllers\HrisPageController;
use App\Http\Controllers\ParcelPageController;
use App\Http\Controllers\WelcomeController;

Route::get('/', [WelcomeController::class, 'index'])->name('home');

// Public, read-only training pages. Screenshots contain fictional sample data.
Route::inertia('/demo/functionality', 'DemoFunctionality')->name('demo.functionality');
Route::inertia('/demo/functionality/dashboard', 'DemoFunctionality', ['guide' => 'dashboard'])->name('demo.dashboard');
Route::inertia('/demo/functionality/orders', 'DemoFunctionality', ['guide' => 'orders'])->name('demo.orders');
Route::inertia('/demo/functionality/deposit-control', 'DemoFunctionality', ['guide' => 'deposit-control'])->name('demo.deposit');
Route::inertia('/demo/functionality/financial', 'DemoFunctionality', ['guide' => 'financial'])->name('demo.financial');
Route::inertia('/demo/functionality/reports', 'DemoFunctionality', ['guide' => 'reports'])->name('demo.reports');
Route::get('/demo/functionality/reports/{report}', function (string $report) {
    abort_unless(in_array($report, [
        'orders', 'daily', 'monthly', 'products', 'pl',
        'financial', 'bills', 'inventory', 'heatmap', 'serving',
    ], true), 404);

    return \Inertia\Inertia::render('DemoFunctionality', ['guide' => 'reports-'.$report]);
})->name('demo.reports.guide');
Route::inertia('/demo/functionality/POS', 'DemoFunctionality', ['guide' => 'POS'])->name('demo.pos');
Route::get('/demo/functionality/POS/{guide}', function (string $guide) {
    abort_unless(in_array($guide, ['cancelOrder', 'pendingPayment', 'modifyOrder', 'gcash', 'receipt'], true), 404);

    return \Inertia\Inertia::render('DemoFunctionality', ['guide' => $guide]);
})->name('demo.pos.guide');

Route::get('/public/orders/{token}', [\App\Http\Controllers\PublicOrderController::class, 'show'])
    ->where('token', '[0-9a-f]{32}')
    ->name('public.orders.show');

// Public "how to join" page for each promo (its own link + QR)
Route::get('/promo/{slug}', [\App\Http\Controllers\PublicPromoController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('promo.public');

// One login for customers and staff (homepage "Log in")
Route::get('/signin', [\App\Http\Controllers\UnifiedLoginController::class, 'show'])->name('signin');
Route::post('/signin', [\App\Http\Controllers\UnifiedLoginController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('signin.store');

// ── Promo & Events: customer (guest) accounts ────────────────────────────────
// Customers use their own `customer` guard and can only see their details and
// promo cards. Staff routes below use the default `web` guard.
Route::prefix('customer')->name('customer.')->group(function () {
    Route::middleware('guest:customer')->group(function () {
        Route::get('register', [\App\Http\Controllers\Customer\CustomerAuthController::class, 'showRegister'])->name('register');
        Route::post('register', [\App\Http\Controllers\Customer\CustomerAuthController::class, 'register'])
            ->middleware('throttle:10,1')->name('register.store');
        Route::get('login', [\App\Http\Controllers\Customer\CustomerAuthController::class, 'showLogin'])->name('login');
        Route::post('login', [\App\Http\Controllers\Customer\CustomerAuthController::class, 'login'])
            ->middleware('throttle:6,1')->name('login.store');
    });

    Route::middleware('auth:customer')->group(function () {
        Route::get('/', [\App\Http\Controllers\Customer\CustomerPortalController::class, 'dashboard'])->name('dashboard');
        Route::post('claim-code', [\App\Http\Controllers\Customer\CustomerPortalController::class, 'claimCode'])
            ->middleware('throttle:20,1')->name('claim-code');
        Route::post('logout', [\App\Http\Controllers\Customer\CustomerAuthController::class, 'logout'])->name('logout');
    });
});

// Claim stamps from a scanned receipt (sends guests to log in first)
Route::post('/public/orders/{token}/claim', [\App\Http\Controllers\Customer\CustomerPortalController::class, 'claim'])
    ->where('token', '[0-9a-f]{32}')
    ->middleware('throttle:20,1')
    ->name('public.orders.claim');

Route::inertia('/printing-architecture', 'PrintingArchitecture')
    ->name('printing.architecture');

Route::inertia('/hi-tan', 'HiTan')
    ->name('hi.tan');

Route::inertia('/gumroadDescription', 'GumroadDescription')
    ->name('gumroad.description');

Route::get('menu/{id}', [MenuController::class, 'show'])
    ->where('id', '[0-9]+')
    ->name('menu.show');

// Reward QR link opened by a phone camera. Not in the staff group below so that
// anyone who isn't a cashier/admin is sent to the homepage instead of a login/403.
Route::get('promos/redeem/{promoEvent}/{customer}', [\App\Http\Controllers\PromoRedeemController::class, 'show'])
    ->whereNumber(['promoEvent', 'customer'])
    ->middleware(\App\Http\Middleware\StaffOnlyQrLink::class)
    ->name('promos.redeem.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('deposit-control', 'DepositControlPage')
        ->name('deposit-control.index')->middleware('role:cashier|admin|auditor');
    Route::inertia('deposit-control/history', 'DepositControlPage', ['historyView' => true])
        ->name('deposit-control.history')->middleware('role:cashier|admin|auditor');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('pos', [PosController::class, 'index'])
        ->name('pos.index')
        ->middleware('can:create orders');

    Route::get('kitchen', [QueueMonitorController::class, 'index'])
        ->name('kitchen.index')
        ->middleware('can:update orders');

    Route::get('inventory', [InventoryPageController::class, 'index'])
        ->name('inventory.index')
        ->middleware('can:view inventory');

    Route::get('products', [ProductPageController::class, 'index'])
        ->name('products.index')
        ->middleware('role:admin');

    Route::get('orders/{order}', [OrderDetailPageController::class, 'show'])
        ->name('orders.detail')
        ->middleware('can:view orders');

    Route::get('financial', [FinancialPageController::class, 'index'])
        ->name('financial.index')
        ->middleware('can:view reports');

    Route::get('bills', [BillsPageController::class, 'index'])
        ->name('bills.index')
        ->middleware('can:view reports');

    Route::get('reports', [ReportPageController::class, 'index'])
        ->name('reports.index')
        ->middleware('can:view reports');

    Route::get('hris', [HrisPageController::class, 'index'])
        ->name('hris.index')
        ->middleware('role:admin');

    Route::get('distribution', [\App\Http\Controllers\DistributionPageController::class, 'index'])
        ->name('distribution.index')
        ->middleware('role:admin');

    // Tools — read-only SQL console (admin only)
    Route::get('tools/api', fn () => \Inertia\Inertia::render('Tools/ApiTester'))->name('tools.api')->middleware('role:admin');

    Route::get('tools', [\App\Http\Controllers\ToolsPageController::class, 'index'])
        ->name('tools.index')
        ->middleware('role:admin');

    // System documentation
    Route::get('documentation', fn () => \Inertia\Inertia::render('Documentation'))
        ->name('documentation.index')
        ->middleware('role:admin');
    Route::get('documentation/{module}', fn (string $module) => \Inertia\Inertia::render('Documentation/Detail', ['module' => $module]))
        ->name('documentation.detail')
        ->middleware('role:admin')
        ->where('module', '[a-z-]+');

    // Parcel Tracking
    Route::get('parcels', [ParcelPageController::class, 'index'])
        ->name('parcels.index');
    Route::get('parcels/{parcel}', [ParcelPageController::class, 'show'])
        ->name('parcels.show');

    // Stall Mapping
    // Reward QR: cashier/admin approves a completed stamp card.
    //  - /promos/scan: in-app camera scanner (+ type the code)
    //  - /promos/redeem/{event}/{customer}?code=…: link opened by a phone camera
    Route::middleware('role:cashier|admin')->group(function () {
        Route::get('promos/scan', [\App\Http\Controllers\PromoRedeemController::class, 'scanner'])->name('promos.scan');
        Route::post('promos/redeem/lookup', [\App\Http\Controllers\PromoRedeemController::class, 'lookup'])
            ->middleware('throttle:60,1')->name('promos.redeem.lookup');
        Route::post('promos/redeem/approve', [\App\Http\Controllers\PromoRedeemController::class, 'approve'])
            ->middleware('throttle:30,1')->name('promos.redeem.approve');
        Route::post('promos/redeem/{promoEvent}/{customer}', [\App\Http\Controllers\PromoRedeemController::class, 'store'])
            ->whereNumber(['promoEvent', 'customer'])->middleware('throttle:30,1')->name('promos.redeem.store');
    });

    Route::get('promos', [\App\Http\Controllers\PromoEventPageController::class, 'index'])
        ->middleware('role:admin')
        ->name('promos');

    Route::get('mapping', fn () => \Inertia\Inertia::render('Mapping'))
        ->name('mapping')
        ->middleware('role:admin');
});

require __DIR__.'/settings.php';
