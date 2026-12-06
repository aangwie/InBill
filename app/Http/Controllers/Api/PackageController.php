<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Daftar paket internet milik mitra untuk form pelanggan di aplikasi mobile.
 */
class PackageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $packages = Package::query()
            ->withCount('customers')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhere('mikrotik_profile', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('monthly_fee')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $packages->map(fn (Package $package): array => [
                'id' => $package->getKey(),
                'name' => $package->name,
                'code' => $package->code,
                'mikrotik_profile' => $package->mikrotik_profile,
                'speed' => $package->speed,
                'monthly_fee' => (float) $package->monthly_fee,
                'description' => $package->description,
                'is_active' => $package->isActive(),
                'status_label' => $package->statusLabel(),
                'customers_count' => (int) $package->customers_count,
            ])->values(),
            'summary' => [
                'total' => $packages->count(),
                'active' => $packages->where('is_active', true)->count(),
            ],
        ]);
    }
}
