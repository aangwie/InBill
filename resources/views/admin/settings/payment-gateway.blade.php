@extends('layouts.app')

@section('title', 'Payment Gateway')
@section('heading', 'Pengaturan Payment Gateway')
@section('subheading', 'Kredensial platform — hanya Super Admin')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        @if ($errors->any())
            <div class="rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card border-l-4 border-l-primary p-5">
            <p class="text-[11px] font-semibold tracking-widest text-primary uppercase">Alur Dana</p>
            <p class="mt-2 text-sm leading-relaxed text-ink">
                Seluruh pembayaran <span class="font-semibold">QRIS / Virtual Account</span> masuk ke rekening
                <span class="font-semibold">platform (Super Admin)</span>. Tagihan pelanggan langsung lunas,
                lalu admin mitra mengajukan <span class="font-semibold">klaim</span> atas dana tersebut.
                Pembayaran tunai/transfer manual tidak melewati platform sehingga tidak perlu klaim.
            </p>

            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Dana Gateway Masuk</p>
                    <p class="mt-1 text-lg font-bold text-success">
                        Rp {{ number_format($gatewayFunds['collected'], 0, ',', '.') }}
                    </p>
                </div>
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Masih Pending</p>
                    <p class="mt-1 text-lg font-bold text-ink">
                        Rp {{ number_format($gatewayFunds['pending'], 0, ',', '.') }}
                    </p>
                </div>
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Gateway Aktif</p>
                    <p class="mt-1 text-lg font-bold {{ $gatewayReady ? 'text-success' : 'text-primary' }}">
                        {{ $activeProvider ? ucfirst($activeProvider) : 'Belum siap' }}
                    </p>
                </div>
            </div>
        </div>

        @foreach ($gateways as $gateway)
            @php($setting = $gateway['setting'])
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">{{ $gateway['label'] }}</h3>
                        <p class="mt-1 text-xs text-ink-muted">
                            Webhook:
                            <span class="font-mono text-ink">{{ $gateway['webhook_url'] }}</span>
                        </p>
                    </div>
                    <span class="{{ $gateway['is_active'] ? 'badge-success' : ($gateway['configured'] ? 'badge-warning' : 'badge-neutral') }}">
                        {{ $setting?->statusLabel() ?? 'Belum dikonfigurasi' }}
                    </span>
                </div>

                <form method="POST" action="{{ route('admin.settings.gateway.update', $gateway['provider']) }}"
                      class="space-y-4 p-5">
                    @csrf
                    @method('PUT')

                    <div class="grid gap-4 sm:grid-cols-2">
                        @if ($gateway['provider'] === 'midtrans')
                            <div>
                                <label for="server_key" class="field-label">Server Key</label>
                                <input id="server_key" name="server_key" type="password"
                                       class="field-input font-mono" autocomplete="new-password"
                                       placeholder="{{ $gateway['masked']['server_key'] ?? 'SB-Mid-server-...' }}">
                                <p class="mt-1 text-[11px] text-ink-muted">Kosongkan bila tidak diubah.</p>
                            </div>
                            <div>
                                <label for="client_key" class="field-label">Client Key</label>
                                <input id="client_key" name="client_key" type="password"
                                       class="field-input font-mono" autocomplete="new-password"
                                       placeholder="{{ $gateway['masked']['client_key'] ?? 'SB-Mid-client-...' }}">
                            </div>
                        @else
                            <div>
                                <label for="secret_key" class="field-label">Secret Key</label>
                                <input id="secret_key" name="secret_key" type="password"
                                       class="field-input font-mono" autocomplete="new-password"
                                       placeholder="{{ $gateway['masked']['secret_key'] ?? 'xnd_development_...' }}">
                                <p class="mt-1 text-[11px] text-ink-muted">Kosongkan bila tidak diubah.</p>
                            </div>
                            <div>
                                <label for="callback_token" class="field-label">Callback Token</label>
                                <input id="callback_token" name="callback_token" type="password"
                                       class="field-input font-mono" autocomplete="new-password"
                                       placeholder="{{ $gateway['masked']['callback_token'] ?? 'token verifikasi webhook' }}">
                                <p class="mt-1 text-[11px] text-ink-muted">
                                    Dipakai memverifikasi header <span class="font-mono">x-callback-token</span>.
                                </p>
                            </div>
                        @endif
                    </div>


                    <div class="space-y-3 rounded-xl bg-canvas p-4">
                        <label for="is_production" class="flex cursor-pointer items-start gap-3">
                            <input type="hidden" name="is_production" value="0">
                            <input id="is_production" name="is_production" type="checkbox" value="1"
                                   @checked(old('is_production', $setting?->is_production))
                                   class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                            <span>
                                <span class="block text-sm font-medium text-ink">Mode produksi</span>
                                <span class="block text-xs text-ink-muted">Matikan untuk sandbox / uji coba.</span>
                            </span>
                        </label>

                        <label for="is_active" class="flex cursor-pointer items-start gap-3">
                            <input type="hidden" name="is_active" value="0">
                            <input id="is_active" name="is_active" type="checkbox" value="1"
                                   @checked(old('is_active', $gateway['is_active']))
                                   class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                            <span>
                                <span class="block text-sm font-medium text-ink">Jadikan gateway aktif platform</span>
                                <span class="block text-xs text-ink-muted">Hanya satu gateway yang dapat aktif.</span>
                            </span>
                        </label>
                    </div>

                    <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                        <button type="submit" class="btn-accent">Simpan {{ $gateway['label'] }}</button>
                        @if ($setting?->updated_at)
                            <span class="text-xs text-ink-muted">
                                Diperbarui {{ $setting->updated_at->translatedFormat('d M Y H:i') }}
                            </span>
                        @endif
                    </div>
                </form>
            </div>
        @endforeach

        <p class="rounded-xl bg-canvas px-4 py-3 text-[11px] leading-relaxed text-ink-muted">
            Kredensial disimpan terenkripsi (tidak pernah ditampilkan kembali).
            Daftarkan URL webhook di atas pada dashboard masing-masing gateway, dan batasi
            akses halaman ini hanya untuk Super Admin.
        </p>
    </div>
@endsection

