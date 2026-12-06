@extends('layouts.app')

@section('title', 'WhatsApp Gateway')
@section('heading', 'Pengaturan WhatsApp Gateway')
@section('subheading', 'Gateway platform — hanya Super Admin')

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
            <p class="text-[11px] font-semibold tracking-widest text-primary uppercase">Satu Gateway, Banyak Perangkat</p>
            <p class="mt-2 text-sm leading-relaxed text-ink">
                Seluruh mitra memakai <span class="font-semibold">gateway yang sama</span>
                (<span class="font-mono text-xs">gateway.billnesia.com</span>), tetapi setiap mitra
                terhubung sebagai <span class="font-semibold">perangkat WhatsApp sendiri</span>
                (<span class="font-mono text-xs">device_id = mitra-{id}</span>). Admin mitra cukup
                membuka menu <span class="font-semibold">WhatsApp</span> lalu memindai QR memakai
                ponselnya, sehingga pesan pelanggan mitra A terkirim dari nomor mitra A.
            </p>

            <div class="mt-4 grid gap-3 sm:grid-cols-4">
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Status Gateway</p>
                    <p class="mt-1 text-lg font-bold {{ $setting->isReady() ? 'text-success' : 'text-primary' }}">
                        {{ $setting->statusLabel() }}
                    </p>
                </div>
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Perangkat Terhubung</p>
                    <p class="mt-1 text-lg font-bold text-ink">{{ $connectedCount }} / {{ $sessions->count() }}</p>
                </div>
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Timeout</p>
                    <p class="mt-1 text-lg font-bold text-ink">{{ $setting->timeout }} detik</p>
                </div>
                <div class="rounded-xl bg-canvas px-3 py-2">
                    <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Tes Terakhir</p>
                    <p class="mt-1 text-sm font-bold {{ $setting->last_test_status === 'ok' ? 'text-success' : 'text-primary' }}">
                        {{ $setting->last_test_status === 'ok' ? 'Berhasil' : ($setting->last_test_status === 'failed' ? 'Gagal' : 'Belum diuji') }}
                    </p>
                </div>
            </div>

            @if ($setting->last_test_message)
                <p class="mt-3 rounded-xl bg-canvas px-3 py-2 text-[11px] leading-relaxed text-ink-muted">
                    <span class="font-semibold text-ink">Hasil tes terakhir:</span>
                    {{ $setting->last_test_message }}
                    @if ($setting->last_tested_at)
                        &middot; {{ $setting->last_tested_at->translatedFormat('d M Y H:i') }}
                    @endif
                </p>
            @endif
        </div>

        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Kredensial Gateway</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Base URL harus dapat diakses dari server aplikasi ini.
                    </p>
                </div>
                <span class="{{ $setting->isReady() ? 'badge-success' : ($setting->isConfigured() ? 'badge-warning' : 'badge-neutral') }}">
                    {{ $setting->statusLabel() }}
                </span>
            </div>

            <form method="POST" action="{{ route('admin.settings.whatsapp.update') }}" class="space-y-4 p-5">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="base_url" class="field-label">Base URL Gateway</label>
                        <input id="base_url" name="base_url" type="url" class="field-input font-mono"
                               value="{{ old('base_url', $setting->base_url ?: $defaultBaseUrl) }}"
                               placeholder="{{ $defaultBaseUrl ?: 'https://gateway.billnesia.com' }}">
                        <p class="mt-1 text-[11px] text-ink-muted">
                            Tanpa garis miring di akhir, tanpa <span class="font-mono">/server.js</span>.
                            Endpoint yang dipanggil: <span class="font-mono">/health</span>,
                            <span class="font-mono">/qr/{deviceId}</span>,
                            <span class="font-mono">/status/{deviceId}</span>,
                            <span class="font-mono">/send</span>,
                            <span class="font-mono">/disconnect/{deviceId}</span>.
                        </p>
                    </div>

                    <div>
                        <label for="api_key" class="field-label">API Key <span class="font-normal text-ink-muted">(opsional)</span></label>
                        <input id="api_key" name="api_key" type="password" class="field-input font-mono"
                               autocomplete="new-password"
                               placeholder="{{ $setting->maskedApiKey() ?? 'kunci akses gateway' }}">
                        <p class="mt-1 text-[11px] text-ink-muted">
                            Dikirim sebagai <span class="font-mono">api_key</span> pada body
                            <span class="font-mono">/send</span>. Kosongkan bila tidak diubah.
                        </p>
                    </div>

                    <div>
                        <label for="default_country_code" class="field-label">Kode Negara</label>
                        <input id="default_country_code" name="default_country_code" type="text" inputmode="numeric"
                               class="field-input font-mono" maxlength="8"
                               value="{{ old('default_country_code', $setting->default_country_code ?: '62') }}">
                        <p class="mt-1 text-[11px] text-ink-muted">
                            Dipakai mengubah nomor <span class="font-mono">08xx</span> menjadi format internasional.
                        </p>
                    </div>

                    <div>
                        <label for="timeout" class="field-label">Timeout (detik)</label>
                        <input id="timeout" name="timeout" type="number" min="3" max="120"
                               class="field-input" value="{{ old('timeout', $setting->timeout ?: 20) }}">
                        <p class="mt-1 text-[11px] text-ink-muted">
                            Permintaan QR bisa lambat saat perangkat baru dinyalakan.
                        </p>
                    </div>

                    <div class="flex items-end">
                        <div class="w-full rounded-xl bg-canvas px-3 py-2 text-[11px] leading-relaxed text-ink-muted">
                            Gateway ini berbasis <span class="font-semibold text-ink">Baileys</span> dan tidak
                            memakai header Authorization — kunci (bila ada) dikirim di body.
                        </div>
                    </div>
                </div>

                <div class="space-y-3 rounded-xl bg-canvas p-4">
                    <label for="is_active" class="flex cursor-pointer items-start gap-3">
                        <input type="hidden" name="is_active" value="0">
                        <input id="is_active" name="is_active" type="checkbox" value="1"
                               @checked(old('is_active', $setting->is_active))
                               class="mt-0.5 size-4 rounded border-line text-accent focus:ring-accent">
                        <span>
                            <span class="block text-sm font-medium text-ink">Aktifkan gateway WhatsApp</span>
                            <span class="block text-xs text-ink-muted">
                                Saat nonaktif, admin mitra tidak dapat meminta QR maupun mengirim notifikasi.
                            </span>
                        </span>
                    </label>
                </div>

                <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-accent">Simpan Pengaturan</button>
                    @if ($setting->updated_at)
                        <span class="text-xs text-ink-muted">
                            Diperbarui {{ $setting->updated_at->translatedFormat('d M Y H:i') }}
                            @if ($setting->updater)
                                oleh {{ $setting->updater->name }}
                            @endif
                        </span>
                    @endif
                </div>
            </form>

            {{-- Tes koneksi: form terpisah agar tidak menumpuk di dalam form simpan --}}
            <form method="POST" action="{{ route('admin.settings.whatsapp.test') }}"
                  class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-4">
                @csrf
                <button type="submit" class="btn-ghost" @disabled(! $setting->isConfigured())>Tes Koneksi</button>
                <p class="text-[11px] text-ink-muted">
                    Memanggil <span class="font-mono">GET /health</span> pada gateway
                    ({{ $setting->normalizedBaseUrl() ?? 'base URL belum diisi' }}).
                </p>
            </form>
        </div>

        {{-- ================= UJI QR PERANGKAT (SUPER ADMIN) ================= --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Tes Scan QR</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Uji gateway end-to-end tanpa mengganggu perangkat mitra. Pindai QR di bawah
                        dengan WhatsApp Anda; bila berhasil, gateway siap dipakai semua mitra.
                    </p>
                </div>
                <span class="{{ $testDevice !== '' ? 'badge-warning' : 'badge-neutral' }}">
                    {{ $testDevice !== '' ? 'Perangkat uji aktif' : 'Belum ada perangkat uji' }}
                </span>
            </div>

            <form method="POST" action="{{ route('admin.settings.whatsapp.test-device') }}"
                  class="flex flex-wrap items-end gap-3 border-b border-line p-5">
                @csrf
                @if ($testDevice !== '')
                    {{-- Tombol "Minta QR Baru" = mode paksa: sesi di gateway dihapus dulu. --}}
                    <input type="hidden" name="force" value="1">
                @endif
                <div class="min-w-56 flex-1">
                    <label for="device_id" class="field-label">Device ID Uji</label>
                    <input id="device_id" name="device_id" type="text" class="field-input font-mono"
                           maxlength="40" value="{{ old('device_id', $testDevice ?: $testDeviceDefault) }}"
                           placeholder="{{ $testDeviceDefault }}">
                    <p class="mt-1 text-[11px] text-ink-muted">
                        Hanya huruf, angka, <span class="font-mono">-</span> dan
                        <span class="font-mono">_</span>. Jangan memakai
                        <span class="font-mono">mitra-*</span> agar tidak menimpa perangkat mitra.
                    </p>
                </div>

                <button type="submit" class="btn-primary" @disabled(! $setting->isReady())>
                    {{ $testDevice !== '' ? 'Minta QR Baru' : 'Minta QR' }}
                </button>

                @if ($testDevice !== '')
                    <button type="submit" class="btn-ghost" form="whatsapp-test-disconnect">Putuskan</button>
                @endif
            </form>

            @if ($testDevice !== '')
                {{-- Panel QR: polling selalu aktif agar gambar QR muncul tanpa reload --}}
                <div class="p-5"
                     data-whatsapp-panel
                     data-whatsapp-always-poll
                     data-status-url="{{ route('admin.settings.whatsapp.test-device.status') }}"
                     data-status="waiting_qr">
                    <div class="flex flex-wrap items-center gap-3">
                        <span data-whatsapp-status class="badge-warning">Memuat status…</span>
                        <span class="text-xs text-ink-muted">
                            Device <span class="font-mono text-ink">{{ $testDevice }}</span>
                        </span>
                        <span class="text-xs text-ink-muted">
                            Nomor: <span class="font-mono text-ink" data-whatsapp-phone>—</span>
                        </span>
                        <span class="text-xs text-ink-muted">
                            Terhubung: <span class="text-ink" data-whatsapp-connected>—</span>
                        </span>
                    </div>

                    <div class="mt-4 flex flex-col items-center gap-5 sm:flex-row sm:items-start"
                         data-whatsapp-qr-wrapper>
                        <div class="hidden rounded-xl border border-line bg-white p-3" data-whatsapp-qr-box>
                            <img data-whatsapp-qr-img alt="Kode QR uji gateway" width="224" height="224" hidden>
                            <canvas data-whatsapp-qr-canvas width="224" height="224"
                                    aria-label="Kode QR uji gateway" data-qr="" hidden></canvas>
                        </div>

                        <div class="text-sm">
                            <p class="font-semibold text-ink">Pindai QR ini dengan WhatsApp Anda</p>
                            <ol class="mt-2 list-decimal space-y-1 pl-4 text-xs leading-relaxed text-ink-muted">
                                <li>Buka WhatsApp → <span class="font-semibold">Perangkat Tertaut</span>.</li>
                                <li>Pilih <span class="font-semibold">Tautkan perangkat</span>.</li>
                                <li>Arahkan kamera ke QR di samping.</li>
                            </ol>
                            <p class="mt-3 text-[11px] font-semibold text-accent" data-whatsapp-qr-hint>
                                Gateway sedang menyiapkan QR, tunggu beberapa detik…
                            </p>
                            <p class="mt-2 hidden text-[11px] leading-relaxed text-primary" data-whatsapp-stall>
                                QR belum juga muncul. Coba tekan
                                <span class="font-semibold">Minta QR Baru</span> (mode paksa: sesi di
                                gateway dihapus lebih dulu), lalu periksa log gateway di bawah.
                            </p>
                            <p class="mt-2 text-[11px] text-ink-muted">
                                Halaman ini memeriksa status tiap 5 detik dan mengganti QR otomatis
                                bila sudah kedaluwarsa.
                            </p>
                        </div>
                    </div>

                    {{-- Gangguan gateway: ditampilkan otomatis dari diagnosis --}}
                    <div class="mt-4 hidden rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary"
                         role="alert" data-whatsapp-blocked>
                        <p class="font-semibold">Gateway tidak dapat menghasilkan QR</p>
                        <p class="mt-1 text-xs leading-relaxed" data-whatsapp-blocked-text></p>
                        <p class="mt-1 text-[11px] leading-relaxed">
                            Perbaikan ada di sisi gateway (lihat panduan
                            <span class="font-mono text-ink">docs/whatsapp-gateway-troubleshooting.md</span>).
                        </p>
                    </div>

                    {{-- Diagnostik: status mentah + log inisialisasi gateway --}}
                    <div class="mt-4 hidden rounded-xl bg-canvas p-3" data-whatsapp-logs-wrapper>
                        <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">
                            Diagnostik gateway
                        </p>
                        <p class="mt-1 text-[11px] text-ink-muted">
                            Status mentah: <span class="font-mono text-ink" data-whatsapp-raw>—</span>
                        </p>
                        <pre class="mt-2 max-h-40 overflow-auto whitespace-pre-wrap font-mono text-[11px] leading-relaxed text-ink-muted" data-whatsapp-logs></pre>
                        <p class="mt-2 text-[11px] leading-relaxed text-ink-muted">
                            Bila log berulang menampilkan
                            <span class="font-mono text-ink">Connection closed. Status: 405</span>,
                            koneksi ke WhatsApp ditolak dari server gateway (IP hosting diblokir /
                            kena rate-limit), bukan dari aplikasi ini. Coba jalankan gateway di
                            jaringan/IP lain atau tunggu beberapa saat.
                        </p>
                    </div>
                </div>

                <form id="whatsapp-test-disconnect" method="POST"
                      action="{{ route('admin.settings.whatsapp.test-device.disconnect') }}">
                    @csrf
                </form>
            @else
                <p class="p-5 text-[11px] leading-relaxed text-ink-muted">
                    Tekan <span class="font-semibold text-ink">Minta QR</span> untuk menampilkan kode QR
                    dari gateway. Perangkat uji ini hanya dipakai untuk verifikasi dan tidak terhubung
                    ke mitra mana pun.
                </p>
            @endif
        </div>


        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Perangkat WhatsApp Mitra</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Satu perangkat (<span class="font-mono">device_id</span>) per mitra. Status
                        diperbarui saat admin mitra membuka menu WhatsApp atau saat notifikasi dikirim.
                    </p>
                </div>
                <span class="badge-neutral">{{ $sessions->count() }} perangkat</span>
            </div>

            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Mitra</th>
                            <th>Device ID</th>
                            <th>Status</th>
                            <th>Nomor</th>
                            <th>Terhubung</th>
                            <th>Terakhir Dicek</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sessions as $session)
                            <tr>
                                <td class="font-semibold text-ink">{{ $session->tenant?->name ?? '—' }}</td>
                                <td class="font-mono text-xs text-ink-muted">{{ $session->session_key }}</td>
                                <td>
                                    <span class="{{ $session->statusClass() }}">{{ $session->statusLabel() }}</span>
                                    @if ($session->last_error)
                                        <p class="mt-1 text-[11px] leading-snug text-primary">{{ $session->last_error }}</p>
                                    @endif
                                </td>
                                <td class="font-mono text-xs">{{ $session->phone_number ?? '—' }}</td>
                                <td class="text-xs text-ink-muted">
                                    {{ $session->connected_at?->translatedFormat('d M Y H:i') ?? '—' }}
                                </td>
                                <td class="text-xs text-ink-muted">
                                    {{ $session->last_checked_at?->translatedFormat('d M Y H:i') ?? '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-8 text-center text-ink-muted">
                                    Belum ada mitra yang membuka menu WhatsApp.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <p class="rounded-xl bg-canvas px-4 py-3 text-[11px] leading-relaxed text-ink-muted">
            API key dan webhook token disimpan terenkripsi (tidak pernah ditampilkan kembali).
            QR hanya dapat diminta oleh admin mitra pemilik sesi; Super Admin tidak terikat pada satu mitra.
        </p>
    </div>
@endsection

