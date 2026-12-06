@extends('layouts.app')

@section('title', 'WhatsApp Mitra')
@section('heading', 'Notifikasi WhatsApp')
@section('subheading', 'Sesi '.$tenant->name.' — '.$session->effectiveStatusLabel())

@section('content')
    <div class="mx-auto max-w-4xl space-y-4"
         data-whatsapp-panel
         data-status-url="{{ route('admin.whatsapp.status') }}"
         data-status="{{ $session->status }}">
        @if ($errors->any())
            <div class="rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Ringkasan sesi: status, nomor, gateway --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Sesi WhatsApp {{ $tenant->name }}</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Pesan pelanggan mitra ini selalu dikirim dari nomor WhatsApp mitra ini,
                        bukan nomor mitra lain.
                    </p>
                </div>
                <span data-whatsapp-status class="{{ $session->statusClass() }}">
                    {{ $session->effectiveStatusLabel() }}
                </span>
            </div>

            <dl class="grid gap-4 p-5 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Nomor Terhubung</dt>
                    <dd class="mt-1 font-semibold text-ink" data-whatsapp-phone>
                        {{ $session->phone_number ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Terhubung Sejak</dt>
                    <dd class="mt-1 font-semibold text-ink" data-whatsapp-connected>
                        {{ $session->connected_at?->translatedFormat('d M Y H:i') ?? '—' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Device ID</dt>
                    <dd class="mt-1 truncate font-mono text-xs text-ink">{{ $session->session_key }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Gateway Platform</dt>
                    <dd class="mt-1 truncate font-mono text-xs text-ink">
                        {{ $baseUrl ?? 'Belum diatur Super Admin' }}
                    </dd>
                </div>
            </dl>


            @unless ($gatewayReady)
                <div class="mx-5 mb-5 rounded-xl border border-accent/30 bg-accent-soft px-4 py-3 text-sm text-ink">
                    <p class="font-semibold">Gateway WhatsApp belum aktif</p>
                    <p class="mt-1 text-xs leading-relaxed text-ink-muted">
                        Base URL gateway diatur oleh Super Admin pada menu
                        <span class="font-semibold">Platform &rarr; WhatsApp Gateway</span>.
                        Selama belum aktif, QR tidak dapat diminta dan notifikasi tidak terkirim.
                    </p>
                </div>
            @endunless

            <div class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-4">
                @if ($session->isConnected())
                    <form method="POST" action="{{ route('admin.whatsapp.disconnect') }}">
                        @csrf
                        <button type="submit" class="btn-ghost">Putuskan Sesi</button>
                    </form>
                    <p class="text-[11px] text-ink-muted">
                        Memutus sesi akan mengeluarkan perangkat tertaut di ponsel Anda.
                    </p>
                @else
                    <form method="POST" action="{{ route('admin.whatsapp.connect') }}">
                        @csrf
                        @if ($session->isWaitingQr())
                            <input type="hidden" name="force" value="1">
                        @endif
                        <button type="submit" class="btn-primary" @disabled(! $gatewayReady)>
                            {{ $session->isWaitingQr() ? 'Muat Ulang QR' : 'Hubungkan WhatsApp' }}
                        </button>
                    </form>
                    <p class="text-[11px] text-ink-muted">
                        Siapkan ponsel dengan WhatsApp aktif untuk memindai QR.
                    </p>
                @endif
            </div>

            {{-- Panel QR: gateway Baileys mengirim QR sebagai gambar data URL --}}
            @php($activeQr = $session->activeQr())
            <div class="border-t border-line p-5 @if ($activeQr === null && ! $session->isWaitingQr()) hidden @endif"
                 data-whatsapp-qr-wrapper>
                <div class="flex flex-col items-center gap-5 sm:flex-row sm:items-start">
                    <div class="rounded-xl border border-line bg-white p-3 @if ($activeQr === null) hidden @endif"
                         data-whatsapp-qr-box>
                        <img data-whatsapp-qr-img alt="Kode QR WhatsApp" width="224" height="224"
                             @if ($session->qrIsImage()) src="{{ $activeQr }}" @else hidden @endif>
                        <canvas data-whatsapp-qr-canvas width="224" height="224" data-qr="{{ $activeQr }}"
                                aria-label="Kode QR WhatsApp"
                                @if ($session->qrIsImage()) hidden @endif></canvas>
                    </div>
                    <div class="text-sm">
                        <h4 class="font-semibold text-ink">Scan QR berikut</h4>
                        <ol class="mt-2 list-decimal space-y-1 pl-4 text-xs leading-relaxed text-ink-muted">
                            <li>Buka WhatsApp di ponsel Anda (nomor yang dipakai mitra ini).</li>
                            <li>Masuk ke <span class="font-semibold">Perangkat Tertaut</span>.</li>
                            <li>Pilih <span class="font-semibold">Tautkan perangkat</span>, lalu arahkan kamera ke QR.</li>
                        </ol>
                        <p class="mt-3 text-[11px] text-ink-muted">
                            QR berlaku ±{{ \App\Services\WhatsApp\WhatsAppNotifier::QR_TTL }} detik dan
                            diperbarui otomatis oleh gateway. Halaman ini memeriksa status setiap 5 detik;
                            setelah QR discan, halaman berubah menjadi terhubung tanpa muat ulang manual.
                        </p>
                        <p class="mt-2 text-[11px] font-semibold text-accent @if ($activeQr !== null) hidden @endif"
                           data-whatsapp-qr-hint>
                            QR sedang dibuat gateway, tunggu beberapa detik…
                        </p>
                        <p class="mt-2 hidden text-[11px] leading-relaxed text-primary" data-whatsapp-stall>
                            QR belum muncul. Tekan <span class="font-semibold">Muat Ulang QR</span>
                            untuk meminta QR baru, atau hubungi Super Admin bila tetap gagal.
                        </p>
                    </div>
                </div>
            </div>

            {{-- Gangguan gateway: penyebab sebenarnya dari server WhatsApp --}}
            @php($blockedMessage = $session->status === $session::STATUS_ERROR ? $session->last_error : null)
            <div class="border-t border-line p-5 @if (blank($blockedMessage)) hidden @endif"
                 data-whatsapp-blocked role="alert">
                <div class="rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary">
                    <p class="font-semibold">Gateway WhatsApp sedang bermasalah</p>
                    <p class="mt-1 text-xs leading-relaxed" data-whatsapp-blocked-text>{{ $blockedMessage }}</p>
                    <p class="mt-1 text-[11px] leading-relaxed">
                        Ini masalah pada server gateway, bukan data pelanggan. Hubungi Super Admin.
                    </p>
                </div>
            </div>
        </div>

        {{-- Template & preferensi notifikasi otomatis --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Notifikasi Otomatis</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Pesan dikirim dari nomor WhatsApp mitra ini. Nomor pelanggan diambil dari
                        kolom WhatsApp pada data pelanggan.
                    </p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.whatsapp.settings') }}" class="space-y-4 p-5">
                @csrf
                @method('PUT')

                <div class="space-y-3 rounded-xl bg-canvas p-4">
                    <label for="notify_on_paid" class="flex cursor-pointer items-start gap-3">
                        <input type="hidden" name="notify_on_paid" value="0">
                        <input id="notify_on_paid" name="notify_on_paid" type="checkbox" value="1"
                               @checked(old('notify_on_paid', $session->notify_on_paid))
                               class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                        <span>
                            <span class="block text-sm font-medium text-ink">Kirim ucapan saat tagihan lunas</span>
                            <span class="block text-xs text-ink-muted">
                                Dikirim otomatis setelah pembayaran tunai, transfer, atau gateway tercatat.
                            </span>
                        </span>
                    </label>

                    <label for="notify_on_unpaid" class="flex cursor-pointer items-start gap-3">
                        <input type="hidden" name="notify_on_unpaid" value="0">
                        <input id="notify_on_unpaid" name="notify_on_unpaid" type="checkbox" value="1"
                               @checked(old('notify_on_unpaid', $session->notify_on_unpaid))
                               class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                        <span>
                            <span class="block text-sm font-medium text-ink">Kirim pengingat saat status lunas dibatalkan</span>
                            <span class="block text-xs text-ink-muted">
                                Pengingat manual dari halaman tagihan tetap dapat dikirim kapan saja.
                            </span>
                        </span>
                    </label>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <div>
                        <label for="paid_template" class="field-label">Template &ldquo;Sudah Bayar&rdquo;</label>
                        <textarea id="paid_template" name="paid_template" rows="4"
                                  class="field-input">{{ old('paid_template', $session->paidTemplate()) }}</textarea>
                    </div>
                    <div>
                        <label for="unpaid_template" class="field-label">Template &ldquo;Belum Bayar&rdquo;</label>
                        <textarea id="unpaid_template" name="unpaid_template" rows="4"
                                  class="field-input">{{ old('unpaid_template', $session->unpaidTemplate()) }}</textarea>
                    </div>
                </div>

                <div class="rounded-xl bg-canvas px-4 py-3 text-[11px] leading-relaxed text-ink-muted">
                    Placeholder tersedia:
                    @foreach ($placeholder as $token)
                        <span class="mr-1 inline-block rounded bg-surface px-1.5 py-0.5 font-mono text-ink">{{ $token }}</span>
                    @endforeach
                </div>

                <div class="flex items-center gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-accent">Simpan Pengaturan</button>
                    @if ($session->updated_at)
                        <span class="text-xs text-ink-muted">
                            Diperbarui {{ $session->updated_at->translatedFormat('d M Y H:i') }}
                        </span>
                    @endif
                </div>
            </form>
        </div>


        {{-- Pesan uji koneksi --}}
        <div class="card p-5">
            <h3 class="card-title">Kirim Pesan Uji</h3>
            <p class="mt-1 text-xs text-ink-muted">
                Pastikan sesi benar-benar dapat mengirim pesan sebelum dipakai untuk notifikasi pelanggan.
            </p>

            <form method="POST" action="{{ route('admin.whatsapp.test') }}" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf
                <div class="min-w-56 flex-1">
                    <label for="phone" class="field-label">Nomor Tujuan</label>
                    <input id="phone" name="phone" type="tel" inputmode="tel"
                           value="{{ old('phone') }}" placeholder="081234567890" class="field-input">
                </div>
                <button type="submit" class="btn-primary" @disabled(! $session->isConnected())>Kirim Uji</button>
            </form>

            <p class="mt-2 text-[11px] text-ink-muted">
                Nomor yang diawali 0 dikonversi otomatis ke format internasional sesuai kode negara platform.
            </p>
        </div>
    </div>
@endsection

