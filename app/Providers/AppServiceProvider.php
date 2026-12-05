<?php

namespace App\Providers;

use App\Models\User;
use App\Services\MikroTik\MikroTikGateway;
use App\Services\MikroTik\RouterOsGateway;
use App\Services\Payments\GatewayManager;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Wajib singleton: global scope tenant harus membaca instance yang sama
        // selama satu request / queue job.
        $this->app->singleton(TenantContext::class);

        // Satu-satunya titik pembuatan client MikroTik; pada pengujian diganti
        // gateway palsu sehingga tidak ada koneksi TCP ke perangkat asli.
        $this->app->bind(MikroTikGateway::class, RouterOsGateway::class);

        // Singleton agar override gateway pada pengujian berlaku untuk seluruh
        // pemanggilan PaymentService dalam satu siklus request.
        $this->app->singleton(GatewayManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Super Admin adalah pemilik platform: lewati seluruh pemeriksaan izin.
        Gate::before(function (User $user): ?bool {
            return $user->isSuperAdmin() ? true : null;
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->getKey() ?: $request->ip());
        });

        RateLimiter::for('login', function (Request $request) {
            $key = Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());

            return Limit::perMinute(5)->by($key);
        });
    }
}
