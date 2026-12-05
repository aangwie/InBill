@extends('layouts.app')

@section('title', 'Pratinjau Klaim')
@section('heading', 'Pratinjau Klaim')
@section('subheading', 'Periode '.$periodLabel.' — '.$tenant->name)

@section('content')
    <div class="space-y-4">
        <div class="card p-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold tracking-widest text-accent uppercase">Akan Diklaim</p>
                    <p class="mt-1 text-2xl font-bold text-ink">
                        Rp {{ number_format($preview['amount'], 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-xs text-ink-muted">
                        {{ $preview['count'] }} pembayaran gateway pada {{ $periodLabel }}
                    </p>
                </div>

                <a href="{{ route('admin.claims.index') }}" class="btn-ghost">Batal</a>
            </div>

            <p class="mt-4 rounded-lg bg-canvas px-3 py-2 text-[11px] leading-relaxed text-ink-muted">
                Hanya pembayaran <span class="font-semibold text-ink">payment gateway</span> yang sudah lunas
                dan <span class="font-semibold text-ink">belum pernah diklaim</span> yang ditampilkan.
                Pembayaran tunai/transfer manual tidak termasuk karena uangnya sudah Anda terima langsung.
            </p>
        </div>

        @if ($preview['count'] === 0)
            <div class="card p-10 text-center">
                <p class="font-semibold text-ink">Tidak ada pembayaran yang dapat diklaim</p>
                <p class="mx-auto mt-1 max-w-md text-xs text-ink-muted">
                    Pastikan pelanggan benar-benar membayar melalui QRIS / Virtual Account pada bulan ini,
                    dan pembayarannya belum diajukan pada klaim sebelumnya.
                </p>
                <a href="{{ route('admin.claims.index') }}" class="btn-accent mt-4">Kembali</a>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="card-header">
                    <h3 class="card-title">Rincian Pembayaran</h3>
                </div>

                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>Nomor Pembayaran</th>
                                <th>Pelanggan</th>
                                <th>Invoice</th>
                                <th>Kanal</th>
                                <th>Dibayar</th>
                                <th class="text-right">Nominal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['payments'] as $payment)
                                <tr>
                                    <td class="font-mono text-xs font-semibold text-ink">
                                        {{ $payment->payment_number }}
                                    </td>
                                    <td>
                                        <p class="truncate font-semibold text-ink">{{ $payment->customer?->name ?? '—' }}</p>
                                        <p class="font-mono text-[11px] text-ink-muted">
                                            {{ $payment->customer?->internet_number ?? '—' }}
                                        </p>
                                    </td>
                                    <td class="font-mono text-xs text-ink-muted">
                                        {{ $payment->invoice?->invoice_number ?? '—' }}
                                    </td>
                                    <td class="text-xs text-ink-muted">{{ $payment->channelLabel() }}</td>
                                    <td class="text-xs text-ink-muted">
                                        {{ $payment->paid_at?->translatedFormat('d M Y H:i') ?? '—' }}
                                    </td>
                                    <td class="text-right font-semibold">
                                        Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($preview['count'] > 0)
            <form method="POST" action="{{ route('admin.claims.store') }}" class="card p-5">
                @csrf
                <input type="hidden" name="period_month" value="{{ $month }}">
                <input type="hidden" name="period_year" value="{{ $year }}">

                <label for="notes" class="field-label">Catatan untuk Super Admin (opsional)</label>
                <textarea id="notes" name="notes" rows="2" class="field-input"
                          placeholder="Contoh: mohon transfer ke BCA 1234567890 a.n. Budi">{{ old('notes') }}</textarea>

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <button type="submit" class="btn-accent">
                        Ajukan Klaim Rp {{ number_format($preview['amount'], 0, ',', '.') }}
                    </button>
                    <a href="{{ route('admin.claims.index') }}" class="btn-ghost">Batal</a>
                    <p class="ml-auto text-[11px] text-ink-muted">
                        Setelah diajukan, pembayaran ini terkunci dan tidak dapat diklaim lagi.
                    </p>
                </div>
            </form>
        @endif
    </div>
@endsection
