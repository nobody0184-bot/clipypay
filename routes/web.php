<?php

use App\Http\Controllers\AdminMerchantController;
use App\Http\Controllers\AdminSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepositMonitoringController;
use App\Http\Controllers\MerchantDashboardController;
use App\Http\Controllers\MerchantPasswordResetController;
use App\Http\Controllers\MerchantPaymentRequestController;
use App\Http\Controllers\MerchantSessionController;
use App\Http\Controllers\WalletManagementController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/dashboard')->name('home');

Route::get('/admin/login', [AdminSessionController::class, 'create'])->name('admin.login');
Route::post('/admin/login', [AdminSessionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('admin.login.store');

Route::get('/merchant/login', [MerchantSessionController::class, 'create'])->name('merchant.login');
Route::post('/merchant/login', [MerchantSessionController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('merchant.login.store');
Route::get('/merchant/forgot-password', [MerchantPasswordResetController::class, 'requestForm'])
    ->name('merchant.password.request');
Route::post('/merchant/forgot-password', [MerchantPasswordResetController::class, 'sendResetLink'])
    ->middleware('throttle:5,1')
    ->name('merchant.password.email');
Route::get('/merchant/reset-password/{token}', [MerchantPasswordResetController::class, 'resetForm'])
    ->name('merchant.password.reset');
Route::post('/merchant/reset-password', [MerchantPasswordResetController::class, 'reset'])
    ->middleware('throttle:5,1')
    ->name('merchant.password.update');

Route::prefix('admin')
    ->middleware(['auth:admin', 'admin'])
    ->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('admin.dashboard');
        Route::post('/logout', [AdminSessionController::class, 'destroy'])->name('admin.logout');

        Route::get('/deposits', [DepositMonitoringController::class, 'index'])->name('deposits.index');
        Route::get('/wallets', [WalletManagementController::class, 'index'])->name('wallets.index');
        Route::post('/wallets', [WalletManagementController::class, 'store'])->name('wallets.store');
        Route::patch('/wallets/{wallet}/status', [WalletManagementController::class, 'updateStatus'])
            ->name('wallets.status');

        Route::get('/merchants', [AdminMerchantController::class, 'index'])->name('admin.merchants.index');
        Route::get('/merchants/create', [AdminMerchantController::class, 'create'])->name('admin.merchants.create');
        Route::post('/merchants', [AdminMerchantController::class, 'store'])->name('admin.merchants.store');
        Route::get('/merchants/{merchant}', [AdminMerchantController::class, 'show'])->name('admin.merchants.show');
        Route::get('/merchants/{merchant}/edit', [AdminMerchantController::class, 'edit'])->name('admin.merchants.edit');
        Route::put('/merchants/{merchant}', [AdminMerchantController::class, 'update'])->name('admin.merchants.update');
        Route::patch('/merchants/{merchant}/status', [AdminMerchantController::class, 'updateStatus'])
            ->name('admin.merchants.status');
        Route::post('/merchants/{merchant}/password-reset', [AdminMerchantController::class, 'sendPasswordResetLink'])
            ->name('admin.merchants.password-reset');
        Route::delete('/merchants/{merchant}', [AdminMerchantController::class, 'destroy'])
            ->name('admin.merchants.destroy');
        Route::post('/merchants/{merchantId}/restore', [AdminMerchantController::class, 'restore'])
            ->whereNumber('merchantId')
            ->name('admin.merchants.restore');

        Route::get('/{section}', [DashboardController::class, 'section'])
            ->where('section', 'transactions|payouts|api-keys|webhooks|analytics|security|settings|support')
            ->name('sections.show');
    });

Route::prefix('merchant')
    ->name('merchant.')
    ->middleware(['auth:merchant', 'merchant.active'])
    ->group(function () {
        Route::post('/logout', [MerchantSessionController::class, 'destroy'])->name('logout');
        Route::get('/dashboard', [MerchantDashboardController::class, 'index'])->name('dashboard');
        Route::get('/deposits', [MerchantDashboardController::class, 'deposits'])->name('deposits');
        Route::get('/transactions', [MerchantDashboardController::class, 'transactions'])->name('transactions');
        Route::get('/wallets', [MerchantDashboardController::class, 'wallets'])->name('wallets');
        Route::get('/profile', [MerchantDashboardController::class, 'profile'])->name('profile');
        Route::put('/profile', [MerchantDashboardController::class, 'updateProfile'])->name('profile.update');
        Route::get('/security', [MerchantDashboardController::class, 'security'])->name('security');
        Route::get('/payment-requests', [MerchantPaymentRequestController::class, 'index'])
            ->name('payment-requests.index');
        Route::get('/payment-requests/create', [MerchantPaymentRequestController::class, 'create'])
            ->name('payment-requests.create');
        Route::post('/payment-requests', [MerchantPaymentRequestController::class, 'store'])
            ->name('payment-requests.store');
        Route::post('/payment-requests/{publicReference}/address', [MerchantPaymentRequestController::class, 'allocateAddress'])
            ->middleware('throttle:10,1')
            ->name('payment-requests.address');
        Route::get('/payment-requests/{publicReference}', [MerchantPaymentRequestController::class, 'show'])
            ->name('payment-requests.show');
        Route::post('/payment-requests/{publicReference}/cancel', [MerchantPaymentRequestController::class, 'cancel'])
            ->name('payment-requests.cancel');
        Route::get('/{section}', [MerchantDashboardController::class, 'section'])
            ->where('section', 'api-keys|webhooks')
            ->name('section');
    });

Route::middleware(['auth:admin', 'admin'])->group(function () {
    Route::get('/deposits', [DepositMonitoringController::class, 'index']);
    Route::get('/wallets', [WalletManagementController::class, 'index']);
    Route::post('/wallets', [WalletManagementController::class, 'store']);
    Route::patch('/wallets/{wallet}/status', [WalletManagementController::class, 'updateStatus']);
});
