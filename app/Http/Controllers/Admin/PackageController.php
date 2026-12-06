<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Admin\Concerns\PurgesRecords;
use App\Http\Controllers\Admin\Concerns\RequiresTenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PackageRequest;
use App\Models\Package;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Manajemen Paket Internet (daftar harga) milik mitra.
 *
 * Harga paket menjadi acuan `customers.monthly_fee` saat paket diterapkan,
 * baik lewat form pelanggan, aksi massal, maupun impor dari MikroTik.
 */
class PackageController extends Controller
{
    use HandlesDataTable, PurgesRecords, RequiresTenantContext;

    public function index(Request $request): View
    {
        // Super Admin (tanpa tenant) melihat seluruh paket lintas mitra: hanya baca.
        $tenant = app(TenantContext::class)->tenant();
        $tenantId = $tenant?->getKey();

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $perPage = $this->perPage($request);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['name', 'code', 'mikrotik_profile', 'speed', 'monthly_fee', 'is_active', 'customers_count'],
            'monthly_fee',
            'asc',
        );

        $base = fn () => Package::query()
            ->with('tenant')
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId));

        $packages = $base()
            ->withCount('customers')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhere('mikrotik_profile', 'like', '%'.$search.'%')
                        ->orWhere('speed', 'like', '%'.$search.'%');
                });
            })
            ->when($status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.packages.index', [
            'packages' => $packages,
            'search' => $search,
            'status' => $status,
            'tenant' => $tenant,
            'canManage' => $tenant !== null,
            'summary' => [
                'total' => $base()->count(),
                'active' => $base()->where('is_active', true)->count(),
                'cheapest' => (float) $base()->min('monthly_fee'),
                'priciest' => (float) $base()->max('monthly_fee'),
            ],
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }

    public function create(): View
    {
        $this->requireTenantContext();

        return view('admin.packages.form', [
            'package' => new Package(['is_active' => true, 'monthly_fee' => 0]),
        ]);
    }

    public function store(PackageRequest $request): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $package = Package::query()->create([
            ...$request->validated(),
            'tenant_id' => $tenant->getKey(),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return redirect()
            ->route('admin.packages.index')
            ->with('status', 'Paket "'.$package->name.'" berhasil ditambahkan.');
    }

    public function edit(Package $package): View
    {
        $this->requireTenantContext();

        return view('admin.packages.form', [
            'package' => $package,
        ]);
    }

    public function update(PackageRequest $request, Package $package): RedirectResponse
    {
        $this->requireTenantContext();

        $package->update([
            ...$request->validated(),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.packages.index')
            ->with('status', 'Paket "'.$package->name.'" berhasil diperbarui.');
    }

    /**
     * Hapus satu paket. Pelanggan yang memakainya dilepas (package_id = null)
     * tetapi harga & nama paket yang sudah tersalin tetap tersimpan.
     */
    public function destroy(Package $package): RedirectResponse
    {
        $this->requireTenantContext();

        DB::transaction(function () use ($package): void {
            $package->customers()->update(['package_id' => null]);
            $package->delete();
        });

        return redirect()
            ->route('admin.packages.index')
            ->with('status', 'Paket "'.$package->name.'" dihapus. Pelanggan terkait tetap menyimpan harga terakhirnya.');
    }

    /**
     * Hapus massal paket (permanen).
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->requireTenantContext();

        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu paket untuk dihapus.']);
        }

        $packages = Package::query()->whereIn('id', $ids)->get();

        DB::transaction(function () use ($packages): void {
            foreach ($packages as $package) {
                $package->customers()->update(['package_id' => null]);
                $this->purge($package);
            }
        });

        return back()->with('status', $packages->count().' paket dihapus permanen. Pelanggan terkait tetap menyimpan harga terakhirnya.');
    }
}
