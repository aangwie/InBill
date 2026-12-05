@extends('layouts.app')

@section('title', 'Tinjau Klaim')
@section('heading', 'Tinjau Klaim Mitra')
@section('subheading', $claim->claim_number.' · '.($claim->tenant?->name ?? '—'))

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

        <div class="card border-l-4 border-l-primary p-5">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Klaim Mitra</p>
                    <p class="mt-1 text-3xl font-bold text-ink">
                        Rp {{ number_format((float) $claim->claimed_amount, 0, ',', '.') }}
                    </p>
                    <p class="mt-1 text-sm text-ink-muted">
                        {{ $claim->periodLabel() }} &middot; {{ $claim->payment_count }} pembayaran gateway
                    </p>
                </div>
                <div class="sm:text-right">
                    <span class="{{ $statusClass }}">{{ $claim->statusLabel() }}</span>
                    <p class="mt-2 text-xs text-ink-muted">
                        Diajukan oleh {{ $claim->requester?->name ?? '—' }}
                        ({{ $claim->requested_at?->translatedFormat('d M Y H:i') ?? '—' }})
                    </p>
                </div>
            </div>
        </div>

        @if ($claim->status === 'submitted')
            <div class="grid gap-4 lg:grid-cols-2">
                <form method="POST" action="{{ route('admin.settlements.review.handle', $claim) }}" class="card p-5">
                    @csrf
                    <input type="hidden" name="action" value="approve">
                    <h3 class="card-title">Setujui Klaim</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Setujui setelah nominal cocok dengan mutasi dana gateway di rekening platform.
                    </p>
                    <button type="submit" class="btn-accent mt-4 w-full">Setujui</button>
                </form>

                <form method="POST" action="{{ route('admin.settlements.review.handle', $claim) }}" class="card p-5">
                    @csrf
                    <input type="hidden" name="action" value="reject">
                    <h3 class="card-title">Tolak Klaim</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Pembayaran akan dilepas sehingga mitra dapat mengajukan klaim ulang.
                    </p>
                    <label for="rejection_reason" class="field-label mt-3">Alasan penolakan</label>
                    <textarea id="rejection_reason" name="rejection_reason" rows="2" class="field-input"
                              placeholder="Contoh: nominal tidak sesuai mutasi">{{ old('rejection_reason') }}</textarea>
                    <button type="submit" class="btn-primary mt-3 w-full">Tolak Klaim</button>
                </form>
            </div>
        @endif

        @if ($claim->status === 'approved')
            <form method="POST" action="{{ route('admin.settlements.review.handle', $claim) }}"
                  enctype="multipart/form-data" class="card p-5">
                @csrf
                <input type="hidden" name="action" value="pay">
                <h3 class="card-title">Tandai Sudah Ditransfer</h3>
                <p class="mt-1 text-xs text-ink-muted">
                    Transfer ke rekening mitra, lalu unggah bukti agar admin dapat mencocokkan.
                </p>

                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="transfer_reference" class="field-label">Referensi Transfer</label>
                        <input id="transfer_reference" name="transfer_reference" type="text" class="field-input"
                               value="{{ old('transfer_reference') }}" placeholder="Nomor referensi / berita transfer">
                    </div>
                    <div>
                        <label for="proof" class="field-label">Bukti Transfer</label>
                        <input id="proof" name="proof" type="file" accept="image/*,application/pdf" class="field-input">
                        <p class="mt-1 text-[11px] text-ink-muted">JPG/PNG/PDF, maks 4 MB.</p>
                    </div>
                </div>

                <button type="submit" class="btn-accent mt-4">Konfirmasi Transfer</button>
            </form>
        @endif

        @if ($claim->isPaid())
            <div class="card border-l-4 border-l-success p-5 text-sm">
                <p class="font-semibold text-success">Sudah ditransfer ke mitra</p>
                <p class="mt-1 text-ink">
                    {{ $claim->paid_at?->translatedFormat('d F Y H:i') }}
                    &middot; Referensi: {{ $claim->transfer_reference ?? '—' }}
                </p>
                @if ($claim->proof_path)
                    <a href="{{ route('admin.settlements.review.proof', $claim) }}" class="btn-ghost mt-3">
                        Unduh Bukti Transfer
                    </a>
                @endif
            </div>
        @endif

        @if ($claim->isRejected())
            <div class="card border-l-4 border-l-primary p-4 text-sm">
                <p class="font-semibold text-primary">Klaim ditolak</p>
                <p class="mt-1 text-ink">{{ $claim->rejection_reason }}</p>
            </div>
        @endif

        <div class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h3 class="card-title">Rincian Pembayaran</h3>
                    <p class="mt-1 text-xs text-ink-muted">
                        Cocokkan dengan mutasi dana gateway sebelum menyetujui.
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
                            <th>Invoice</th>
                            <th>Kanal</th>
                            <th>Dibayar</th>
                            <th class="text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($claim->payments as $payment)
                            <tr>
                                <td class="font-mono text-xs font-semibold text-ink">{{ $payment->payment_number }}</td>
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
                    <tfoot>
                        <tr>
                            <td colspan="5" class="text-right font-semibold text-ink">Total klaim</td>
                            <td class="text-right text-base font-bold text-primary">
                                Rp {{ number_format((float) $claim->claimed_amount, 0, ',', '.') }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        @if ($claim->notes)
            <div class="card p-4 text-sm">
                <p class="text-[11px] font-semibold tracking-wide text-ink-muted uppercase">Catatan Mitra</p>
                <p class="mt-1 text-ink">{{ $claim->notes }}</p>
            </div>
        @endif

        <a href="{{ route('admin.settlements.review.index') }}" class="btn-ghost">Kembali ke Daftar Klaim</a>
    </div>
@endsection

