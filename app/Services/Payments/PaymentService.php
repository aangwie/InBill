<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppNotifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Satu pintu untuk seluruh kas masuk.
 *
 *  - recordManual()      : tunai / transfer manual (langsung lunas, ada bukti)
 *  - initiateGateway()   : buat QRIS / Virtual Account (status pending)
 *  - handleNotification(): terapkan webhook gateway secara idempoten
 */
class PaymentService
{
    public function __construct(
        protected GatewayManager $gateways,
        protected WhatsAppNotifier $whatsapp,
    ) {}

    /**
     * Catat pembayaran tunai / transfer yang diterima petugas atau admin.
     *
     * @param  array{amount: float|int|string, method: string, notes?: string|null, proof?: UploadedFile|null}  $data
     */
    public function recordManual(Invoice $invoice, array $data, ?User $collector = null): Payment
    {
        $method = (string) ($data['method'] ?? Payment::METHOD_CASH);

        if (! in_array($method, [Payment::METHOD_CASH, Payment::METHOD_TRANSFER], true)) {
            throw PaymentException::invalidMethod($method);
        }

        $amount = round((float) ($data['amount'] ?? 0), 2);
        $outstanding = $invoice->outstandingAmount();

        if ($invoice->isPaid() || $outstanding <= 0) {
            throw PaymentException::invoiceAlreadyPaid();
        }

        if ($amount <= 0) {
            throw PaymentException::amountMustBePositive();
        }

        if ($amount > $outstanding + 0.001) {
            throw PaymentException::amountExceedsOutstanding($outstanding);
        }

        $proofPath = null;

        if (($data['proof'] ?? null) instanceof UploadedFile) {
            $proofPath = $this->storeProof($data['proof'], (int) $invoice->tenant_id);
        }

        $payment = DB::transaction(function () use ($invoice, $method, $amount, $proofPath, $data, $collector): Payment {
            $paidAt = now();

            $payment = Payment::query()->create([
                'tenant_id' => $invoice->tenant_id,
                'invoice_id' => $invoice->getKey(),
                'customer_id' => $invoice->customer_id,
                'payment_number' => $this->nextPaymentNumber($invoice),
                'method' => $method,
                'amount' => $amount,
                'status' => Payment::STATUS_PAID,
                'proof_path' => $proofPath,
                'collected_by' => $collector?->getKey(),
                'collected_at' => $collector !== null ? $paidAt : null,
                'paid_at' => $paidAt,
                'notes' => $data['notes'] ?? null,
            ]);

            $invoice->applyPayment($amount, $paidAt);

            return $payment;
        });

        // Notifikasi "sudah bayar" ke pelanggan (bila sesi WA mitra aktif).
        // Dijalankan setelah transaksi selesai agar kegagalan gateway tidak
        // membatalkan pencatatan pembayaran.
        $this->whatsapp->notifyPaid($invoice->fresh());

        return $payment;
    }

    /**
     * Buat permintaan pembayaran QRIS / Virtual Account.
     */
    public function initiateGateway(Invoice $invoice, string $channel): Payment
    {
        if (! array_key_exists($channel, Payment::CHANNELS)) {
            throw PaymentException::invalidChannel($channel);
        }

        // Kredensial gateway hanya diatur Super Admin. Bila belum siap,
        // admin mitra harus memakai pencatatan manual.
        if (! $this->gatewayReady()) {
            throw PaymentGatewayException::notConfigured(
                (string) config('services.payments.default', Payment::PROVIDER_MIDTRANS)
            );
        }

        $outstanding = $invoice->outstandingAmount();

        if ($invoice->isPaid() || $outstanding <= 0) {
            throw PaymentException::invoiceAlreadyPaid();
        }

        $provider = $this->providerFor($invoice->tenant);
        $gateway = $this->gateways->driver($provider);

        $payment = Payment::query()->create([
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->getKey(),
            'customer_id' => $invoice->customer_id,
            'payment_number' => $this->nextPaymentNumber($invoice),
            'method' => Payment::METHOD_GATEWAY,
            'channel' => $channel,
            'provider' => $provider,
            'amount' => $outstanding,
            'status' => Payment::STATUS_PENDING,
        ]);

        // order_id harus unik & stabil; nomor pembayaran sudah unik per mitra.
        $payment->forceFill(['external_id' => $payment->payment_number])->save();

        try {
            $charge = $gateway->createCharge($invoice->loadMissing('customer'), $payment);
        } catch (Throwable $e) {
            $payment->forceFill([
                'status' => Payment::STATUS_FAILED,
                'notes' => $e instanceof PaymentGatewayException ? $e->userMessage() : $e->getMessage(),
            ])->save();

            throw $e;
        }

        $payment->forceFill([
            'va_number' => $charge->vaNumber,
            'qr_string' => $charge->qrString,
            'payment_url' => $charge->paymentUrl,
            'expires_at' => $charge->expiresAt ?? now()->addDay(),
            'external_reference' => $charge->reference,
            'gateway_payload' => $charge->raw,
        ])->save();

        return $payment->refresh();
    }

