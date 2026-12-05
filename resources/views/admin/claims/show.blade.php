@extends('layouts.app')

@section('title', 'Detail Klaim')
@section('heading', 'Detail Klaim')
@section('subheading', $claim->claim_number)

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        @php
            $statusClass = match ($claim->status) {
                'paid' => 'badge-success',
                'approved' => 'badge-warning',
                'rejected' => 'badge-danger',
                default => 'badge-neutral',
            };
        @endphp

        <div class="{{ $claim->isPaid() ? 'card border-l-4 border-l-success p-5' : 'card-overdue p-5' }}">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold tracking-widest uppercase {{ $claim->isPaid() ? 'text-ink-muted' : 'text-white/85' }}">
                        Nominal Klaim
                    </p>
                    <p class="mt-1 text-3xl font-bold {{ $claim->isPaid() ? 'text-ink' : 'text-white' }}">
                        Rp {{ number_format((float) $claim->claimed_amount, 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-sm {{ $claim->isPaid() ? 'text-ink-muted' : 'text-white/85' }}">
                        Periode {{ $claim->periodLabel() }} &middot; {{ $claim->payment_count }} pembayaran
                    </p>
                </div>

                <div class="sm:text-right">
                    <span class="{{ $statusClass }}">{{ $claim->statusLabel() }}</span>
                    <p class="mt-2 text-xs {{ $claim->isPaid() ? 'text-ink-muted' : 'text-white/85' }}">
                        Diajukan {{ $claim->requested_at?->translatedFormat('d F Y H:i') ?? '—' }}
                    </p>
                    @if ($claim->paid_at)
                        <p class="mt-1 text-xs font-semibold {{ $claim->isPaid() ? 'text-success' : 'text-white' }}">
                            Ditransfer {{ $claim->paid_at->translatedFormat('d F Y H:i') }}
                        </p>
                    @endif
                </div>
            </div>
        </div>

        @if ($claim->isRejected())
            <div class="card border-l-4 border-l-primary p-4 text-sm">
                <p class="font-semibold text-primary">Klaim ditolak</p>
                <p class="mt-1 text-ink">{{ $claim->rejection_reason }}</p>
                <p class="mt-2 text-xs text-ink-muted">
                    Pembayaran pada klaim ini sudah dilepas sehingga dapat diajukan ulang pada klaim baru.
                </p>
            </div>
        @endif

        @if ($claim->isPaid())
            <div class="card p-5">
                <h3 class="card-title">Bukti Transfer dari Super Admin</h3>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Referensi transfer</dt>
                        <dd class="font-mono text-xs text-ink">{{ $claim->transfer_reference ?? '—' }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-ink-muted">Ditinjau oleh</dt>
                        <dd class="text-ink">{{ $claim->reviewer?->name ?? '—' }}</dd>
                    </div>
                </dl>

                @if ($claim->proof_path)
                    <a href="{{ route('admin.claims.proof', $claim) }}" class="btn-ghost mt-4 w-full">
                        Unduh Bukti Transfer
                    </a>
                @endif
            </div>
        @endif

        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Pembayaran dalam Klaim</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Cocokkan daftar ini dengan mutasi dana gateway yang masuk ke platform.
                    </p>
                </div>
                <span class="badge-neutral">{{ $claim->payments->count() }} transaksi</span>
            </div>

            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Pelanggan</th>
                            <th>Kanal</th>
                            <th>Dibayar</th>
                            <th class="text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($claim->payments as $payment)
                            <tr>
                                <td class="font-mono text-xs font-semibold text-ink">{{ $payment->payment_number }}</td>
                                <td>
                                    <p class="truncate font-semibold text-ink">{{ $payment->customer?->name ?? '—' }}</p>
                                    <p class="font-mono text-[11px] text-ink-muted">
                                        {{ $payment->customer?->internet_number ?? '—' }}
                                    </p>
                                </td>
                                <td class="text-xs text-ink-muted">{{ $payment->channelLabel() }}</td>
                                <td class="text-xs text-ink-muted">
                                    {{ $payment->paid_at?->translatedFormat('d M Y H:i') ?? '—' }}
                                </td>
                                <td class="text-right font-semibold">
                                    Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-ink-muted">
                                    Tidak ada pembayaran pada klaim ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($claim->notes)
            <div class="card p-4 text-sm">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Catatan Anda</p>
                <p class="mt-1 text-ink">{{ $claim->notes }}</p>
            </div>
        @endif

        <a href="{{ route('admin.claims.index') }}" class="btn-ghost">Kembali ke Daftar Klaim</a>
    </div>
@endsection

