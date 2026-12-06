@extends('layouts.app')

@section('title', 'Detail Tagihan')
@section('heading', 'Detail Tagihan')
@section('subheading', $invoice->invoice_number)

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        @php
            $effective = $invoice->effectiveStatus();
            $statusClass = match ($effective) {
                'paid' => 'badge-success',
                'overdue' => 'badge-danger',
                default => 'badge-warning',
            };
        @endphp

        {{-- Kartu utama: gradasi merah→oranye bila menunggak, putih bila lunas --}}
        <div class="{{ $effective === 'paid' ? 'card border-l-4 border-l-success p-5' : 'card-overdue p-5' }}">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold tracking-widest uppercase {{ $effective === 'paid' ? 'text-ink-muted' : 'text-white/85' }}">
                        Total Tagihan
                    </p>
                    <p class="mt-1 text-3xl font-bold {{ $effective === 'paid' ? 'text-ink' : 'text-white' }}">
                        Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-sm {{ $effective === 'paid' ? 'text-ink-muted' : 'text-white/85' }}">
                        Periode {{ $invoice->periodLabel() }}
                    </p>
                </div>

                <div class="sm:text-right">
                    <span class="{{ $statusClass }}">{{ $invoice->statusLabel() }}</span>
                    <p class="mt-2 text-xs {{ $effective === 'paid' ? 'text-ink-muted' : 'text-white/85' }}">
                        Jatuh tempo {{ $invoice->due_date?->translatedFormat('d F Y') }}
                    </p>
                    @if ($effective === 'overdue' && $invoice->daysLate() > 0)
                        <p class="mt-1 text-xs font-semibold {{ $effective === 'paid' ? 'text-primary' : 'text-white' }}">
                            Terlambat {{ $invoice->daysLate() }} hari
                        </p>
                    @endif
                </div>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            {{-- Rincian nominal --}}
            <div class="card p-5">
                <h3 class="card-title">Rincian Nominal</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Tagihan bulan berjalan</dt>
                        <dd class="font-semibold text-ink">
                            Rp {{ number_format((float) $invoice->base_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Tunggakan sebelumnya</dt>
                        <dd class="font-semibold {{ (float) $invoice->arrears_amount > 0 ? 'text-primary' : 'text-ink' }}">
                            Rp {{ number_format((float) $invoice->arrears_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 border-t border-line pt-3">
                        <dt class="font-semibold text-ink">Total tagihan</dt>
                        <dd class="font-bold text-ink">
                            Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Sudah dibayar</dt>
                        <dd class="font-semibold text-success">
                            Rp {{ number_format((float) $invoice->paid_amount, 0, ',', '.') }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 border-t border-line pt-3">
                        <dt class="font-semibold text-ink">Sisa</dt>
                        <dd class="font-bold {{ $invoice->outstandingAmount() > 0 ? 'text-primary' : 'text-success' }}">
                            Rp {{ number_format($invoice->outstandingAmount(), 0, ',', '.') }}
                        </dd>
                    </div>
                </dl>

                @if ($invoice->isPaid())
                    <p class="mt-5 rounded-lg bg-success-soft px-3 py-2 text-xs text-success">
                        Lunas pada {{ $invoice->paid_at?->translatedFormat('d F Y H:i') ?? '—' }}.
                    </p>
                @elseif (! $canManage)
                    <p class="mt-5 rounded-lg bg-canvas px-3 py-2 text-xs text-ink-muted">
                        Pencatatan pembayaran hanya dapat dilakukan oleh Admin/Petugas mitra.
                    </p>
                @endif
            </div>

            {{-- Data pelanggan --}}
            <div class="card p-5">
                <h3 class="card-title">Pelanggan</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Nama</dt>
                        <dd class="text-right font-semibold text-ink">{{ $invoice->customer?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Nomor internet</dt>
                        <dd class="font-mono text-xs font-semibold text-ink">
                            {{ $invoice->customer?->internet_number ?? '—' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">WhatsApp</dt>
                        <dd class="font-semibold text-ink">{{ $invoice->customer?->whatsapp ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Router</dt>
                        <dd class="text-right text-ink">{{ $invoice->customer?->router?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Mitra</dt>
                        <dd class="text-right text-ink">{{ $invoice->tenant?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Diterbitkan</dt>
                        <dd class="text-ink">{{ $invoice->issued_at?->translatedFormat('d F Y') ?? '—' }}</dd>
                    </div>
                </dl>
            </div>
        </div>


        {{-- ============ KAS MASUK ============ --}}
        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Kas Masuk</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Terbayar Rp {{ number_format($paymentSummary['paid'], 0, ',', '.') }}
                        @if ($paymentSummary['pending'] > 0)
                            &middot; menunggu Rp {{ number_format($paymentSummary['pending'], 0, ',', '.') }}
                        @endif
                        &middot; {{ $paymentSummary['payments'] }} transaksi
                    </p>
                </div>
                <a href="{{ route('admin.payments.index') }}" class="text-xs font-semibold text-primary hover:underline">
                    Semua pembayaran
                </a>
            </div>

            @if ($canManage && ! $invoice->isPaid())
                <div class="grid gap-4 border-b border-line p-5 lg:grid-cols-2">
                    {{-- Pembayaran manual: oranye --}}
                    <form method="POST" action="{{ route('admin.invoices.payments.store', $invoice) }}"
                          enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <div>
                            <h4 class="text-sm font-semibold text-ink">Catat Pembayaran Manual</h4>
                            <p class="text-[11px] text-ink-muted">Tunai atau transfer yang diterima petugas/admin.</p>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label for="method" class="field-label">Metode</label>
                                <select id="method" name="method" class="field-input">
                                    @foreach ($methods as $value => $label)
                                        <option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="amount" class="field-label">Nominal (Rp)</label>
                                <input id="amount" name="amount" type="number" min="1" step="1000"
                                       class="field-input" value="{{ old('amount', (int) $invoice->outstandingAmount()) }}">
                            </div>
                        </div>

                        <div>
                            <label for="proof" class="field-label">Bukti Transfer</label>
                            <input id="proof" name="proof" type="file" accept="image/*,application/pdf"
                                   class="field-input">
                            <p class="mt-1 text-[11px] text-ink-muted">
                                Wajib untuk transfer manual (JPG/PNG/PDF, maks 4 MB).
                            </p>
                        </div>

                        <div>
                            <label for="notes" class="field-label">Catatan</label>
                            <input id="notes" name="notes" type="text" class="field-input"
                                   value="{{ old('notes') }}" placeholder="Opsional">
                        </div>

                        <button type="submit" class="btn-accent w-full">Simpan Pembayaran</button>
                    </form>

                    {{-- Payment gateway: merah --}}
                    <form method="POST" action="{{ route('admin.invoices.charge', $invoice) }}" class="space-y-3">
                        @csrf
                        <div>
                            <h4 class="text-sm font-semibold text-ink">Bayar via Payment Gateway</h4>
                            <p class="text-[11px] text-ink-muted">
                                Dana masuk ke rekening Super Admin, lalu diklaim lewat menu
                                <span class="font-semibold text-ink">Klaim ke Super Admin</span>.
                            </p>
                        </div>

                        @unless ($gatewayReady)
                            <div class="rounded-lg border border-accent/30 bg-accent-soft px-3 py-2 text-[11px] leading-relaxed text-ink">
                                Payment gateway belum diaktifkan Super Admin. Gunakan pencatatan
                                pembayaran manual di samping untuk sementara.
                            </div>
                        @endunless

                        <div>
                            <label for="channel" class="field-label">Kanal Pembayaran</label>
                            <select id="channel" name="channel" class="field-input" @disabled(! $gatewayReady)>
                                @foreach ($channels as $value => $label)
                                    <option value="{{ $value }}" @selected(old('channel') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="rounded-lg bg-canvas px-3 py-2 text-[11px] leading-relaxed text-ink-muted">
                            Nominal yang ditagihkan: <span class="font-semibold text-ink">
                                Rp {{ number_format($invoice->outstandingAmount(), 0, ',', '.') }}
                            </span> (sisa tagihan)
                            @if ($gatewayProvider)
                                &middot; provider: <span class="font-semibold text-ink">{{ ucfirst($gatewayProvider) }}</span>
                            @endif
                        </div>

                        <button type="submit" class="btn-primary w-full" @disabled(! $gatewayReady)>
                            Buat Permintaan Pembayaran
                        </button>
                    </form>
                </div>
            @endif

            {{-- Riwayat pembayaran tagihan ini --}}
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Metode</th>
                            <th class="text-right">Nominal</th>
                            <th>Status</th>
                            <th>Dicatat oleh</th>
                            <th>Waktu</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($payments as $payment)
                            @php
                                $rowStatus = match ($payment->status) {
                                    'paid' => 'badge-success',
                                    'pending' => 'badge-warning',
                                    'expired' => 'badge-neutral',
                                    default => 'badge-danger',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('admin.payments.show', $payment) }}"
                                       class="font-mono text-xs font-semibold text-primary hover:underline">
                                        {{ $payment->payment_number }}
                                    </a>
                                </td>
                                <td>
                                    <span class="{{ $payment->isGateway() ? 'badge-neutral' : 'badge-warning' }}">
                                        {{ $payment->channelLabel() }}
                                    </span>
                                </td>
                                <td class="text-right font-semibold">
                                    Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}
                                </td>
                                <td><span class="{{ $rowStatus }}">{{ $payment->statusLabel() }}</span></td>
                                <td class="text-xs text-ink-muted">
                                    {{ $payment->collector?->name ?? 'Sistem (webhook)' }}
                                </td>
                                <td class="text-xs text-ink-muted">
                                    {{ ($payment->paid_at ?? $payment->created_at)?->translatedFormat('d M Y H:i') }}
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('admin.payments.show', $payment) }}"
                                       class="btn-ghost !px-3 !py-1.5 text-xs">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-ink-muted">
                                    Belum ada pembayaran untuk tagihan ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>


        @if ($invoice->carriedFrom->isNotEmpty())
            <div class="card overflow-hidden">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Tunggakan yang Diserap</h3>
                        <p class="mt-1 text-xs text-ink-muted">
                            Tagihan lama berikut sudah termasuk pada total tagihan ini, sehingga
                            tidak dihitung dua kali.
                        </p>
                    </div>
                    <span class="badge-danger">{{ $invoice->carriedFrom->count() }} invoice</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Periode</th>
                                <th class="text-right">Total</th>
                                <th>Jatuh Tempo</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($invoice->carriedFrom as $old)
                                <tr>
                                    <td>
                                        <a href="{{ route('admin.invoices.show', $old) }}"
                                           class="font-mono text-xs font-semibold text-primary hover:underline">
                                            {{ $old->invoice_number }}
                                        </a>
                                    </td>
                                    <td class="text-xs text-ink-muted">{{ $old->periodLabel() }}</td>
                                    <td class="text-right font-semibold">
                                        Rp {{ number_format((float) $old->total_amount, 0, ',', '.') }}
                                    </td>
                                    <td class="text-xs text-ink-muted">
                                        {{ $old->due_date?->translatedFormat('d M Y') }}
                                    </td>
                                    <td><span class="badge-neutral">{{ $old->statusLabel() }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($invoice->carriedInto !== null)
            <div class="card border-l-4 border-l-accent p-4 text-sm">
                Tunggakan invoice ini sudah dipindahkan ke
                <a href="{{ route('admin.invoices.show', $invoice->carriedInto) }}"
                   class="font-semibold text-accent hover:underline">
                    {{ $invoice->carriedInto->invoice_number }}
                </a>
                (periode {{ $invoice->carriedInto->periodLabel() }}).
            </div>
        @endif

        {{-- Koreksi status & pengingat WhatsApp --}}
        @php($canRevert = $invoice->isPaid() && auth()->user()?->can('invoices.manage'))
        @if ($canManage && ($canRevert || ! $invoice->isPaid()))
            <div class="card p-5">
                <h3 class="card-title">Tindakan Tagihan</h3>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    @if ($canRevert)
                        <form method="POST" action="{{ route('admin.invoices.revert', $invoice) }}"
                              onsubmit="return confirm('Batalkan status lunas? Pembayaran terkait diarsipkan dan tagihan kembali belum bayar.');">
                            @csrf
                            <button type="submit" class="btn-ghost">Batalkan Status Lunas</button>
                        </form>
                        <p class="text-[11px] text-ink-muted">
                            Dipakai bila pembayaran tercatat pada tagihan yang salah.
                        </p>
                    @else
                        <form method="POST" action="{{ route('admin.invoices.reminder', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn-accent" @disabled(! $whatsappConnected)>
                                Kirim Pengingat WhatsApp
                            </button>
                        </form>
                        <p class="text-[11px] text-ink-muted">
                            @if ($whatsappConnected)
                                Pengingat dikirim dari nomor WhatsApp mitra ini ke
                                {{ $invoice->customer?->whatsapp ?? 'nomor pelanggan' }}.
                            @else
                                WhatsApp mitra belum terhubung — buka menu WhatsApp lalu scan QR terlebih dahulu.
                            @endif
                        </p>
                    @endif
                </div>
            </div>
        @endif

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.invoices.index', ['month' => $invoice->period_month, 'year' => $invoice->period_year]) }}"
               class="btn-ghost">Kembali ke Daftar</a>
            <a href="{{ route('admin.arrears.index') }}" class="btn-ghost">Laporan Tunggakan</a>
        </div>
    </div>
@endsection

