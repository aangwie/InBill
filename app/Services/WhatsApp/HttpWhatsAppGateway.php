<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsAppPlatformSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Adapter HTTP ke gateway WhatsApp Baileys (gateway.billnesia.com).
 *
 * Kontrak endpoint (lihat server.js pada gateway):
 *
 *   GET    {base}/health                      → {"status":"ok","engine":"Baileys","activeSessions":0,"dns":"Connected"}
 *   GET    {base}/qr/{deviceId}[?force=true]  → {"status":"connected","phone_number":"628.."}
 *                                              | {"status":"pending","qr":"data:image/png;base64,..."}
 *                                              | {"status":"initializing","message":"..."}
 *   GET    {base}/status/{deviceId}           → {"status":"connected|pending|connecting|disconnected"}
 *   POST   {base}/send                        → {"success":true,"messageId":"..."}
 *                                              body: {"device_id":"mitra-1","nomor_penerima":"628..","pesan":"...","api_key":"..."}
 *   POST   {base}/disconnect/{deviceId}       → {"success":true,"message":"Disconnected"}
 *
 * Catatan: QR dikirim gateway sebagai **data URL PNG** (`data:image/png;base64,...`),
 * bukan string payload, sehingga halaman menampilkannya langsung sebagai gambar.
 */
class HttpWhatsAppGateway implements WhatsAppGateway
{
    public function __construct(protected WhatsAppPlatformSetting $setting) {}

    public function startSession(string $sessionKey, bool $force = false): SessionState
    {
        // Gateway memulai sesi di latar belakang dan mengembalikan
        // `initializing` pada panggilan pertama; polling berikutnya membawa QR.
        $body = $this->request(
            'get',
            '/qr/'.rawurlencode($sessionKey),
            $force ? ['force' => 'true'] : []
        );

        return $this->toState($body);
    }

    public function sessionState(string $sessionKey): SessionState
    {
        // `/status` hanya melaporkan `pending` SETELAH QR benar-benar dibuat;
        // perangkat baru dilaporkan `disconnected`, perangkat yang sedang
        // disiapkan dilaporkan `connecting`. Karena itu QR harus diminta lewat
        // `/qr/{device}` untuk setiap status selain `connected` — endpoint itu
        // juga yang memulai sesi di gateway dan mengembalikan gambar QR.
        $body = $this->request('get', '/status/'.rawurlencode($sessionKey));

        $state = $this->toState($body);

        if ($state->status === SessionState::CONNECTED) {
            return $state;
        }

        $qr = $this->request('get', '/qr/'.rawurlencode($sessionKey));

        return $this->toState(array_merge($body, $qr));
    }

    public function logout(string $sessionKey): void
    {
        $this->request('post', '/disconnect/'.rawurlencode($sessionKey));
    }

    public function sendMessage(string $sessionKey, string $phone, string $message): void
    {
        $payload = [
            'device_id' => $sessionKey,
            'nomor_penerima' => $phone,
            'pesan' => $message,
        ];

        // Gateway membaca kunci dari body (bukan header). Dikirim hanya bila diisi.
        if (filled($this->setting->api_key)) {
            $payload['api_key'] = (string) $this->setting->api_key;
        }

        $this->request('post', '/send', $payload);
    }

    public function health(): array
    {
        return $this->request('get', '/health');
    }

    /**
     * Log inisialisasi sesi dari gateway (diagnostik QR).
     *
     * @return list<string>
     */
    public function logs(string $sessionKey): array
    {
        $body = $this->request('get', '/logs/'.rawurlencode($sessionKey));

        $logs = $body['logs'] ?? [];

        if (! is_array($logs)) {
            return [];
        }

        return array_values(array_map(
            static fn ($line): string => is_string($line) ? $line : json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $logs
        ));
    }

    /**
     * @param  array<string, mixed>  $payload  body (POST) atau query string (GET)
     * @return array<string, mixed>
     *
     * @throws WhatsAppException
     */
    protected function request(string $method, string $path, array $payload = []): array
    {
        $baseUrl = $this->setting->normalizedBaseUrl();

        if ($baseUrl === null) {
            throw WhatsAppException::notConfigured();
        }

        try {
            $client = Http::acceptJson()
                ->asJson()
                ->timeout((int) ($this->setting->timeout ?: 20));

            $response = $client->{$method}($baseUrl.$path, $payload);
        } catch (ConnectionException|Throwable $e) {
            throw WhatsAppException::requestFailed($e->getMessage());
        }

        $body = $response->json();

        // Gateway membalas {"error": "..."} untuk kegagalan (400/500).
        if ($response->failed()) {
            $detail = is_array($body) && isset($body['error'])
                ? (string) $body['error']
                : 'HTTP '.$response->status();

            throw WhatsAppException::requestFailed($detail);
        }

        return is_array($body) ? $body : [];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    protected function toState(array $body): SessionState
    {
        $raw = (string) (
            $body['status']
            ?? $body['state']
            ?? ''
        );

        $qr = $body['qr'] ?? $body['qr_code'] ?? null;

        $phone = $body['phone_number']
            ?? $body['phone']
            ?? $body['number']
            ?? null;

        return new SessionState(
            status: $this->normalizeStatus($raw),
            qr: is_string($qr) && $qr !== '' ? $qr : null,
            phone: is_string($phone) && $phone !== '' ? $phone : null,
            error: isset($body['error']) && is_string($body['error']) ? $body['error'] : null,
            raw: $body,
        );
    }

    /**
     * Petakan status gateway ke status internal aplikasi.
     *
     * `initializing` & `connecting` berarti sesi sedang disiapkan tetapi belum
     * menampilkan QR, sehingga diperlakukan sama seperti menunggu scan.
     */
    protected function normalizeStatus(string $raw): string
    {
        $value = Str::lower(trim($raw));

        return match (true) {
            in_array($value, ['connected', 'ready', 'open', 'islogged', 'authenticated'], true) => SessionState::CONNECTED,
            in_array($value, ['pending', 'qr', 'qrcode', 'waiting_qr', 'waitingqr', 'scan', 'initializing', 'connecting'], true) => SessionState::WAITING_QR,
            in_array($value, ['error', 'failed', 'failure'], true) => SessionState::ERROR,
            default => SessionState::DISCONNECTED,
        };
    }
}
