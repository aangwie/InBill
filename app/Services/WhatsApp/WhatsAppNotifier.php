<?php

namespace App\Services\WhatsApp;

use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\WhatsAppSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sinkronisasi sesi WhatsApp + pengiriman notifikasi tagihan.
 *
 * Sesi bersifat per mitra: pesan pelanggan mitra A selalu dikirim dari nomor
 * WhatsApp mitra A, bukan nomor mitra lain.
 */
class WhatsAppNotifier
{
    /** Masa berlaku QR (detik) — Baileys merotasi QR setiap ±20 detik. */
    public const QR_TTL = 60;

    public function __construct(protected WhatsAppGatewayManager $gateways) {}

    /**
     * Sesi WhatsApp milik sebuah mitra (dibuat bila belum ada).
     */
    public function sessionFor(Tenant|int $tenant): WhatsAppSession
    {
        $tenantId = $tenant instanceof Tenant ? (int) $tenant->getKey() : $tenant;

        return WhatsAppSession::forTenant($tenantId);
    }

    /**
     * Mulai sesi (menampilkan QR) lalu simpan statusnya.
     *
     * @param  bool  $force  hapus sesi di gateway lalu minta QR baru
     */
    public function connect(WhatsAppSession $session, bool $force = false): WhatsAppSession
    {
        $state = $this->gateways->driver()->startSession($session->session_key, $force);

        return $this->diagnose($this->persist($session, $state), $state);
    }

    /**
     * Perbarui status sesi dari gateway (dipakai polling QR).
     */
    public function refresh(WhatsAppSession $session): WhatsAppSession
    {
        $state = $this->gateways->driver()->sessionState($session->session_key);

        return $this->diagnose($this->persist($session, $state), $state);
    }

    /**
     * Diagnosis terakhir untuk sebuah sesi (dipakai panel Super Admin).
     *
     * @return list<string>
     */
    public function logs(WhatsAppSession $session): array
    {
        try {
            return $this->gateways->driver()->logs($session->session_key);
        } catch (WhatsAppException) {
            return [];
        }
    }

    /**
     * Putuskan sesi di gateway lalu tandai terputus di database.
     */
    public function disconnect(WhatsAppSession $session): WhatsAppSession
    {
        try {
            $this->gateways->driver()->logout($session->session_key);
        } catch (Throwable $e) {
            Log::warning('Logout WhatsApp gagal', ['session' => $session->session_key, 'error' => $e->getMessage()]);
        }

        $session->forceFill([
            'status' => WhatsAppSession::STATUS_DISCONNECTED,
            'qr_string' => null,
            'qr_expires_at' => null,
            'connected_at' => null,
            'last_checked_at' => now(),
            'last_error' => null,
        ])->save();

        return $session;
    }

    /**
     * Notifikasi "sudah bayar" untuk sebuah tagihan.
     *
     * @param  bool  $force  abaikan pengaturan notify_on_paid (kirim manual)
     */
    public function notifyPaid(Invoice $invoice, bool $force = false): bool
    {
        $invoice->loadMissing(['customer', 'tenant']);

        $session = $this->sessionFor((int) $invoice->tenant_id);

        if (! $force && ! $session->notify_on_paid) {
            return false;
        }

        if (! $session->isConnected()) {
            return false;
        }

        return $this->send($session, $invoice, $session->paidTemplate(), ['{status}' => 'LUNAS']);
    }

    /**
     * Notifikasi "belum bayar" / pengingat tagihan.
     */
    public function notifyUnpaid(Invoice $invoice, bool $force = true): bool
    {
        $invoice->loadMissing(['customer', 'tenant']);

        $session = $this->sessionFor((int) $invoice->tenant_id);

        if (! $force && ! $session->notify_on_unpaid) {
            return false;
        }

        if (! $session->isConnected()) {
            return false;
        }

        return $this->send($session, $invoice, $session->unpaidTemplate(), ['{status}' => 'BELUM BAYAR']);
    }

    /**
     * Kirim pesan uji ke nomor tertentu (verifikasi sesi admin).
     */
    public function sendTest(WhatsAppSession $session, string $phone): void
    {
        $normalized = $this->gateways->setting()->normalizePhone($phone);

        if ($normalized === null) {
            throw WhatsAppException::invalidPhone();
        }

        if (! $session->isConnected()) {
            throw WhatsAppException::sessionNotConnected();
        }

        $tenantName = $session->tenant?->name ?? 'InBill';

        $this->gateways->driver()->sendMessage(
            $session->session_key,
            $normalized,
            'Tes koneksi WhatsApp dari '.$tenantName.'. Jika pesan ini diterima, gateway sudah berfungsi.'
        );
    }

