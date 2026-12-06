@extends('layouts.public')

@section('title', 'Cek Status Pembayaran')

@section('content')
    <div class="mx-auto max-w-2xl">
        {{-- Pengantar --}}
        <div class="text-center">
            <span class="badge-neutral">Layanan Pelanggan</span>
            <h1 class="mt-3 text-2xl font-bold tracking-tight text-ink sm:text-3xl">
                Cek Status Pembayaran Internet
            </h1>
            <p class="mx-auto mt-2 max-w-xl text-sm leading-relaxed text-ink-muted">
                Masukkan <span class="font-semibold text-ink">nomor internet</span> Anda lalu pilih
                bulan dan tahun pembayaran. Bila tagihan sudah lunas, kwitansi PDF siap cetak
                dapat langsung diunduh.
            </p>
        </div>

        {{-- Form pencarian --}}
        <div class="card mt-8 p-6 sm:p-7">
            @if ($errors->any())
                <div class="mb-5 flex items-start gap-3 rounded-xl border border-primary/25 bg-primary-soft px-4 py-3 text-sm text-primary"
                     role="alert">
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

            <form method="POST" action="{{ route('public.check') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="internet_number" class="field-label">Nomor Internet</label>
                    <input id="internet_number" name="internet_number" type="text"
                           value="{{ old('internet_number', $internetNumber) }}"
                           class="field-input font-mono tracking-widest" maxlength="20" required autofocus
                           inputmode="numeric" autocomplete="off" placeholder="00100000042">
                    <p class="mt-1 text-[11px] text-ink-muted">
                        11 digit: <span class="font-semibold text-ink">kode mitra 3 digit</span> +
                        <span class="font-semibold text-ink">8 digit angka</span> (tertera pada tagihan
                        atau kwitansi Anda).
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="period_month" class="field-label">Bulan Pembayaran</label>
                        <select id="period_month" name="period_month" class="field-input" required>
                            @foreach ($months as $number => $label)
                                <option value="{{ $number }}" @selected((int) old('period_month', $defaultMonth) === (int) $number)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="period_year" class="field-label">Tahun Pembayaran</label>
                        <select id="period_year" name="period_year" class="field-input" required>
                            @foreach ($years as $year)
                                <option value="{{ $year }}" @selected((int) old('period_year', $defaultYear) === (int) $year)>
                                    {{ $year }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn-accent w-full">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z"/>
                    </svg>
                    Cek Status Pembayaran
                </button>
            </form>
        </div>

        @if ($result !== null)
            @php($invoice = $result->invoice)
            @php($customer = $result->customer)

            @if ($result->isPaid())
                {{-- ======================= LUNAS ======================= --}}
                <div class="card mt-6 overflow-hidden border-l-4 border-l-success">
                    <div class="card-header">
                        <div class="flex items-center gap-3">
                            <span class="flex size-10 items-center justify-center rounded-full bg-success-soft text-success">
                                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/>
                                </svg>
                            </span>
                            <div>
                                <h2 class="text-base font-bold text-ink">Tagihan Sudah Lunas</h2>
                                <p class="text-xs text-ink-muted">
                                    Periode {{ $invoice->periodLabel() }} &middot; {{ $invoice->invoice_number }}
                                </p>
                            </div>
                        </div>
                        <span class="badge-success">{{ $invoice->statusLabel() }}</span>
                    </div>

                    <div class="space-y-4 p-5">
                        <dl class="grid gap-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Nama Pelanggan</dt>
                                <dd class="mt-0.5 font-semibold text-ink">{{ $customer?->name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Nomor Internet</dt>
                                <dd class="mt-0.5 font-mono text-xs font-semibold text-ink">{{ $customer?->internet_number ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Mitra</dt>
                                <dd class="mt-0.5 text-ink">{{ $invoice->tenant?->name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Tanggal Lunas</dt>
                                <dd class="mt-0.5 text-ink">
                                    {{ $invoice->paid_at?->translatedFormat('d F Y H:i') ?? '—' }}
                                </dd>
                            </div>
                        </dl>

                        <div class="rounded-xl bg-canvas p-4">
                            <dl class="space-y-2 text-sm">
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="text-ink-muted">Tagihan bulan berjalan</dt>
                                    <dd class="font-semibold text-ink">
                                        Rp {{ number_format((float) $invoice->base_amount, 0, ',', '.') }}
                                    </dd>
                                </div>
                                @if ((float) $invoice->arrears_amount > 0)
                                    <div class="flex items-center justify-between gap-3">
                                        <dt class="text-ink-muted">Tunggakan sebelumnya</dt>
                                        <dd class="font-semibold text-primary">
                                            Rp {{ number_format((float) $invoice->arrears_amount, 0, ',', '.') }}
                                        </dd>
                                    </div>
                                @endif
                                <div class="flex items-center justify-between gap-3 border-t border-line pt-2">
                                    <dt class="font-semibold text-ink">Total tagihan</dt>
                                    <dd class="font-bold text-ink">
                                        Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}
                                    </dd>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <dt class="font-semibold text-success">Sudah dibayar</dt>
                                    <dd class="font-bold text-success">
                                        Rp {{ number_format((float) $paidTotal, 0, ',', '.') }}
                                    </dd>
                                </div>
                            </dl>
                        </div>


                        @if ($invoice->payments->isNotEmpty())
                            <div class="overflow-x-auto">
                                <table class="table-base">
                                    <thead>
                                        <tr>
                                            <th>Nomor Pembayaran</th>
                                            <th>Metode</th>
                                            <th class="text-right">Nominal</th>
                                            <th>Waktu</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($invoice->payments as $payment)
                                            <tr>
                                                <td class="font-mono text-xs">{{ $payment->payment_number }}</td>
                                                <td class="text-xs">{{ $payment->channelLabel() }}</td>
                                                <td class="text-right font-semibold">
                                                    Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}
                                                </td>
                                                <td class="text-xs text-ink-muted">
                                                    {{ $payment->paid_at?->translatedFormat('d M Y H:i') ?? '—' }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif

                        {{-- Kwitansi PDF siap cetak (URL bertanda tangan, berlaku 24 jam) --}}
                        @if ($receiptUrl)
                            <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                                <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" class="btn-accent">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M6.75 3v11.25A2.25 2.25 0 0 0 9 16.5h2.25M6.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0 1 16.5 16.5h-2.25m-7.5 0h7.5m-7.5 0-1 3m8.5-3 1 3m0 0 .5 1.5m-.5-1.5h-9.5m0 0-.5 1.5M9 11.25v1.5M12 9v3.75m3-6v6"/>
                                    </svg>
                                    Buka Kwitansi PDF
                                </a>
                                <a href="{{ $receiptUrl }}" download class="btn-ghost">Unduh PDF</a>
                                <p class="text-[11px] text-ink-muted">
                                    Tautan berlaku 24 jam. Gunakan
                                    <span class="font-semibold text-ink">Cetak</span> pada penampil PDF
                                    untuk mencetak kwitansi.
                                </p>
                            </div>
                        @endif
                    </div>
                </div>

            @elseif ($result->isUnpaid())
                {{-- ======================= BELUM BAYAR ======================= --}}
                <div class="card mt-6 overflow-hidden border-l-4 border-l-primary">
                    <div class="card-header">
                        <div class="flex items-center gap-3">
                            <span class="flex size-10 items-center justify-center rounded-full bg-primary-soft text-primary">
                                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.9" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                          d="M12 9v3.75m0 3.75h.008M10.34 3.94 2.7 17.06A1.5 1.5 0 0 0 4 19.5h16a1.5 1.5 0 0 0 1.3-2.44L13.66 3.94a1.5 1.5 0 0 0-2.6 0Z"/>
                                </svg>
                            </span>
                            <div>
                                <h2 class="text-base font-bold text-ink">Tagihan Belum Dibayar</h2>
                                <p class="text-xs text-ink-muted">
                                    Periode {{ $invoice->periodLabel() }} &middot; {{ $invoice->invoice_number }}
                                </p>
                            </div>
                        </div>
                        <span class="badge-danger">{{ $invoice->statusLabel() }}</span>
                    </div>

                    <div class="space-y-4 p-5">
                        <dl class="grid gap-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Nama Pelanggan</dt>
                                <dd class="mt-0.5 font-semibold text-ink">{{ $customer?->name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Nomor Internet</dt>
                                <dd class="mt-0.5 font-mono text-xs font-semibold text-ink">{{ $customer?->internet_number ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Jatuh Tempo</dt>
                                <dd class="mt-0.5 text-ink">{{ $invoice->due_date?->translatedFormat('d F Y') ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Keterlambatan</dt>
                                <dd class="mt-0.5 text-ink">
                                    {{ $invoice->daysLate() > 0 ? $invoice->daysLate().' hari' : 'Belum jatuh tempo' }}
                                </dd>
                            </div>
                        </dl>

                        <div class="flex items-center justify-between gap-3 rounded-xl bg-canvas p-4">
                            <div>
                                <p class="text-[11px] font-semibold tracking-widest text-ink-muted uppercase">Sisa Tagihan</p>
                                <p class="mt-0.5 text-2xl font-bold text-primary">
                                    Rp {{ number_format($invoice->outstandingAmount(), 0, ',', '.') }}
                                </p>
                            </div>
                            <div class="text-right text-xs text-ink-muted">
                                <p>Total tagihan</p>
                                <p class="font-semibold text-ink">
                                    Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}
                                </p>
                                @if ((float) $invoice->paid_amount > 0)
                                    <p class="mt-1">Terbayar</p>
                                    <p class="font-semibold text-success">
                                        Rp {{ number_format((float) $invoice->paid_amount, 0, ',', '.') }}
                                    </p>
                                @endif
                            </div>
                        </div>

                        <p class="rounded-xl bg-accent-soft px-4 py-3 text-xs leading-relaxed text-ink">
                            Silakan melakukan pembayaran ke admin mitra
                            <span class="font-semibold">{{ $invoice->tenant?->name ?? 'Anda' }}</span>.
                            Kwitansi PDF hanya tersedia setelah tagihan dinyatakan lunas.
                        </p>
                    </div>
                </div>

            @elseif ($result->status === \App\Services\PublicStatus\PaymentStatusResult::MISSING)
                {{-- ============ PELANGGAN ADA, TAGIHAN BELUM DIBUAT ============ --}}
                <div class="card mt-6 p-5">
                    <div class="flex items-start gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-canvas text-ink-muted">
                            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                            </svg>
                        </span>
                        <div class="text-sm">
                            <h2 class="font-bold text-ink">Belum ada tagihan untuk periode ini</h2>
                            <p class="mt-1 text-xs leading-relaxed text-ink-muted">
                                Nomor internet
                                <span class="font-mono font-semibold text-ink">{{ $result->internetNumber }}</span>
                                terdaftar sebagai <span class="font-semibold text-ink">{{ $result->customer?->name }}</span>,
                                tetapi tagihan periode
                                <span class="font-semibold text-ink">{{ $result->periodLabel() }}</span>
                                belum diterbitkan.
                            </p>
                            <p class="mt-2 text-xs leading-relaxed text-ink-muted">
                                Silakan periksa bulan/tahun lain atau hubungi admin mitra Anda.
                            </p>
                        </div>
                    </div>
                </div>
            @elseif ($result->status === \App\Services\PublicStatus\PaymentStatusResult::AMBIGUOUS)
                {{-- ============ NOMOR DIPAKAI LEBIH DARI SATU MITRA ============ --}}
                <div class="card mt-6 p-5">
                    <div class="flex items-start gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-accent-soft text-accent">
                            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M12 9v3.75m0 3.75h.008M10.34 3.94 2.7 17.06A1.5 1.5 0 0 0 4 19.5h16a1.5 1.5 0 0 0 1.3-2.44L13.66 3.94a1.5 1.5 0 0 0-2.6 0Z"/>
                            </svg>
                        </span>
                        <div class="text-sm">
                            <h2 class="font-bold text-ink">Nomor internet terdaftar di lebih dari satu mitra</h2>
                            <p class="mt-1 text-xs leading-relaxed text-ink-muted">
                                Nomor <span class="font-mono font-semibold text-ink">{{ $result->internetNumber }}</span>
                                dipakai beberapa mitra, sehingga status tidak dapat dipastikan secara otomatis.
                                Silakan hubungi admin mitra Anda untuk memeriksa tagihan.
                            </p>
                        </div>
                    </div>
                </div>
            @else
                {{-- ======================= TIDAK DITEMUKAN ======================= --}}
                <div class="card mt-6 p-5">
                    <div class="flex items-start gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-soft text-primary">
                            <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                      d="M9.75 9.75 14.25 14.25M14.25 9.75 9.75 14.25M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                            </svg>
                        </span>
                        <div class="text-sm">
                            <h2 class="font-bold text-ink">Nomor internet tidak ditemukan</h2>
                            <p class="mt-1 text-xs leading-relaxed text-ink-muted">
                                Nomor <span class="font-mono font-semibold text-ink">{{ $result->internetNumber }}</span>
                                tidak terdaftar. Periksa kembali penulisannya (tanpa spasi) atau hubungi
                                admin mitra Anda.
                            </p>
                        </div>
                    </div>
                </div>
            @endif
        @endif

        <p class="mt-8 text-center text-xs leading-relaxed text-ink-muted">
            Data yang ditampilkan hanya status pembayaran untuk nomor internet yang Anda masukkan.
            Riwayat lengkap tersedia di dashboard mitra.
        </p>
    </div>
@endsection

