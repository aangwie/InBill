<?php

use App\Http\Controllers\Admin\ArrearsController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\PackageController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PaymentGatewaySettingController;
use App\Http\Controllers\Admin\PlatformMaintenanceController;
use App\Http\Controllers\Admin\RouterController;
use App\Http\Controllers\Admin\SettlementController;
use App\Http\Controllers\Admin\SettlementReviewController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\WhatsAppController;
use App\Http\Controllers\Admin\WhatsAppPlatformController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\PublicPaymentStatusController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Halaman publik: cek status pembayaran
|--------------------------------------------------------------------------
| Pengunjung (tanpa login) memasukkan nomor internet + bulan + tahun, lalu
| melihat status tagihannya. Kwitansi PDF hanya dapat diunduh melalui URL
| bertanda tangan yang dibuat setelah tagihan terbukti lunas.
*/
Route::get('/', [PublicPaymentStatusController::class, 'index'])->name('home');

Route::post('cek-pembayaran', [PublicPaymentStatusController::class, 'check'])
    ->middleware('throttle:public-lookup')
    ->name('public.check');

Route::get('kwitansi/{invoice}', [PublicPaymentStatusController::class, 'receipt'])
    ->middleware(['throttle:public-lookup', 'signed'])
    ->name('public.receipt');

/*
|--------------------------------------------------------------------------
| Token CSRF terbaru
|--------------------------------------------------------------------------
| Dipakai auto-refresh di sisi klien: saat tab kembali aktif atau ketika
| sebuah request AJAX menerima 419, frontend mengambil token baru dari sini
| lalu mengulang request tersebut tanpa perlu memuat ulang halaman.
*/
Route::get('csrf-token', fn () => response()
    ->json(['token' => csrf_token()])
    ->header('Cache-Control', 'no-store, no-cache, must-revalidate'))
    ->middleware('throttle:60,1')
    ->name('csrf.token');

Route::middleware('guest')->group(function (): void {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
});

