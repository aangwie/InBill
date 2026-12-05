<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingSummaryService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        TenantContext $context,
        BillingSummaryService $billing,
    ): View {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return view('admin.dashboard', [
                'isSuperAdmin' => true,
                'tenant' => null,
                'billing' => null,
                'stats' => [
                    'primary' => Tenant::query()->count(),
                    'primary_label' => 'Total Mitra',
                    'active' => Tenant::query()->where('is_active', true)->count(),
                    'active_label' => 'Mitra Aktif',
                    'users' => User::query()->withoutTenantScope()->count(),
                    'users_active' => User::query()->withoutTenantScope()->active()->count(),
                ],
                'tenants' => Tenant::query()
                    ->withCount('users')
                    ->orderByDesc('created_at')
                    ->take(5)
                    ->get(),
                'team' => new Collection,
            ]);
        }

        $tenant = $context->tenant();

        if ($tenant === null) {
            abort(403, 'Konteks mitra tidak ditemukan untuk akun Anda.');
        }

        return view('admin.dashboard', [
            'isSuperAdmin' => false,
            'tenant' => $tenant,
            'billing' => $billing->forTenant($tenant),
            'stats' => [
                'primary' => User::query()->count(),
                'primary_label' => 'Total Pengguna',
                'active' => User::query()->active()->count(),
                'active_label' => 'Pengguna Aktif',
                'admins' => User::query()->withRole(User::ROLE_ADMIN)->count(),
                'petugas' => User::query()->withRole(User::ROLE_PETUGAS)->count(),
            ],
            'tenants' => new Collection,
            'team' => User::query()
                ->orderBy('name')
                ->take(5)
                ->get(),
        ]);
    }
}
