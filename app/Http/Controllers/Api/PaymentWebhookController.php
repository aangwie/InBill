<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\GatewayManager;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endpoint webhook payment gateway (publik, tanpa autentikasi user).
 *
 * Keamanan bergantung pada verifikasi signature di masing-masing gateway:
 *  - Midtrans : SHA512(order_id + status_code + gross_amount + server_key)
 *  - Xendit   : header x-callback-token
 *
 * Endpoint ini sengaja idempoten: gateway dapat mengirim notifikasi berulang
 * tanpa membuat `paid_amount` tagihan bertambah dua kali.
 */
class PaymentWebhookController extends Controller
{
    public function handle(
        Request $request,
        string $provider,
        GatewayManager $gateways,
        PaymentService $payments,
    ): JsonResponse {
        $provider = strtolower($provider);

        if (! in_array($provider, $gateways->supported(), true)) {
            return response()->json([
                'message' => 'Provider tidak dikenal.',
                'code' => 'unknown_provider',
            ], Response::HTTP_NOT_FOUND);
        }

        try {
            $notification = $gateways->driver($provider)->parseWebhook($request);
        } catch (PaymentGatewayException $e) {
            Log::warning('Webhook ditolak', [
                'provider' => $provider,
                'reason' => $e->getMessage(),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'message' => $e->userMessage(),
                'code' => 'invalid_signature',
            ], Response::HTTP_FORBIDDEN);
        }

        $payment = $payments->handleNotification($provider, $notification);

        if ($payment === null) {
            Log::warning('Webhook untuk pembayaran yang tidak dikenal', [
                'provider' => $provider,
                'external_id' => $notification->externalId,
            ]);

            // Tetap 200 agar gateway berhenti mengulang notifikasi yang
            // memang tidak pernah kita buat.
            return response()->json([
                'message' => 'Pembayaran tidak ditemukan, notifikasi diabaikan.',
                'code' => 'ignored',
                'external_id' => $notification->externalId,
            ]);
        }

        Log::info('Webhook pembayaran diterapkan', [
            'provider' => $provider,
            'external_id' => $notification->externalId,
            'gateway_status' => $notification->status,
            'payment_id' => $payment->getKey(),
            'payment_status' => $payment->status,
        ]);

        return response()->json([
            'message' => 'Notifikasi diterima.',
            'code' => 'processed',
            'data' => [
                'payment_number' => $payment->payment_number,
                'status' => $payment->status,
                'invoice_status' => $payment->invoice?->status,
            ],
        ]);
    }
}
