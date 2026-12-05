<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesDataTable;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserController extends Controller
{
    use HandlesDataTable;

    /**
     * Daftar pengguna. Global scope tenant otomatis membatasi hasil ke mitra
     * milik Admin/Petugas yang sedang login (Super Admin melihat semuanya).
     *
     * Catatan: menu Pengguna sengaja TIDAK memiliki aksi massal (bulk delete)
     * karena penghapusan akun harus ditangani satu per satu.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $role = (string) $request->query('role', '');
        $perPage = $this->perPage($request, 10);

        [$sort, $dir] = $this->sortParams(
            $request,
            ['name', 'email', 'role', 'is_active', 'last_login_at', 'created_at'],
            'name',
            'asc',
        );

        $users = User::query()
            ->with(['tenant', 'roles'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%');
                });
            })
            ->when(in_array($role, User::ROLES, true), fn (Builder $query) => $query->where('role', $role))
            ->orderBy($sort, $dir)
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'search' => $search,
            'role' => $role,
            'roles' => User::ROLE_LABELS,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions,
        ]);
    }
}
