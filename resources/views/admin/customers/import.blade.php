@extends('layouts.app')

@php
    $defaultSources = $lastOptions === []
        ? ['ppp']
        : array_values(array_filter(
            ['ppp', 'hotspot', 'dhcp'],
            fn (string $source): bool => (bool) ($lastOptions[$source] ?? false)
        ));

    $selectedSources = old('sources', $defaultSources);
    $staticOnly = old('dhcp_static_only', $lastOptions['dhcp_static_only'] ?? true);
    $selectedRouter = (int) old('router_id', $lastOptions['router_id'] ?? 0);
@endphp

@section('title', 'Impor Pelanggan')
@section('heading', 'Impor Pelanggan dari MikroTik')
@section('subheading', 'Langkah 1 dari 2 — pilih sumber data')

@section('content')
    <div class="mx-auto max-w-3xl space-y-4">
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Sumber Data</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Data dibaca langsung dari perangkat; belum ada yang disimpan pada langkah ini.
                    </p>
                </div>
                <a href="{{ route('admin.customers.index') }}" class="btn-ghost !px-3 !py-1.5 text-xs">Batal</a>
            </div>

            <form method="POST" action="{{ route('admin.customers.import.preview') }}" class="space-y-5 p-5">
                @csrf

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

                <div>
                    <label for="router_id" class="field-label">Router Sumber Data</label>
                    @if ($routers->isEmpty())
                        <div class="rounded-xl border border-accent/30 bg-accent-soft px-4 py-3 text-sm text-ink">
                            Belum ada router aktif.
                            <a href="{{ route('admin.routers.create') }}" class="font-semibold text-accent underline">
                                Tambahkan router
                            </a>
                            terlebih dahulu.
                        </div>
                    @else
                        <select id="router_id" name="router_id" class="field-input" required>
                            <option value="">— Pilih router —</option>
                            @foreach ($routers as $router)
                                <option value="{{ $router->getKey() }}" @selected($selectedRouter === $router->getKey())>
                                    {{ $router->name }} · {{ $router->endpointLabel() }}
                                </option>
                            @endforeach
                        </select>
                    @endif
                </div>

                <div>
                    <p class="field-label">Sumber Data (centang minimal satu)</p>
                    <div class="space-y-3">
                        {{-- PPP (PPPoE) --}}
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-surface p-4 transition-colors hover:border-accent/60">
                            <input type="checkbox" name="sources[]" value="ppp" @checked(in_array('ppp', $selectedSources, true))
                                   class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                            <span class="min-w-0">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-ink">PPP (PPPoE)</span>
                                    <span class="badge-warning">/ppp/secret</span>
                                </span>
                                <span class="mt-1 block text-xs leading-relaxed text-ink-muted">
                                    Mengambil daftar akun dari <span class="font-mono text-ink">/ppp/secret/print</span> —
                                    username PPPoE, profile, dan alamat IP remote.
                                </span>
                            </span>
                        </label>

                        {{-- Hotspot --}}
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-surface p-4 transition-colors hover:border-accent/60">
                            <input type="checkbox" name="sources[]" value="hotspot" @checked(in_array('hotspot', $selectedSources, true))
                                   class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                            <span class="min-w-0">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-ink">Hotspot</span>
                                    <span class="badge-neutral">/ip/hotspot/user</span>
                                </span>
                                <span class="mt-1 block text-xs leading-relaxed text-ink-muted">
                                    Mengambil daftar user dari <span class="font-mono text-ink">/ip/hotspot/user/print</span> —
                                    username voucher/rumah, profile, dan alamat MAC.
                                </span>
                            </span>
                        </label>

                        {{-- DHCP --}}
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line bg-surface p-4 transition-colors hover:border-accent/60">
                            <input type="checkbox" name="sources[]" value="dhcp" @checked(in_array('dhcp', $selectedSources, true))
                                   class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                            <span class="min-w-0">
                                <span class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-ink">DHCP</span>
                                    <span class="badge-neutral">/ip/dhcp-server/lease</span>
                                </span>
                                <span class="mt-1 block text-xs leading-relaxed text-ink-muted">
                                    Mengambil daftar lease dari <span class="font-mono text-ink">/ip/dhcp-server/lease/print</span>.
                                    Nomor internet memakai <span class="font-mono text-ink">host-name</span>, atau IP bila hostname kosong.
                                </span>
                            </span>
                        </label>

                        {{--
                            Filter DHCP sengaja diletakkan di luar <label> sumber DHCP
                            agar klik pada checkbox ini tidak ikut men-toggle sumber data.
                        --}}
                        <label for="dhcp_static_only"
                               class="ml-7 flex cursor-pointer items-start gap-2 rounded-lg border border-line bg-canvas p-3">
                            <input type="hidden" name="dhcp_static_only" value="0">
                            <input id="dhcp_static_only" name="dhcp_static_only" type="checkbox" value="1"
                                   @checked((bool) $staticOnly)
                                   class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                            <span class="text-xs leading-relaxed text-ink-muted">
                                <span class="font-semibold text-ink">Hanya lease static</span> —
                                agar IP pelanggan tidak berubah. Lease dinamis dilewati.
                            </span>
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-accent" @disabled($routers->isEmpty())>
                        Lanjut ke Pratinjau
                    </button>
                    <a href="{{ route('admin.customers.index') }}" class="btn-ghost">Batal</a>
                    <p class="ml-auto text-[11px] text-ink-muted">
                        Tidak ada data yang tersimpan sebelum Anda mengonfirmasi pratinjau.
                    </p>
                </div>
            </form>
        </div>
    </div>
@endsection

