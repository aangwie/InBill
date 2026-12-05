<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * Kontrak minimal yang dibutuhkan aplikasi dari sebuah payment gateway.
 *
 * Implementasi nyata: {@see MidtransGateway} dan {@see XenditGateway}.
 * Implementasi palsu dipakai pada pengujian sehingga tidak ada panggilan HTTP.
 */
interface PaymentGateway
{
    /**
     * Nama driver: "midtrans" atau "xendit".
     */
    public function name(): string;

    /**
     * Buat permintaan pembayaran (QRIS / Virtual Account).
     *
     * @throws PaymentGatewayException
     */
    public function createCharge(Invoice $invoice, Payment $payment): GatewayCharge;

    /**
     * Verifikasi signature webhook lalu normalisasi payload.
     *
     * @throws PaymentGatewayException
     */
    public function parseWebhook(Request $request): GatewayNotification;
}
