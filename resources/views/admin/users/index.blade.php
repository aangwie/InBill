@extends('layouts.app')

@section('title', 'Pengguna')
@section('heading', 'Pengguna')
@section('subheading', auth()->user()->isSuperAdmin() ? 'Seluruh pengguna lintas mitra' : 'Anggota tim mitra Anda')

@section('content')
    <div class="space-y-4">
        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-4 sm:flex-row sm:items-center">
                <div>
                    <h3 class="card-title">Daftar Pengguna</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $users->total() }} pengguna ditemukan
                        @unless (auth()->user()->isSuperAdmin())
                            &middot; hanya data mitra Anda
                        @endunless
                    </p>
                </div>

                <form method="GET" action="{{ route('admin.users.index') }}" class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                    <input type="search" name="search" value="{{ $search }}"
                           class="field-input sm:w-56" placeholder="Cari nama / email / telepon">
                    <select name="role" class="field-input sm:w-40">
                        <option value="">Semua peran</option>
                        @foreach ($roles as $value => $label)
                            <option value="{{ $value }}" @selected($role === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn-accent">Terapkan</button>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <x-th-sort column="name" label="Pengguna" />
                            @if (auth()->user()->isSuperAdmin())
                                <th>Mitra</th>
                            @endif
                            <x-th-sort column="role" label="Peran" />
                            <x-th-sort column="is_active" label="Status" />
                            <x-th-sort column="last_login_at" label="Login Terakhir" />
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $user)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-bold text-primary">
                                            {{ $user->initials() }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-ink">{{ $user->name }}</p>
                                            <p class="truncate text-xs text-ink-muted">{{ $user->email }}</p>
                                        </div>
                                    </div>
                                </td>

                                @if (auth()->user()->isSuperAdmin())
                                    <td class="text-ink-muted">
                                        {{ $user->tenant?->name ?? '— Platform —' }}
                                    </td>
                                @endif

                                <td>
                                    <span class="{{ $user->isSuperAdmin() ? 'badge-danger' : ($user->isAdmin() ? 'badge-warning' : 'badge-neutral') }}">
                                        {{ $user->roleLabel() }}
                                    </span>
                                </td>
                                <td>
                                    <span class="{{ $user->isActive() ? 'badge-success' : 'badge-danger' }}">
                                        {{ $user->isActive() ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="text-xs text-ink-muted">
                                    {{ $user->last_login_at?->translatedFormat('d M Y H:i') ?? 'Belum pernah' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-ink-muted">
                                    Tidak ada pengguna yang cocok dengan filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-datatable-footer :paginator="$users" :per-page="$perPage" :per-page-options="$perPageOptions" />
        </div>
    </div>
@endsection
