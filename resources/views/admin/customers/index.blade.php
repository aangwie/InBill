@extends('layouts.app')

@section('title', 'Pelanggan')
@section('heading', 'Pelanggan')
@section('subheading', 'Master data pelanggan internet')

@section('content')
    <div class="space-y-4">
        @if (! empty($importMessages))
            <div class="card border-l-4 border-l-accent p-4">
                <p class="text-sm font-semibold text-ink">Catatan impor terakhir</p>
                <ul class="mt-2 space-y-1 text-xs text-ink-muted">
                    @foreach ($importMessages as $message)
                        <li>• {{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-3">
            <div class="card border-l-4 border-l-line p-4">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Total Pelanggan</p>
                <p class="mt-2 text-2xl font-bold text-ink">{{ number_format($summary['total'], 0, ',', '.') }}</p>
            </div>
            <div class="card border-l-4 border-l-success p-4">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Aktif</p>
                <p class="mt-2 text-2xl font-bold text-success">{{ number_format($summary['active'], 0, ',', '.') }}</p>
            </div>
            <div class="card border-l-4 border-l-primary p-4">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Terisolir</p>
                <p class="mt-2 text-2xl font-bold text-primary">{{ number_format($summary['isolated'], 0, ',', '.') }}</p>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-4 lg:flex-row lg:items-center">
                <div>
                    <h3 class="card-title">Daftar Pelanggan</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $customers->total() }} pelanggan ditemukan
                        @unless ($canManage)
                            &middot; lintas mitra (hanya baca)
                        @endunless
                    </p>
                </div>

                @if ($canManage)
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('admin.customers.import') }}" class="btn-accent">Impor dari MikroTik</a>
                        <a href="{{ route('admin.customers.create') }}" class="btn-ghost">+ Tambah Manual</a>
                    </div>
                @endif
            </div>

            <form method="GET" action="{{ route('admin.customers.index') }}"
                  class="grid gap-2 border-b border-line bg-canvas/60 px-5 py-4 sm:grid-cols-2 lg:grid-cols-5">
                <input type="search" name="search" value="{{ $search }}" class="field-input lg:col-span-2"
                       placeholder="Cari nama / nomor internet / WhatsApp / IP">

                <select name="service" class="field-input">
                    <option value="">Semua tipe</option>
                    @foreach ($serviceTypes as $value => $label)
                        <option value="{{ $value }}" @selected($service === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <select name="status" class="field-input">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <div class="flex gap-2">
                    <select name="router_id" class="field-input">
                        <option value="">Semua router</option>
                        @foreach ($routers as $router)
                            <option value="{{ $router->getKey() }}" @selected($routerId === $router->getKey())>
                                {{ $router->name }}
                            </option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn-ghost !px-3">Filter</button>
                </div>
            </form>

            <div @if ($canManage)
                     data-datatable-bulk
                     data-action="{{ route('admin.customers.bulk') }}"
                     data-confirm="Hapus permanen pelanggan yang dipilih? Seluruh tagihan, tunggakan, dan riwayat pembayarannya ikut terhapus dari database."
                 @endif>

                @if ($canManage)
                    <x-datatable-bulkbar :total="$customers->total()" label="Hapus Pelanggan" />
                @endif

                @if ($canManage && $packages->isNotEmpty())
                    {{--
                        Aksi massal kedua: terapkan paket (nama + harga) ke pelanggan
                        yang dicentang. Berguna setelah impor dari MikroTik karena
                        baris hasil impor belum memiliki harga.
                    --}}
                    <form method="POST" action="{{ route('admin.customers.apply-package') }}" data-bulk-form
                          class="flex flex-col gap-2 border-b border-line bg-accent-soft/40 px-5 py-3 sm:flex-row sm:items-center sm:justify-end">
                        @csrf
                        <label for="bulk_package_id" class="text-xs font-medium text-ink">
                            Terapkan paket ke pelanggan terpilih:
                        </label>
                        <select id="bulk_package_id" name="package_id" class="field-input sm:w-72">
                            @foreach ($packages as $package)
                                <option value="{{ $package->getKey() }}">{{ $package->label() }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn-accent !px-3 !py-1.5 text-xs">Terapkan Paket</button>
                    </form>
                @elseif ($canManage)
                    <div class="border-b border-line bg-canvas/60 px-5 py-3 text-xs text-ink-muted">
                        Belum ada paket aktif.
                        <a href="{{ route('admin.packages.create') }}" class="font-semibold text-accent hover:underline">
                            Buat paket internet
                        </a>
                        untuk dapat menerapkan harga ke pelanggan.
                    </div>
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
                                <x-th-sort column="name" label="Pelanggan" />
                                <x-th-sort column="internet_number" label="Nomor Internet" />
                                <x-th-sort column="mikrotik_service_type" label="Tipe" />
                                <x-th-sort column="monthly_fee" label="Paket" />
                                <th>Router</th>
                                <x-th-sort column="status" label="Status" />
                                @if ($canManage)
                                    <th class="text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($customers as $customer)
                                @php
                                    $statusClass = match ($customer->status) {
                                        'active' => 'badge-success',
                                        'isolated' => 'badge-danger',
                                        'inactive' => 'badge-warning',
                                        default => 'badge-neutral',
                                    };
                                    $serviceClass = match ($customer->mikrotik_service_type) {
                                        'ppp' => 'badge-warning',
                                        'hotspot' => 'badge-neutral',
                                        default => 'badge-neutral',
                                    };
                                @endphp
                                <tr>
                                    @if ($canManage)
                                        <td>
                                            <input type="checkbox" name="ids[]" value="{{ $customer->getKey() }}"
                                                   data-row-check
                                                   class="size-4 rounded border-line text-accent focus:ring-accent"
                                                   aria-label="Pilih {{ $customer->name }}">
                                        </td>
                                    @endif
                                    <td>
                                    <div class="flex items-center gap-3">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-soft text-xs font-bold text-primary">
                                            {{ $customer->initials() }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-ink">{{ $customer->name }}</p>
                                            <p class="truncate text-xs text-ink-muted">
                                                {{ $customer->whatsapp ?? 'WhatsApp belum diisi' }}
                                                @unless ($canManage)
                                                    &middot; {{ $customer->tenant?->code }}
                                                @endunless
                                            </p>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="font-mono text-xs text-ink">{{ $customer->internetNumberLabel() }}</span>
                                    @if ($customer->mikrotik_username && $customer->mikrotik_username !== $customer->internet_number)
                                        <span class="mt-0.5 block text-[11px] text-ink-muted">
                                            MikroTik: {{ $customer->mikrotik_username }}
                                        </span>
                                    @endif
                                </td>
                                <td><span class="{{ $serviceClass }}">{{ $customer->serviceTypeLabel() }}</span></td>
                                <td class="text-xs text-ink-muted">
                                    {{ $customer->package_name ?? '—' }}
                                    @if ((float) $customer->monthly_fee > 0)
                                        <span class="block font-semibold text-ink">
                                            Rp {{ number_format((float) $customer->monthly_fee, 0, ',', '.') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-xs text-ink-muted">{{ $customer->router?->name ?? '—' }}</td>
                                <td><span class="{{ $statusClass }}">{{ $customer->statusLabel() }}</span></td>
                                @if ($canManage)
                                    <td>
                                        <div class="flex items-center justify-end gap-2">
                                            <a href="{{ route('admin.customers.edit', $customer) }}"
                                               class="btn-ghost !px-3 !py-1.5 text-xs">Ubah</a>
                                            <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}"
                                                  onsubmit="return confirm('Hapus pelanggan ini dari sistem billing?');">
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
                                <td colspan="{{ $canManage ? 7 : 6 }}" class="py-10 text-center">
                                    <p class="font-semibold text-ink">Belum ada pelanggan</p>
                                    <p class="mt-1 text-xs text-ink-muted">
                                        Gunakan tombol <span class="font-semibold text-accent">Impor dari MikroTik</span>
                                        untuk mengambil data PPP, Hotspot, atau DHCP.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    </table>
                </div>
            </div>

            <x-datatable-footer :paginator="$customers" :per-page="$perPage" :per-page-options="$perPageOptions" />
        </div>
    </div>
@endsection