    /**
     * Terapkan notifikasi webhook ke pembayaran & tagihan.
     *
     * Idempoten: notifikasi berulang untuk pembayaran yang sudah lunas tidak
     * menambah `paid_amount` lagi.
     */
    public function handleNotification(string $provider, GatewayNotification $notification): ?Payment
    {
        $payment = Payment::query()
            ->withoutTenantScope()
            ->where('external_id', $notification->externalId)
            // Fallback: sebagian gateway mengirim nomor pembayaran sebagai order id.
            ->orWhere('payment_number', $notification->externalId)
            ->first();

        if ($payment === null) {
            return null;
        }

        $payment->forceFill([
            'provider' => $payment->provider ?? $provider,
            'external_reference' => $notification->reference ?? $payment->external_reference,
            'gateway_payload' => $notification->raw,
        ]);

        if ($notification->isPaid()) {
            if ($payment->isPaid()) {
                // Notifikasi ganda: cukup simpan payload terbaru.
                $payment->save();

                return $payment;
            }

            return DB::transaction(function () use ($payment, $notification): Payment {
                $paidAt = $notification->paidAt ?? now();

                $amount = $notification->amount !== null
                    ? min((float) $notification->amount, (float) $payment->amount)
                    : (float) $payment->amount;

                $payment->forceFill([
                    'status' => Payment::STATUS_PAID,
                    'amount' => $amount,
                    'paid_at' => $paidAt,
                ])->save();

                $invoice = $payment->invoice;

                if ($invoice !== null && ! $invoice->isPaid()) {
                    $invoice->applyPayment($amount, $paidAt);
                }

                // Kabari pelanggan bahwa pembayaran gateway sudah diterima.
                if ($invoice !== null) {
                    $this->whatsapp->notifyPaid($invoice->fresh());
                }

                return $payment;
            });
        }

        $status = match ($notification->status) {
            GatewayNotification::STATUS_EXPIRED => Payment::STATUS_EXPIRED,
            GatewayNotification::STATUS_FAILED => Payment::STATUS_FAILED,
            GatewayNotification::STATUS_REFUNDED => Payment::STATUS_REFUNDED,
            default => $payment->status,
        };

        // Pembayaran yang sudah lunas tidak boleh turun status.
        $payment->forceFill($payment->isPaid() ? [] : ['status' => $status])->save();

        return $payment;
    }

    /**
     * Provider gateway aktif milik PLATFORM (diatur Super Admin).
     *
     * Mitra tidak dapat memilih provider sendiri karena seluruh dana gateway
     * masuk ke rekening platform.
     */
    public function providerFor(?Tenant $tenant = null): string
    {
        return $this->gateways->activeProvider()
            ?? (string) config('services.payments.default', Payment::PROVIDER_MIDTRANS);
    }

    /**
     * Pembayaran gateway siap dipakai (kredensial sudah diisi Super Admin)?
     */
    public function gatewayReady(): bool
    {
        return $this->gateways->isConfigured();
    }

    /**
     * Nomor pembayaran berikutnya untuk mitra & periode tagihan.
     */
    protected function nextPaymentNumber(Invoice $invoice): string
    {
        $tenant = $invoice->tenant ?? Tenant::query()->find($invoice->tenant_id);

        $year = (int) ($invoice->period_year ?: now()->year);
        $month = (int) ($invoice->period_month ?: now()->month);

        return Payment::generateNumber($tenant, $year, $month);
    }

    /**
     * Simpan bukti transfer pada disk privat (tidak dapat diakses publik).
     */
    protected function storeProof(UploadedFile $file, int $tenantId): string
    {
        return (string) $file->store('payment-proofs/'.$tenantId, 'local');
    }

    /**
     * Hapus bukti transfer dari disk.
     */
    public function deleteProof(?string $path): void
    {
        if ($path !== null && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * Tandai pembayaran gateway pending yang sudah lewat masa berlaku.
     */
    public function expireStalePending(?Carbon $now = null): int
    {
        $now ??= now();

        return Payment::query()
            ->withoutTenantScope()
            ->where('method', Payment::METHOD_GATEWAY)
            ->where('status', Payment::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $now)
            ->update([
                'status' => Payment::STATUS_EXPIRED,
                'updated_at' => $now,
            ]);
    }

    /**
     * Hapus pembayaran sekaligus mengembalikan dampaknya pada tagihan.
     *
     * Nominal yang sudah dibayar dikurangi dari `paid_amount`, dan status
     * tagihan dihitung ulang (kembali menjadi belum bayar / tunggakan bila
     * total terbayar tidak lagi menutup tagihan). Tanpa ini, menghapus riwayat
     * pembayaran akan membuat laporan kas masuk tidak sinkron dengan tagihan.
     *
     * @param  bool  $force  hapus permanen (dipakai aksi massal)
     */
    public function deleteWithReversal(Payment $payment, bool $force = false): void
    {
        DB::transaction(function () use ($payment, $force): void {
            $invoice = $payment->invoice;

            if ($invoice !== null && $payment->isPaid()) {
                $remaining = max(0, round((float) $invoice->paid_amount - (float) $payment->amount, 2));
                $fullyPaid = $remaining + 0.001 >= (float) $invoice->total_amount;

                $invoice->forceFill([
                    'paid_amount' => $remaining,
                    'status' => $fullyPaid
                        ? Invoice::STATUS_PAID
                        : ($invoice->due_date !== null && $invoice->due_date->isPast()
                            ? Invoice::STATUS_OVERDUE
                            : Invoice::STATUS_UNPAID),
                    'paid_at' => $fullyPaid ? $invoice->paid_at : null,
                ])->save();
            }

            if ($force) {
                $payment->forceDelete();

                return;
            }

            $payment->delete();
        });
    }

    /**
     * Ringkasan kas masuk untuk sebuah tagihan.
     *
     * @return array{paid: float, pending: float, payments: int}
     */
    public function summaryFor(Invoice $invoice): array
    {
        $query = Payment::query()->where('invoice_id', $invoice->getKey());

        return [
            'paid' => (float) (clone $query)->paid()->sum('amount'),
            'pending' => (float) (clone $query)->pending()->sum('amount'),
            'payments' => (clone $query)->count(),
        ];
    }
}