    /**
     * Susun pesan dari template + data tagihan.
     *
     * @param  array<string, string>  $extra
     */
    public function render(Invoice $invoice, string $template, array $extra = []): string
    {
        $invoice->loadMissing(['customer', 'tenant']);

        $customer = $invoice->customer;

        $replacements = array_merge([
            '{nama}' => (string) ($customer?->name ?? 'Pelanggan'),
            '{nomor}' => (string) ($customer?->internet_number ?? '-'),
            '{periode}' => $invoice->periodLabel(),
            '{nominal}' => 'Rp '.number_format((float) $invoice->total_amount, 0, ',', '.'),
            '{mitra}' => (string) ($invoice->tenant?->name ?? 'InBill'),
            '{jatuh_tempo}' => $invoice->due_date?->translatedFormat('d F Y') ?? '-',
            '{status}' => $invoice->statusLabel(),
        ], $extra);

        return str_replace(array_keys($replacements), array_values($replacements), $template);
    }

    /**
     * @param  array<string, string>  $extra
     */
    protected function send(WhatsAppSession $session, Invoice $invoice, string $template, array $extra): bool
    {
        $phone = $this->gateways->setting()->normalizePhone($invoice->customer?->whatsapp);

        if ($phone === null) {
            Log::info('Notifikasi WhatsApp dilewati: nomor pelanggan kosong', [
                'invoice' => $invoice->invoice_number,
            ]);

            return false;
        }

        try {
            $this->gateways->driver()->sendMessage(
                $session->session_key,
                $phone,
                $this->render($invoice, $template, $extra)
            );

            return true;
        } catch (Throwable $e) {
            // Notifikasi tidak boleh menggagalkan proses pembayaran.
            Log::warning('Notifikasi WhatsApp gagal dikirim', [
                'invoice' => $invoice->invoice_number,
                'session' => $session->session_key,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Simpan hasil pembacaan gateway ke database.
     *
     * Saat gateway masih menyiapkan sesi (`initializing`) tidak ada QR baru,
     * sehingga QR terakhir dipertahankan agar gambar tidak berkedip/hilang
     * selama halaman melakukan polling.
     */
    protected function persist(WhatsAppSession $session, SessionState $state): WhatsAppSession
    {
        $isConnected = $state->isConnected();
        $isWaiting = $state->status === SessionState::WAITING_QR;

        $qr = $isWaiting
            ? ($state->qr ?? $session->qr_string)
            : null;

        $session->forceFill([
            'status' => $state->status,
            'qr_string' => $qr,
            'qr_expires_at' => $qr !== null
                ? Carbon::now()->addSeconds(self::QR_TTL)
                : null,
            'phone_number' => $state->phone ?? $session->phone_number,
            'connected_at' => $isConnected ? ($session->connected_at ?? now()) : null,
            'last_checked_at' => now(),
            'last_error' => $state->error,
        ])->save();

        return $session;
    }

    /**
     * Periksa apakah gateway benar-benar macet, lalu tandai sesi sebagai gangguan.
     *
     * Gateway dapat terus membalas `initializing` tanpa pernah menghasilkan QR
     * (mis. WhatsApp menolak handshake dengan kode 405). Tanpa langkah ini
     * halaman akan berputar selamanya dengan status "Menunggu scan QR".
     * Diagnosis diambil dari log gateway hanya saat QR belum tersedia, sehingga
     * polling normal tidak menambah permintaan.
     */
    protected function diagnose(WhatsAppSession $session, SessionState $state): WhatsAppSession
    {
        if ($state->isConnected() || $state->qr !== null || $state->status !== SessionState::WAITING_QR) {
            return $session;
        }

        $diagnosis = GatewayDiagnosis::fromLogs($this->logs($session), $state->raw['status'] ?? null);

        if (! $diagnosis->blocked) {
            return $session;
        }

        $session->forceFill([
            'status' => WhatsAppSession::STATUS_ERROR,
            'qr_string' => null,
            'qr_expires_at' => null,
            'last_checked_at' => now(),
            'last_error' => $diagnosis->message,
        ])->save();

        Log::warning('Gateway WhatsApp macet', [
            'session' => $session->session_key,
            'diagnosis' => $diagnosis->code,
            'detail' => $diagnosis->detail,
        ]);

        return $session;
    }
}
