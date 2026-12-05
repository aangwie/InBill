<?php

use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\RouterController;
use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/dashboard')->name('home');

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
            Route::get('customers/create', [CustomerController::class, 'create'])->name('customers.create');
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

        Route::middleware('permission:routers.manage')->group(function (): void {
            Route::get('routers/create', [RouterController::class, 'create'])->name('routers.create');
            Route::post('routers', [RouterController::class, 'store'])->name('routers.store');
            Route::get('routers/{router}/edit', [RouterController::class, 'edit'])->name('routers.edit');
            Route::put('routers/{router}', [RouterController::class, 'update'])->name('routers.update');
            Route::delete('routers/{router}', [RouterController::class, 'destroy'])->name('routers.destroy');
            Route::post('routers/{router}/test-connection', [RouterController::class, 'testConnection'])
                ->name('routers.test');
        });

        // Hanya Super Admin (pemilik platform) yang boleh melihat daftar mitra.
        Route::middleware('superadmin')->group(function (): void {
            Route::get('tenants', [TenantController::class, 'index'])->name('tenants.index');
        });
    });