Route::post('logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Area Web Admin
|--------------------------------------------------------------------------
| Middleware `tenant` memasang konteks mitra sehingga seluruh query model
| otomatis terisolasi (lihat App\Models\Scopes\TenantScope).
*/
Route::middleware(['auth', 'tenant'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('users', [UserController::class, 'index'])->name('users.index');

        /*
        |----------------------------------------------------------------------
        | Master data pelanggan & perangkat MikroTik
        |----------------------------------------------------------------------
        */
        Route::get('customers', [CustomerController::class, 'index'])
            ->middleware('permission:customers.view')
            ->name('customers.index');

        Route::middleware('permission:customers.manage')->group(function (): void {
            // Rute statis didahulukan agar tidak tertangkap wildcard {customer}.
            Route::delete('customers/bulk', [CustomerController::class, 'bulkDestroy'])->name('customers.bulk');
            Route::post('customers/apply-package', [CustomerController::class, 'applyPackage'])
                ->name('customers.apply-package');

            Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
            Route::get('customers/number-suggestion', [CustomerController::class, 'numberSuggestion'])
                ->name('customers.number-suggestion');
            Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
            Route::get('customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
            Route::put('customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
            Route::delete('customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        });

        // Wizard impor: form (3 checkbox) → pratinjau → konfirmasi.
        Route::middleware('permission:customers.import')->group(function (): void {
            Route::get('customers/import', [CustomerController::class, 'importForm'])->name('customers.import');
            Route::post('customers/import/preview', [CustomerController::class, 'importPreview'])
                ->name('customers.import.preview');
            Route::post('customers/import/confirm', [CustomerController::class, 'importConfirm'])
                ->name('customers.import.confirm');
        });

        Route::get('routers', [RouterController::class, 'index'])
            ->middleware('permission:routers.view')
            ->name('routers.index');

        /*
        |----------------------------------------------------------------------
        | Paket internet (daftar harga) mitra
        |----------------------------------------------------------------------
        */
        Route::get('packages', [PackageController::class, 'index'])
            ->middleware('permission:packages.view')
            ->name('packages.index');

        Route::middleware('permission:packages.manage')->group(function (): void {
            Route::delete('packages/bulk', [PackageController::class, 'bulkDestroy'])->name('packages.bulk');

            Route::get('packages/create', [PackageController::class, 'create'])->name('packages.create');
            Route::post('packages', [PackageController::class, 'store'])->name('packages.store');
            Route::get('packages/{package}/edit', [PackageController::class, 'edit'])->name('packages.edit');
            Route::put('packages/{package}', [PackageController::class, 'update'])->name('packages.update');
            Route::delete('packages/{package}', [PackageController::class, 'destroy'])->name('packages.destroy');
        });

        Route::middleware('permission:routers.manage')->group(function (): void {
            Route::delete('routers/bulk', [RouterController::class, 'bulkDestroy'])->name('routers.bulk');

            Route::get('routers/create', [RouterController::class, 'create'])->name('routers.create');
            Route::post('routers', [RouterController::class, 'store'])->name('routers.store');
            Route::get('routers/{router}/edit', [RouterController::class, 'edit'])->name('routers.edit');
            Route::put('routers/{router}', [RouterController::class, 'update'])->name('routers.update');
            Route::delete('routers/{router}', [RouterController::class, 'destroy'])->name('routers.destroy');
            Route::post('routers/{router}/test-connection', [RouterController::class, 'testConnection'])
                ->name('routers.test');
        });

        /*
        |----------------------------------------------------------------------
        | Tagihan & tunggakan
        |----------------------------------------------------------------------
        */
        Route::middleware('permission:invoices.view')->group(function (): void {
            Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            Route::get('arrears', [ArrearsController::class, 'index'])->name('arrears.index');
        });

        // Rute statis didahulukan agar tidak tertangkap wildcard {invoice}.
        Route::post('invoices/generate', [InvoiceController::class, 'generate'])
            ->middleware('permission:invoices.manage')
            ->name('invoices.generate');

        Route::delete('invoices/bulk', [InvoiceController::class, 'bulkDestroy'])
            ->middleware('permission:invoices.manage')
            ->name('invoices.bulk');

        Route::delete('arrears/bulk', [ArrearsController::class, 'bulkDestroy'])
            ->middleware('permission:invoices.manage')
            ->name('arrears.bulk');

        Route::put('billing/settings', [InvoiceController::class, 'updateSettings'])
            ->middleware('permission:invoices.manage')
            ->name('billing.settings');

        Route::post('invoices/{invoice}/pay', [InvoiceController::class, 'markPaid'])
            ->middleware('permission:payments.manage')
            ->name('invoices.pay');

        /*
        |----------------------------------------------------------------------
        | Koreksi status & pengingat tagihan
        |----------------------------------------------------------------------
        | `revert` membatalkan status lunas (salah klik) dan mengarsipkan
        | pembayaran terkait, sedangkan `reminder` mengirim pengingat WhatsApp
        | memakai sesi WhatsApp mitra pemilik tagihan.
        */
        Route::post('invoices/{invoice}/revert-paid', [InvoiceController::class, 'revertPaid'])
            ->middleware('permission:invoices.manage')
            ->name('invoices.revert');

        Route::post('invoices/{invoice}/reminder', [InvoiceController::class, 'sendReminder'])
            ->middleware('permission:invoices.view')
            ->name('invoices.reminder');

        /*
        |----------------------------------------------------------------------
        | Kas masuk: tunai, transfer manual, dan payment gateway
        |----------------------------------------------------------------------
        */
        Route::middleware('permission:payments.view')->group(function (): void {
            Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
            Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
            Route::get('payments/{payment}/proof', [PaymentController::class, 'downloadProof'])
                ->name('payments.proof');
        });

        Route::delete('payments/bulk', [PaymentController::class, 'bulkDestroy'])
            ->middleware('permission:payments.manage')
            ->name('payments.bulk');

        Route::post('invoices/{invoice}/payments', [PaymentController::class, 'store'])
            ->middleware('permission:payments.manage')
            ->name('invoices.payments.store');

        Route::post('invoices/{invoice}/charge', [PaymentController::class, 'charge'])
            ->middleware('permission:payments.gateway')
            ->name('invoices.charge');

        /*
        |----------------------------------------------------------------------
        | Klaim dana gateway ke Super Admin (khusus Admin mitra)
        |----------------------------------------------------------------------
        | Pembayaran tunai/transfer manual TIDAK perlu klaim karena uangnya
        | langsung diterima mitra.
        */
        Route::middleware('permission:settlements.view')->group(function (): void {
            Route::get('claims', [SettlementController::class, 'index'])->name('claims.index');
            Route::get('claims/{settlement}', [SettlementController::class, 'show'])->name('claims.show');
            Route::get('claims/{settlement}/proof', [SettlementController::class, 'downloadProof'])
                ->name('claims.proof');
        });

        Route::middleware('permission:settlements.request')->group(function (): void {
            Route::delete('claims/bulk', [SettlementController::class, 'bulkDestroy'])->name('claims.bulk');
            Route::post('claims/preview', [SettlementController::class, 'preview'])->name('claims.preview');
            Route::post('claims', [SettlementController::class, 'store'])->name('claims.store');
        });

        /*
        |----------------------------------------------------------------------
        | Notifikasi WhatsApp mitra
        |----------------------------------------------------------------------
        | Satu sesi per mitra: pesan pelanggan mitra A selalu dikirim dari nomor
        | WhatsApp mitra A. Base URL gateway hanya diatur Super Admin.
        */
        Route::middleware('permission:whatsapp.view')->group(function (): void {
            Route::get('whatsapp', [WhatsAppController::class, 'index'])->name('whatsapp.index');
            Route::get('whatsapp/status', [WhatsAppController::class, 'status'])->name('whatsapp.status');
        });

        Route::middleware('permission:whatsapp.manage')->group(function (): void {
            Route::post('whatsapp/connect', [WhatsAppController::class, 'connect'])->name('whatsapp.connect');
            Route::post('whatsapp/disconnect', [WhatsAppController::class, 'disconnect'])
                ->name('whatsapp.disconnect');
            Route::put('whatsapp/settings', [WhatsAppController::class, 'updateSettings'])
                ->name('whatsapp.settings');
            Route::post('whatsapp/test', [WhatsAppController::class, 'sendTest'])->name('whatsapp.test');
        });

        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])
            ->middleware('permission:invoices.view')
            ->name('invoices.show');

        // Hanya Super Admin (pemilik platform) yang boleh melihat daftar mitra.
        Route::middleware('superadmin')->group(function (): void {
            Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
            Route::delete('tenants/bulk', [TenantController::class, 'bulkDestroy'])->name('tenants.bulk');

            /*
            |------------------------------------------------------------------
            | Pengaturan payment gateway (milik platform)
            |------------------------------------------------------------------
            | Kredensial Midtrans/Xendit hanya dapat diubah Super Admin karena
            | seluruh dana gateway masuk ke rekening platform.
            */
            Route::get('settings/payment-gateway', [PaymentGatewaySettingController::class, 'index'])
                ->name('settings.gateway.index');
            Route::put('settings/payment-gateway/{provider}', [PaymentGatewaySettingController::class, 'update'])
                ->name('settings.gateway.update');

            /*
            |------------------------------------------------------------------
            | Pengaturan gateway WhatsApp (milik platform)
            |------------------------------------------------------------------
            | Satu gateway multi-sesi: base URL & API key diatur di sini, lalu
            | tiap admin mitra melakukan scan QR pada sesinya sendiri.
            */
            Route::get('settings/whatsapp', [WhatsAppPlatformController::class, 'index'])
                ->name('settings.whatsapp.index');
            Route::put('settings/whatsapp', [WhatsAppPlatformController::class, 'update'])
                ->name('settings.whatsapp.update');
            Route::post('settings/whatsapp/test', [WhatsAppPlatformController::class, 'testConnection'])
                ->name('settings.whatsapp.test');

            // Uji perangkat: minta QR, polling status, dan putuskan perangkat.
            Route::post('settings/whatsapp/test-device', [WhatsAppPlatformController::class, 'testDevice'])
                ->name('settings.whatsapp.test-device');
            Route::get('settings/whatsapp/test-device/status', [WhatsAppPlatformController::class, 'testDeviceStatus'])
                ->name('settings.whatsapp.test-device.status');
            Route::post('settings/whatsapp/test-device/disconnect', [WhatsAppPlatformController::class, 'disconnectTestDevice'])
                ->name('settings.whatsapp.test-device.disconnect');

            /*
            |------------------------------------------------------------------
            | Pemeliharaan platform (pull GitHub, migrasi, cache, symlink)
            |------------------------------------------------------------------
            | Menjalankan perintah artisan langsung dari Web Admin dan
            | menampilkan seluruh keluarannya pada panel terminal. Token
            | GitHub hanya dipakai Super Admin.
            */
            Route::middleware('throttle:maintenance')->group(function (): void {
                Route::get('settings/maintenance', [PlatformMaintenanceController::class, 'index'])
                    ->name('settings.maintenance.index');
                Route::put('settings/maintenance/github', [PlatformMaintenanceController::class, 'updateToken'])
                    ->name('settings.maintenance.github');
                Route::delete('settings/maintenance/github', [PlatformMaintenanceController::class, 'forgetToken'])
                    ->name('settings.maintenance.github.forget');
                Route::post('settings/maintenance/pull', [PlatformMaintenanceController::class, 'pull'])
                    ->name('settings.maintenance.pull');
                Route::post('settings/maintenance/migrate', [PlatformMaintenanceController::class, 'migrate'])
                    ->name('settings.maintenance.migrate');
                Route::post('settings/maintenance/cache', [PlatformMaintenanceController::class, 'cache'])
                    ->name('settings.maintenance.cache');
                Route::post('settings/maintenance/symlink', [PlatformMaintenanceController::class, 'symlink'])
                    ->name('settings.maintenance.symlink');
            });

            /*
            |------------------------------------------------------------------
            | Peninjauan klaim mitra
            |------------------------------------------------------------------
            */
            Route::get('settlements', [SettlementReviewController::class, 'index'])
                ->name('settlements.review.index');
            Route::delete('settlements/bulk', [SettlementReviewController::class, 'bulkDestroy'])
                ->name('settlements.review.bulk');
            Route::get('settlements/{settlement}', [SettlementReviewController::class, 'show'])
                ->name('settlements.review.show');
            Route::post('settlements/{settlement}/review', [SettlementReviewController::class, 'review'])
                ->name('settlements.review.handle');
            Route::get('settlements/{settlement}/proof', [SettlementReviewController::class, 'downloadProof'])
                ->name('settlements.review.proof');
        });
    });
