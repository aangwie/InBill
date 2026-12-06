@extends('layouts.app')

@section('title', 'Paket Internet')
@section('heading', 'Paket Internet')
@section('subheading', $tenant?->name ?? 'Seluruh mitra')

@section('content')
    <div class="space-y-4">
        @if ($errors->any())
            <div class="rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card border-l-4 border-l-line p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Total Paket</p>
                <p class="mt-3 text-2xl font-bold text-ink">{{ $summary['total'] }}</p>
                <p class="mt-1 text-xs text-ink-muted">{{ $summary['active'] }} aktif</p>
            </div>

            <div class="card border-l-4 border-l-success p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Harga Terendah</p>
                <p class="mt-3 text-2xl font-bold text-success">
                    Rp {{ number_format($summary['cheapest'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">Per bulan</p>
            </div>

            <div class="card border-l-4 border-l-accent p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Harga Tertinggi</p>
                <p class="mt-3 text-2xl font-bold text-ink">
                    Rp {{ number_format($summary['priciest'], 0, ',', '.') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">Per bulan</p>
            </div>

            <div class="card border-l-4 border-l-primary p-5">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Pelanggan Berpaket</p>
                <p class="mt-3 text-2xl font-bold text-primary">
                    {{ $packages->sum('customers_count') }}
                </p>
                <p class="mt-1 text-xs text-ink-muted">Pada halaman ini</p>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-4 lg:flex-row lg:items-center">
                <div>
                    <h3 class="card-title">Daftar Paket</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $packages->total() }} paket &middot; harga paket menjadi acuan tagihan bulanan pelanggan
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <form method="GET" action="{{ route('admin.packages.index') }}" class="flex flex-wrap gap-2">
                        <input type="search" name="search" value="{{ $search }}" class="field-input sm:w-52"
                               placeholder="Cari nama / profil / kecepatan">
                        <select name="status" class="field-input sm:w-36">
                            <option value="">Semua status</option>
                            <option value="active" @selected($status === 'active')>Aktif</option>
                            <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
                        </select>
                        <button type="submit" class="btn-ghost !px-3">Filter</button>
                    </form>

                    @if ($canManage)
                        <a href="{{ route('admin.packages.create') }}" class="btn-accent">+ Tambah Paket</a>
                    @endif
                </div>
            </div>

            <div @if ($canManage)
                     data-datatable-bulk
                     data-action="{{ route('admin.packages.bulk') }}"
                     data-confirm="Hapus permanen paket yang dipilih? Pelanggan terkait tetap menyimpan harga terakhirnya."
                 @endif>

                @if ($canManage)
                    <x-datatable-bulkbar :total="$packages->total()" label="Hapus Paket" />
                @endif

                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                @if ($canManage)
                                    <th class="w-10">
                                        <input type="checkbox" data-check-all
                                               class="size-4 rounded border-line text-accent focus:ring-accent"
                                               aria-label="Pilih semua">
                                    </th>
                                @endif
                                <x-th-sort column="name" label="Paket" />
                                @unless ($canManage)
                                    <th>Mitra</th>
                                @endunless
                                <x-th-sort column="mikrotik_profile" label="Profil MikroTik" />
                                <x-th-sort column="speed" label="Kecepatan" />
                                <x-th-sort column="monthly_fee" label="Harga / Bulan" align="right" />
                                <x-th-sort column="customers_count" label="Pelanggan" align="right" />
                                <x-th-sort column="is_active" label="Status" />
                                @if ($canManage)
                                    <th class="text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($packages as $package)
                                <tr>
                                    @if ($canManage)
                                        <td>
                                            <input type="checkbox" name="ids[]" value="{{ $package->getKey() }}"
                                                   data-row-check
                                                   class="size-4 rounded border-line text-accent focus:ring-accent"
                                                   aria-label="Pilih {{ $package->name }}">
                                        </td>
                                    @endif
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-accent-soft text-xs font-bold text-accent">
                                                {{ $package->initials() }}
                                            </span>
                                            <div class="min-w-0">
                                                <p class="truncate font-semibold text-ink">{{ $package->name }}</p>
                                                <p class="truncate text-xs text-ink-muted">
                                                    {{ $package->code ?? 'tanpa kode' }}
                                                </p>
                                            </div>
                                        </div>
                                    </td>
                                    @unless ($canManage)
                                        <td class="text-xs text-ink-muted">{{ $package->tenant?->name ?? '—' }}</td>
                                    @endunless
                                    <td>
                                        <span class="font-mono text-xs text-ink">
                                            {{ $package->mikrotik_profile ?? '—' }}
                                        </span>
                                    </td>
                                    <td class="text-xs text-ink-muted">{{ $package->speed ?? '—' }}</td>
                                    <td class="text-right font-semibold text-ink">
                                        Rp {{ number_format((float) $package->monthly_fee, 0, ',', '.') }}
                                    </td>
                                    <td class="text-right">{{ $package->customers_count }}</td>
                                    <td>
                                        <span class="{{ $package->isActive() ? 'badge-success' : 'badge-neutral' }}">
                                            {{ $package->statusLabel() }}
                                        </span>
                                    </td>
                                    @if ($canManage)
                                        <td>
                                            <div class="flex items-center justify-end gap-2">
                                                <a href="{{ route('admin.packages.edit', $package) }}"
                                                   class="btn-ghost !px-3 !py-1.5 text-xs">Ubah</a>
                                                <form method="POST" action="{{ route('admin.packages.destroy', $package) }}"
                                                      onsubmit="return confirm('Hapus paket ini? Pelanggan terkait tetap menyimpan harga terakhirnya.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn-ghost !px-3 !py-1.5 text-xs !text-primary">Hapus</button>
                                                </form>
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canManage ? 8 : 7 }}" class="py-10 text-center">
                                        <p class="font-semibold text-ink">Belum ada paket internet</p>
                                        <p class="mt-1 text-xs text-ink-muted">
                                            Tambahkan paket beserta harganya agar dapat diterapkan ke pelanggan.
                                        </p>
                                        @if ($canManage)
                                            <a href="{{ route('admin.packages.create') }}" class="btn-accent mt-4">
                                                + Tambah Paket
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <x-datatable-footer :paginator="$packages" :per-page="$perPage" :per-page-options="$perPageOptions" />
        </div>


        <div class="card border-l-4 border-l-accent p-5">
            <h3 class="text-sm font-semibold text-ink">Cara paket dipakai</h3>
            <ol class="mt-2 space-y-1 text-xs leading-relaxed text-ink-muted">
                <li>1. Buat paket beserta <span class="font-semibold text-ink">harga per bulan</span> dan (opsional) nama profil MikroTik-nya.</li>
                <li>2. Terapkan ke pelanggan lewat form pelanggan, aksi massal <span class="font-semibold text-ink">Terapkan Paket</span>, atau otomatis saat impor dari MikroTik.</li>
                <li>3. Tagihan bulanan berikutnya otomatis memakai harga paket tersebut.</li>
            </ol>
        </div>
    </div>
@endsection

