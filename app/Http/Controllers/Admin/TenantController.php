<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Admin\Concerns\PurgesRecords;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Khusus Super Admin: meninjau seluruh mitra yang terdaftar pada platform.
 */
class TenantController extends Controller
{
    use HandlesDataTable, PurgesRecords;

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $perPage = $this->perPage($request, 10);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['name', 'code', 'type', 'is_active', 'users_count', 'created_at'],
            'name',
            'asc',
        );

        $tenants = Tenant::query()
            ->withCount(['users', 'admins', 'petugas'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%')
                        ->orWhere('slug', 'like', '%'.$search.'%');
                });
            })
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.tenants.index', [
            'tenants' => $tenants,
            'search' => $search,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }

    /**
     * Hapus massal mitra (permanen) oleh Super Admin.
     *
     * Mitra yang masih memiliki pengguna aktif tidak dihapus agar akun tidak
     * kehilangan konteks; pengguna harus dipindahkan/dihapus lebih dulu.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu mitra untuk dihapus.']);
        }

        $tenants = Tenant::query()->whereIn('id', $ids)->withCount('users')->get();

        $deleted = 0;
        $blocked = [];

        DB::transaction(function () use ($tenants, &$deleted, &$blocked): void {
            foreach ($tenants as $tenant) {
                if ($tenant->users_count > 0) {
                    $blocked[] = $tenant->name;

                    continue;
                }

                $this->purge($tenant);
                $deleted++;
            }
        });

        $message = $deleted.' mitra dihapus permanen.';

        if ($blocked !== []) {
            $message .= ' '.count($blocked).' mitra dilewati karena masih memiliki pengguna ('
                .implode(', ', array_slice($blocked, 0, 3)).').';
        }

        return back()->with('status', $message);
    }
}
