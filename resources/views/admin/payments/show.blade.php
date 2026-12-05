@extends('layouts.app')

@section('title', 'Detail Pembayaran')
@section('heading', 'Detail Pembayaran')
@section('subheading', $payment->payment_number)

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        @php
            $statusClass = match ($payment->status) {
                'paid' => 'badge-success',
                'pending' => 'badge-warning',
                'expired' => 'badge-neutral',
                default => 'badge-danger',
            };
        @endphp

        <div class="{{ $payment->isPaid() ? 'card border-l-4 border-l-success p-5' : 'card border-l-4 border-l-accent p-5' }}">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Nominal</p>
                    <p class="mt-1 text-3xl font-bold text-ink">
                        Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-sm text-ink-muted">
                        {{ $payment->channelLabel() }}
                        @if ($payment->provider)
                            &middot; {{ ucfirst($payment->provider) }}
                        @endif
                    </p>
                </div>

                <div class="sm:text-right">
                    <span class="{{ $statusClass }}">{{ $payment->statusLabel() }}</span>
                    <p class="mt-2 text-xs text-ink-muted">
                        Dibuat {{ $payment->created_at?->translatedFormat('d F Y H:i') }}
                    </p>
                    @if ($payment->paid_at)
                        <p class="mt-1 text-xs font-semibold text-success">
                            Dibayar {{ $payment->paid_at->translatedFormat('d F Y H:i') }}
                        </p>
                    @elseif ($payment->expires_at)
                        <p class="mt-1 text-xs font-semibold text-primary">
                            Berlaku sampai {{ $payment->expires_at->translatedFormat('d F Y H:i') }}
                        </p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Instruksi pembayaran gateway --}}
        @if ($payment->isGateway() && ! $payment->isPaid())
            <div class="card p-5">
                <h3 class="card-title">Instruksi Pembayaran</h3>
                <p class="mt-1 text-xs text-ink-muted">{{ $payment->instruction() }}</p>

                @if ($payment->channel === 'qris' && $payment->qr_string)
                    <div class="mt-4 rounded-xl border border-line bg-canvas p-4">
                        <p class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">QRIS</p>
                        <p class="mt-2 break-all font-mono text-xs text-ink">{{ $payment->qr_string }}</p>
                        @if ($payment->payment_url)
                            <a href="{{ $payment->payment_url }}" target="_blank" rel="noopener"
                               class="btn-accent mt-3">Buka Gambar QR</a>
                        @endif
                    </div>
                @endif

                @if ($payment->va_number)
                    <div class="mt-4 rounded-xl border border-line bg-canvas p-4">
                        <p class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Nomor Virtual Account</p>
                        <p class="mt-2 font-mono text-2xl font-bold tracking-wider text-ink">{{ $payment->va_number }}</p>
                        <p class="mt-1 text-xs text-ink-muted">Atas nama {{ $payment->customer?->name ?? 'Pelanggan' }}</p>
                    </div>
                @endif

                @if ($payment->payment_url && $payment->channel !== 'qris')
                    <a href="{{ $payment->payment_url }}" target="_blank" rel="noopener"
                       class="btn-accent mt-3">Buka Halaman Pembayaran</a>
                @endif

                <p class="mt-4 rounded-lg bg-accent-soft px-3 py-2 text-[11px] leading-relaxed text-ink">
                    Status akan berubah otomatis menjadi <span class="font-semibold">Berhasil</span> setelah
                    webhook dari {{ ucfirst((string) $payment->provider) }} diterima. Tagihan ikut lunas
                    pada saat yang sama.
                </p>
            </div>
        @endif

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card p-5">
                <h3 class="card-title">Informasi Transaksi</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Nomor pembayaran</dt>
                        <dd class="font-mono text-xs font-semibold text-ink">{{ $payment->payment_number }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Metode</dt>
                        <dd class="font-semibold text-ink">{{ $payment->methodLabel() }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Kanal</dt>
                        <dd class="text-right text-ink">{{ $payment->channelLabel() }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Dicatat oleh</dt>
                        <dd class="text-right text-ink">
                            {{ $payment->collector?->name ?? 'Sistem (webhook)' }}
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Referensi gateway</dt>
                        <dd class="truncate font-mono text-xs text-ink">
                            {{ $payment->external_reference ?? $payment->external_id ?? '—' }}
                        </dd>
                    </div>
                    @if ($payment->notes)
                        <div class="border-t border-line pt-3">
                            <dt class="text-ink-muted">Catatan</dt>
                            <dd class="mt-1 text-ink">{{ $payment->notes }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($payment->proof_path)
                    <a href="{{ route('admin.payments.proof', $payment) }}" class="btn-ghost mt-4 w-full">
                        Unduh Bukti Transfer
                    </a>
                @endif
            </div>

            <div class="card p-5">
                <h3 class="card-title">Tagihan &amp; Pelanggan</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Invoice</dt>
                        <dd class="text-right">
                            @if ($payment->invoice)
                                <a href="{{ route('admin.invoices.show', $payment->invoice) }}"
                                   class="font-mono text-xs font-semibold text-primary hover:underline">
                                    {{ $payment->invoice->invoice_number }}
                                </a>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Periode</dt>
                        <dd class="text-ink">{{ $payment->invoice?->periodLabel() ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Status tagihan</dt>
                        <dd class="text-ink">{{ $payment->invoice?->statusLabel() ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Pelanggan</dt>
                        <dd class="text-right font-semibold text-ink">{{ $payment->customer?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Nomor internet</dt>
                        <dd class="font-mono text-xs text-ink">{{ $payment->customer?->internet_number ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Mitra</dt>
                        <dd class="text-right text-ink">{{ $payment->tenant?->name ?? '—' }}</dd>
                    </div>
                </dl>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.payments.index') }}" class="btn-ghost">Kembali ke Daftar</a>
            @if ($payment->invoice)
                <a href="{{ route('admin.invoices.show', $payment->invoice) }}" class="btn-ghost">Buka Tagihan</a>
            @endif
        </div>
    </div>
@endsection

