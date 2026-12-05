<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menentukan tenant aktif untuk setiap request.
 *
 * - Super Admin  : tidak terikat tenant (bisa melihat seluruh data).
 * - Admin/Petugas: dikunci ke tenant_id miliknya.
 *
 * Middleware ini terdaftar pada prioritas sebelum SubstituteBindings sehingga
 * route model binding pun otomatis ter-scope ke tenant yang benar.
 */
class IdentifyTenant
{
    public function __construct(protected TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Selalu mulai dari kondisi bersih (penting untuk Octane / queue worker).
        $this->context->forget();

        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        if ($user->tenant_id === null) {
            return $this->reject($request, 'Akun Anda belum terhubung ke mitra mana pun.');
        }

        $tenant = Tenant::query()->find($user->tenant_id);

        if ($tenant === null) {
            return $this->reject($request, 'Mitra tempat akun Anda terdaftar tidak ditemukan.');
        }

        if (! $tenant->isActive()) {
            return $this->reject($request, 'Mitra "'.$tenant->name.'" sedang tidak aktif. Hubungi Super Admin.');
        }

        $this->context->set($tenant);

        return $next($request);
    }

    protected function reject(Request $request, string $message): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $message,
                'code' => 'tenant_unavailable',
            ], Response::HTTP_FORBIDDEN);
        }

        abort(Response::HTTP_FORBIDDEN, $message);
    }
}
