<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\PackageController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PaymentWebhookController;
use App\Http\Controllers\Api\RouterController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Webhook Payment Gateway (publik)
|--------------------------------------------------------------------------
| Tidak memakai auth:sanctum karena dipanggil server Midtrans/Xendit.
| Keamanan: verifikasi signature (Midtrans) & x-callback-token (Xendit).
*/
Route::post('webhooks/{provider}', [PaymentWebhookController::class, 'handle'])
    ->middleware('throttle:120,1')
    ->name('api.webhooks.handle');

/*
|--------------------------------------------------------------------------
| API Mobile App (Flutter) - Laravel Sanctum
|--------------------------------------------------------------------------
| Semua request wajib mengirim header: Accept: application/json
| Endpoint terproteksi memakai: Authorization: Bearer <token>
*/
Route::prefix('auth')->name('api.auth.')->group(function (): void {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('auth/me', [AuthController::class, 'me'])->name('api.auth.me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.auth.logout');

    /*
    |----------------------------------------------------------------------
    | Dashboard mobile
    |----------------------------------------------------------------------
    */
    Route::get('dashboard', DashboardController::class)->name('api.dashboard');

    /*
    |----------------------------------------------------------------------
    | Paket internet (dipakai form pelanggan)
    |----------------------------------------------------------------------
    */
    Route::get('packages', [PackageController::class, 'index'])
        ->middleware('permission:packages.view')
        ->name('api.packages.index');

    /*
    |----------------------------------------------------------------------
    | Router MikroTik
    |----------------------------------------------------------------------
    */
    Route::get('routers', [RouterController::class, 'index'])
        ->middleware('permission:routers.view')
        ->name('api.routers.index');

    Route::middleware('permission:routers.manage')->group(function (): void {
        Route::post('routers', [RouterController::class, 'store'])->name('api.routers.store');
        Route::get('routers/{router}', [RouterController::class, 'show'])->name('api.routers.show');
        Route::put('routers/{router}', [RouterController::class, 'update'])->name('api.routers.update');
        Route::delete('routers/{router}', [RouterController::class, 'destroy'])->name('api.routers.destroy');
        Route::post('routers/{router}/test-connection', [RouterController::class, 'testConnection'])
            ->name('api.routers.test');
    });

    /*
    |----------------------------------------------------------------------
    | Pelanggan
    |----------------------------------------------------------------------
    */
    Route::get('customers', [CustomerController::class, 'index'])
        ->middleware('permission:customers.view')
        ->name('api.customers.index');

    // Rute statis didahulukan agar tidak tertangkap wildcard {customer}.
    Route::middleware('permission:customers.import')->group(function (): void {
        Route::post('customers/import/preview', [CustomerController::class, 'importPreview'])
            ->name('api.customers.import.preview');
        Route::post('customers/import', [CustomerController::class, 'import'])
            ->name('api.customers.import');
    });

    Route::middleware('permission:customers.manage')->group(function (): void {
        Route::post('customers', [CustomerController::class, 'store'])->name('api.customers.store');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])->name('api.customers.show');
        Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('api.customers.update');
        Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('api.customers.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Tagihan & tunggakan
    |----------------------------------------------------------------------
    */
    Route::middleware('permission:invoices.view')->group(function (): void {
        Route::get('invoices', [InvoiceController::class, 'index'])->name('api.invoices.index');
        Route::get('arrears', [InvoiceController::class, 'arrears'])->name('api.arrears.index');
    });

    Route::post('invoices/generate', [InvoiceController::class, 'generate'])
        ->middleware('permission:invoices.manage')
        ->name('api.invoices.generate');

    Route::post('invoices/{invoice}/pay', [InvoiceController::class, 'pay'])
        ->middleware('permission:payments.manage')
        ->name('api.invoices.pay');

    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])
        ->middleware('permission:invoices.view')
        ->name('api.invoices.show');

    /*
    |----------------------------------------------------------------------
    | Kas masuk: tunai, transfer manual, payment gateway
    |----------------------------------------------------------------------
    */
    Route::middleware('permission:payments.view')->group(function (): void {
        Route::get('payments', [PaymentController::class, 'index'])->name('api.payments.index');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('api.payments.show');
        Route::get('payment-channels', [PaymentController::class, 'channels'])->name('api.payments.channels');
    });

    Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])
        ->middleware('permission:payments.manage')
        ->name('api.payments.store');

    Route::post('invoices/{invoice}/charge', [PaymentController::class, 'charge'])
        ->middleware('permission:payments.gateway')
        ->name('api.payments.charge');
});
