{{--
    Template kwitansi PDF (dompdf).
    Sengaja memakai CSS inline sederhana: dompdf hanya mendukung CSS2 terbatas
    (tanpa flexbox/grid, tanpa variabel CSS).
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kwitansi {{ $invoice->invoice_number }}</title>
    <style>
        @page {
            margin: 28px 32px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10.5px;
            color: #1f2933;
            line-height: 1.5;
            margin: 0;
        }

        .muted {
            color: #5f6b76;
        }

        .small {
            font-size: 9px;
        }

        .mono {
            font-family: 'DejaVu Sans Mono', monospace;
        }

        /* ---------- Kop ---------- */
        table.kop {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #d32f2f;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }

        table.kop td {
            vertical-align: top;
            padding: 0;
        }

        .brand {
            font-size: 17px;
            font-weight: bold;
            color: #d32f2f;
            letter-spacing: 0.2px;
        }

        .brand-sub {
            font-size: 9px;
            color: #5f6b76;
            margin-top: 2px;
        }

        .doc-title {
            text-align: right;
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 1.6px;
            text-transform: uppercase;
            color: #1f2933;
        }

        .doc-number {
            text-align: right;
            font-size: 9.5px;
            color: #5f6b76;
            margin-top: 3px;
        }

        /* ---------- Stempel status ---------- */
        .stamp {
            display: inline-block;
            border: 2px solid #2e7d32;
            color: #2e7d32;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 2.5px;
            padding: 4px 12px;
            text-transform: uppercase;
        }

        /* ---------- Blok info ---------- */
        table.info {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        table.info td {
            vertical-align: top;
            padding: 0 10px 0 0;
            width: 50%;
        }

        .panel {
            border: 1px solid #e6e8eb;
            background: #f8f9fa;
            padding: 9px 11px;
        }

        .panel-title {
            font-size: 8.5px;
            font-weight: bold;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            color: #5f6b76;
            margin-bottom: 5px;
        }

        table.kv {
            width: 100%;
            border-collapse: collapse;
        }

        table.kv td {
            padding: 1.5px 0;
            vertical-align: top;
            font-size: 10px;
        }

        table.kv td.k {
            color: #5f6b76;
            width: 42%;
        }

        table.kv td.v {
            font-weight: bold;
        }

        /* ---------- Tabel nominal ---------- */
        table.amounts {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        table.amounts th {
            background: #1f2933;
            color: #ffffff;
            font-size: 9px;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            text-align: left;
            padding: 6px 9px;
        }

        table.amounts td {
            border: 1px solid #e6e8eb;
            padding: 6px 9px;
            font-size: 10.5px;
        }

        table.amounts td.right,
        table.amounts th.right {
            text-align: right;
        }

        table.amounts tr.total td {
            background: #fdecec;
            font-weight: bold;
            font-size: 11.5px;
            color: #c62828;
            border-top: 2px solid #d32f2f;
        }

        table.amounts tr.paid td {
            background: #e8f5e9;
            font-weight: bold;
            color: #2e7d32;
        }

        /* ---------- Riwayat pembayaran ---------- */
        table.payments {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        table.payments th {
            border-bottom: 1px solid #e6e8eb;
            font-size: 8.5px;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: #5f6b76;
            text-align: left;
            padding: 5px 9px;
        }

        table.payments td {
            border-bottom: 1px solid #f1f2f4;
            padding: 5px 9px;
            font-size: 10px;
        }

        table.payments td.right,
        table.payments th.right {
            text-align: right;
        }

        .section-title {
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            color: #5f6b76;
            margin: 0 0 5px;
        }

        /* ---------- Tanda tangan & catatan ---------- */
        table.footer {
            width: 100%;
            border-collapse: collapse;
            margin-top: 18px;
        }

        table.footer td {
            vertical-align: top;
            padding: 0;
            width: 50%;
        }

        .sign {
            text-align: center;
            font-size: 9.5px;
            color: #5f6b76;
        }

        .sign-line {
            margin-top: 42px;
            border-top: 1px solid #1f2933;
            padding-top: 4px;
            font-size: 10px;
            font-weight: bold;
            color: #1f2933;
        }

        .note {
            margin-top: 16px;
            border-top: 1px dashed #e6e8eb;
            padding-top: 8px;
            font-size: 8.5px;
            color: #5f6b76;
            line-height: 1.6;
        }
    </style>
</head>
<body>
    {{-- Kop dokumen --}}
    <table class="kop">
        <tr>
            <td>
                <div class="brand">{{ $tenant?->name ?? config('app.name', 'InBill') }}</div>
                <div class="brand-sub">
                    {{ $tenant?->typeLabel() ?? 'Layanan Internet' }}
                    @if (filled($tenant?->phone))
                        &middot; {{ $tenant->phone }}
                    @endif
                    @if (filled($tenant?->email))
                        &middot; {{ $tenant->email }}
                    @endif
                </div>
                @if (filled($tenant?->address))
                    <div class="brand-sub">{{ $tenant->address }}</div>
                @endif
            </td>
            <td>
                <div class="doc-title">Kwitansi Pembayaran</div>
                <div class="doc-number mono">{{ $invoice->invoice_number }}</div>
                <div class="doc-number">Periode {{ $invoice->periodLabel() }}</div>
            </td>
        </tr>
    </table>
    {{-- Status & info pelanggan --}}
    <table class="info">
        <tr>
            <td>
                <div class="panel">
                    <div class="panel-title">Ditagihkan kepada</div>
                    <table class="kv">
                        <tr>
                            <td class="k">Nama</td>
                            <td class="v">{{ $customer?->name ?? '—' }}</td>
                        </tr>
                        <tr>
                            <td class="k">Nomor internet</td>
                            <td class="v mono">{{ $customer?->internet_number ?? '—' }}</td>
                        </tr>
                        @if (filled($customer?->package_name))
                            <tr>
                                <td class="k">Paket</td>
                                <td class="v">{{ $customer->package_name }}</td>
                            </tr>
                        @endif
                        @if (filled($customer?->address))
                            <tr>
                                <td class="k">Alamat</td>
                                <td class="v">{{ $customer->address }}</td>
                            </tr>
                        @endif
                        @if (filled($customer?->whatsapp))
                            <tr>
                                <td class="k">WhatsApp</td>
                                <td class="v">{{ $customer->whatsapp }}</td>
                            </tr>
                        @endif
                    </table>
                </div>
            </td>
            <td>
                <div class="panel">
                    <div class="panel-title">Rincian Tagihan</div>
                    <table class="kv">
                        <tr>
                            <td class="k">Periode</td>
                            <td class="v">{{ $invoice->periodLabel() }}</td>
                        </tr>
                        <tr>
                            <td class="k">Jatuh tempo</td>
                            <td class="v">{{ $invoice->due_date?->translatedFormat('d F Y') ?? '—' }}</td>
                        </tr>
                        <tr>
                            <td class="k">Diterbitkan</td>
                            <td class="v">{{ $invoice->issued_at?->translatedFormat('d F Y') ?? '—' }}</td>
                        </tr>
                        <tr>
                            <td class="k">Status</td>
                            <td class="v">{{ $invoice->statusLabel() }}</td>
                        </tr>
                        <tr>
                            <td class="k">Dibayar pada</td>
                            <td class="v">{{ $invoice->paid_at?->translatedFormat('d F Y H:i') ?? '—' }}</td>
                        </tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    {{-- Rincian nominal --}}
    <table class="amounts">
        <thead>
            <tr>
                <th>Uraian</th>
                <th class="right">Nominal</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Tagihan bulan {{ $invoice->periodLabel() }}</td>
                <td class="right">Rp {{ number_format((float) $invoice->base_amount, 0, ',', '.') }}</td>
            </tr>
            @if ((float) $invoice->arrears_amount > 0)
                <tr>
                    <td>Tunggakan periode sebelumnya</td>
                    <td class="right">Rp {{ number_format((float) $invoice->arrears_amount, 0, ',', '.') }}</td>
                </tr>
            @endif
            <tr class="total">
                <td>Total tagihan</td>
                <td class="right">Rp {{ number_format((float) $invoice->total_amount, 0, ',', '.') }}</td>
            </tr>
            <tr class="paid">
                <td>Jumlah dibayar</td>
                <td class="right">Rp {{ number_format($paidTotal, 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    {{-- Riwayat pembayaran --}}
    @if ($payments->isNotEmpty())
        <p class="section-title">Riwayat Pembayaran</p>
        <table class="payments">
            <thead>
                <tr>
                    <th>Nomor</th>
                    <th>Metode</th>
                    <th>Waktu</th>
                    <th class="right">Nominal</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payments as $payment)
                    <tr>
                        <td class="mono">{{ $payment->payment_number }}</td>
                        <td>{{ $payment->channelLabel() }}</td>
                        <td>{{ $payment->paid_at?->translatedFormat('d M Y H:i') ?? '—' }}</td>
                        <td class="right">Rp {{ number_format((float) $payment->amount, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Tanda tangan --}}
    <table class="footer">
        <tr>
            <td>
                <div class="stamp">Lunas</div>
                <p class="small muted" style="margin-top: 6px;">
                    Dicetak {{ $printedAt->translatedFormat('d F Y H:i') }}
                </p>
            </td>
            <td>
                <div class="sign">
                    {{ $tenant?->name ?? config('app.name', 'InBill') }}
                    <div class="sign-line">Admin / Kasir</div>
                </div>
            </td>
        </tr>
    </table>

    <div class="note">
        Kwitansi ini sah sebagai bukti pembayaran tagihan internet periode
        {{ $invoice->periodLabel() }} dan dibuat otomatis oleh sistem
        {{ config('app.name', 'InBill') }}.
        Simpan dokumen ini sebagai arsip pembayaran Anda.
    </div>
</body>
</html>
