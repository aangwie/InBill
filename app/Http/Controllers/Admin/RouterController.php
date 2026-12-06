<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\MikroTikException;
use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Admin\Concerns\PurgesRecords;
use App\Http\Controllers\Admin\Concerns\RequiresTenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RouterRequest;
use App\Models\Router;
use App\Services\MikroTik\CustomerImportService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RouterController extends Controller
{
    use HandlesDataTable, PurgesRecords, RequiresTenantContext;

    /**
     * Super Admin melihat seluruh router lintas mitra; Admin/Petugas hanya
     * router mitranya karena global scope tenant otomatis aktif.
     */
    public function index(Request $request): View
    {
        $context = app(TenantContext::class);

        $search = trim((string) $request->query('search', ''));
        $perPage = $this->perPage($request);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['name', 'host', 'api_port', 'is_active', 'customers_count', 'last_synced_at'],
            'name',
            'asc',
        );

        $routers = Router::query()
            ->with('tenant')
            ->withCount('customers')
            ->when($context->hasTenant(), fn (Builder $query) => $query->where('tenant_id', $context->id()))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('host', 'like', '%'.$search.'%')
                        ->orWhere('username', 'like', '%'.$search.'%');
                });
            })
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.routers.index', [
            'routers' => $routers,
            'canManage' => $context->hasTenant(),
            'search' => $search,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }

    public function create(): View
    {
        $this->requireTenantContext();

        return view('admin.routers.form', [
            'router' => new Router([
                'api_port' => Router::DEFAULT_API_PORT,
                'is_active' => true,
                'use_ssl' => false,
            ]),
        ]);
    }

    public function store(RouterRequest $request): RedirectResponse
    {
        $tenant = $this->requireTenantContext();

        $router = Router::query()->create([
            ...$request->validated(),
            'tenant_id' => $tenant->getKey(),
            'use_ssl' => $request->boolean('use_ssl'),
            // Field yang tidak dikirim dianggap aktif (default aman untuk API).
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return redirect()
            ->route('admin.routers.index')
            ->with('status', 'Router "'.$router->name.'" berhasil ditambahkan.');
    }

    public function edit(Router $router): View
    {
        $this->requireTenantContext();

        return view('admin.routers.form', [
            'router' => $router,
        ]);
    }

    public function update(RouterRequest $request, Router $router): RedirectResponse
    {
        $this->requireTenantContext();

        $data = $request->validated();

        // Password kosong berarti "jangan ubah password yang tersimpan".
        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $router->update([
            ...$data,
            'use_ssl' => $request->boolean('use_ssl'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()
            ->route('admin.routers.index')
            ->with('status', 'Router "'.$router->name.'" berhasil diperbarui.');
    }

    public function destroy(Router $router): RedirectResponse
    {
        $this->requireTenantContext();

        // Pelanggan tetap tersimpan sebagai master data billing, hanya dilepas
        // dari perangkat yang dihapus agar tidak menunjuk router yang hilang.
        DB::transaction(function () use ($router): void {
            $router->customers()->update(['router_id' => null]);
            $router->delete();
        });

        return redirect()
            ->route('admin.routers.index')
            ->with('status', 'Router "'.$router->name.'" dihapus. Pelanggan yang sudah ada tetap tersimpan.');
    }

    /**
     * Hapus massal router (permanen). Pelanggan yang terkait tetap tersimpan,
     * hanya dilepas dari perangkat yang dihapus.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $this->requireTenantContext();

        $ids = $this->selectedIds($request);

        if ($ids === []) {
            return back()->withErrors(['bulk' => 'Pilih minimal satu router untuk dihapus.']);
        }

        $routers = Router::query()->whereIn('id', $ids)->get();

        DB::transaction(function () use ($routers): void {
            foreach ($routers as $router) {
                $router->customers()->update(['router_id' => null]);
                $this->purge($router);
            }
        });

        return back()->with('status', $routers->count().' router dihapus permanen. Pelanggan terkait tetap tersimpan.');
    }

    /**
     * Uji kredensial API tanpa menyimpan apa pun ke router.
     */
    public function testConnection(Router $router, CustomerImportService $importService): RedirectResponse
    {
        $this->requireTenantContext();

        try {
            $info = $importService->testConnection($router);
        } catch (MikroTikException $e) {
            return back()->withErrors(['router' => $e->userMessage()]);
        }

        return back()->with('status', sprintf(
            'Koneksi berhasil ke %s (%s, RouterOS %s).',
            $info['identity'] ?? $router->name,
            $info['board_name'] ?? 'board tidak diketahui',
            $info['version'] ?? 'versi tidak diketahui'
        ));
    }
}
