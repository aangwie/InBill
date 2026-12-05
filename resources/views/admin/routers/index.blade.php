@extends('layouts.app')

@section('title', 'Router MikroTik')
@section('heading', 'Router MikroTik')
@section('subheading', $canManage ? 'Perangkat sumber data pelanggan mitra Anda' : 'Seluruh perangkat lintas mitra')

@section('content')
    <div class="space-y-4">
        @if ($errors->any())
            <div class="flex items-start gap-3 rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary">
                <svg class="mt-0.5 size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M12 9v3.75m0 3.75h.008M10.34 3.94 2.7 17.06A1.5 1.5 0 0 0 4 19.5h16a1.5 1.5 0 0 0 1.3-2.44L13.66 3.94a1.5 1.5 0 0 0-2.6 0Z"/>
                </svg>
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card overflow-hidden">
            <div class="card-header flex-col gap-4 sm:flex-row sm:items-center">
                <div>
                    <h3 class="card-title">Daftar Router</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $routers->count() }} perangkat terdaftar &middot;
                        kredensial API tersimpan terenkripsi
                    </p>
                </div>

                @if ($canManage)
                    <a href="{{ route('admin.routers.create') }}" class="btn-accent">+ Tambah Router</a>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Router</th>
                            @unless ($canManage)
                                <th>Mitra</th>
                            @endunless
                            <th>Endpoint API</th>
                            <th class="text-right">Pelanggan</th>
                            <th>Status</th>
                            <th>Sinkron Terakhir</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($routers as $router)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary-soft text-primary">
                                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                      d="M8.25 3h7.5m-9 3.75h10.5m-12 4.5h13.5M4.5 21h15a1.5 1.5 0 0 0 1.5-1.5V9a1.5 1.5 0 0 0-1.5-1.5h-15A1.5 1.5 0 0 0 3 9v10.5A1.5 1.5 0 0 0 4.5 21Z"/>
                                            </svg>
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-ink">{{ $router->name }}</p>
                                            <p class="truncate text-xs text-ink-muted">user API: {{ $router->username }}</p>
                                        </div>
                                    </div>
                                </td>

                                @unless ($canManage)
                                    <td class="text-ink-muted">{{ $router->tenant?->name ?? '—' }}</td>
                                @endunless

                                <td><span class="font-mono text-xs text-ink">{{ $router->endpointLabel() }}</span></td>
                                <td class="text-right font-semibold">{{ $router->customers_count }}</td>
                                <td>
                                    <span class="{{ $router->is_active ? 'badge-success' : 'badge-neutral' }}">
                                        {{ $router->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="text-xs">
                                    @if ($router->last_synced_at)
                                        <p class="{{ $router->last_sync_status === 'success' ? 'text-success' : 'text-primary' }} font-medium">
                                            {{ $router->last_sync_status === 'success' ? 'Berhasil' : 'Gagal' }}
                                        </p>
                                        <p class="text-ink-muted">{{ $router->last_synced_at->diffForHumans() }}</p>
                                    @else
                                        <span class="text-ink-muted">Belum pernah</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex items-center justify-end gap-2">
                                        @if ($canManage)
                                            <form method="POST" action="{{ route('admin.routers.test', $router) }}">
                                                @csrf
                                                <button type="submit" class="btn-ghost !px-3 !py-1.5 text-xs">Tes Koneksi</button>
                                            </form>
                                            <a href="{{ route('admin.routers.edit', $router) }}"
                                               class="btn-ghost !px-3 !py-1.5 text-xs">Ubah</a>
                                            <form method="POST" action="{{ route('admin.routers.destroy', $router) }}"
                                                  onsubmit="return confirm('Hapus router ini? Data pelanggan tetap tersimpan.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-ghost !px-3 !py-1.5 text-xs !text-primary">Hapus</button>
                                            </form>
                                        @else
                                            <span class="text-xs text-ink-muted">Hanya baca</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-10 text-center">
                                    <p class="font-semibold text-ink">Belum ada router terdaftar</p>
                                    <p class="mt-1 text-xs text-ink-muted">
                                        Tambahkan perangkat MikroTik untuk mulai mengimpor pelanggan.
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card border-l-4 border-l-accent p-5">
            <h3 class="text-sm font-semibold text-ink">Persiapan di sisi RouterOS</h3>
            <ol class="mt-2 space-y-1 text-xs leading-relaxed text-ink-muted">
                <li>1. Aktifkan service API: <span class="font-mono text-ink">/ip service enable api</span> (port 8728) atau <span class="font-mono text-ink">api-ssl</span> (port 8729).</li>
                <li>2. Buat user khusus dengan hak minimal <span class="font-mono text-ink">api, read, write</span>.</li>
                <li>3. Batasi akses API hanya dari IP server InBill pada menu <span class="font-mono text-ink">/ip service</span>.</li>
            </ol>
        </div>
    </div>
@endsection

