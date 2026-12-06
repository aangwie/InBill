<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Http\Resources\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingSummaryService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ringkasan dashboard untuk aplikasi mobile.
 *
 * Admin/Petugas menerima ringkasan finansial mitranya, sedangkan Super Admin
 * menerima ringkasan platform (mitra & pengguna) karena tidak memiliki tenant.
 */
class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        TenantContext $context,
        BillingSummaryService $billing,
    ): JsonResponse {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return response()->json([
                'scope' => 'platform',
                'platform' => [
                    'tenants_total' => Tenant::query()->count(),
                    'tenants_active' => Tenant::query()->where('is_active', true)->count(),
                    'users_total' => User::query()->withoutTenantScope()->count(),
                    'users_active' => User::query()->withoutTenantScope()->active()->count(),
                    'tenants_trial' => Tenant::query()->where('status', Tenant::STATUS_TRIAL)->count(),
                ],
                'recent_tenants' => Tenant::query()
                    ->withCount('users')
                    ->orderByDesc('created_at')
                    ->take(5)
                    ->get()
                    ->map(fn (Tenant $tenant): array => [
                        'id' => $tenant->getKey(),
                        'name' => $tenant->name,
                        'code' => $tenant->numberPrefix(),
                        'type_label' => $tenant->typeLabel(),
                        'status' => $tenant->status(),
                        'is_active' => $tenant->isActive(),
                        'users_count' => (int) $tenant->users_count,
                        'created_at' => $tenant->created_at?->toIso8601String(),
                    ])
                    ->values(),
            ]);
        }

        $tenant = $context->tenant();

        if ($tenant === null) {
            return response()->json([
                'message' => 'Konteks mitra tidak ditemukan untuk akun Anda.',
                'code' => 'tenant_required',
            ], Response::HTTP_FORBIDDEN);
        }

        $payload = [
            'scope' => 'tenant',
            'tenant' => [
                'id' => $tenant->getKey(),
                'name' => $tenant->name,
                'code' => $tenant->numberPrefix(),
                'type' => $tenant->type,
                'type_label' => $tenant->typeLabel(),
                'status' => $tenant->status(),
                'is_active' => $tenant->isActive(),
            ],
            'billing' => $billing->forTenant($tenant),
            'team' => [
                'users_total' => User::query()->count(),
                'users_active' => User::query()->active()->count(),
                'admins' => User::query()->withRole(User::ROLE_ADMIN)->count(),
                'petugas' => User::query()->withRole(User::ROLE_PETUGAS)->count(),
            ],
        ];

        if ($user->can('invoices.view')) {
            $payload['recent_invoices'] = InvoiceResource::collection(
                Invoice::query()
                    ->with(['customer', 'tenant'])
                    ->orderByDesc('id')
                    ->take(5)
                    ->get()
            )->resolve($request);

            $payload['urgent_invoices'] = InvoiceResource::collection(
                Invoice::query()
                    ->with(['customer', 'tenant'])
                    ->outstanding()
                    ->orderBy('due_date')
                    ->take(5)
                    ->get()
            )->resolve($request);
        } else {
            $payload['recent_invoices'] = [];
            $payload['urgent_invoices'] = [];
        }

        if ($user->can('payments.view')) {
            $payload['recent_payments'] = PaymentResource::collection(
                Payment::query()
                    ->with(['invoice', 'customer', 'collector'])
                    ->orderByDesc('id')
                    ->take(5)
                    ->get()
            )->resolve($request);
        } else {
            $payload['recent_payments'] = [];
        }

        return response()->json($payload);
    }
}
