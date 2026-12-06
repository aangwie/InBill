<?php

namespace Tests\Support;

use App\Services\WhatsApp\SessionState;
use App\Services\WhatsApp\WhatsAppException;
use App\Services\WhatsApp\WhatsAppGateway;

/**
 * Gateway WhatsApp palsu: mencatat pesan terkirim dan mengembalikan status
 * sesi yang disiapkan pengujian, tanpa panggilan HTTP keluar.
 */
class FakeWhatsAppGateway implements WhatsAppGateway
{
    /**
     * Pesan yang dikirim (untuk asersi).
     *
     * @var list<array{session: string, phone: string, message: string}>
     */
    public array $messages = [];

    /**
     * Session key yang diminta untuk memulai sesi.
     *
     * @var list<string>
     */
    public array $started = [];

    /**
     * Session key yang diputus.
     *
     * @var list<string>
     */
    public array $loggedOut = [];

    /**
     * Session key yang diminta dengan `force` (hapus sesi lalu QR baru).
     *
     * @var list<string>
     */
    public array $forced = [];

    public SessionState $state;

    public ?string $failWith = null;

    /**
     * Respons GET /health yang dikembalikan gateway palsu.
     *
     * @var array<string, mixed>
     */
    public array $health = [
        'status' => 'ok',
        'engine' => 'Baileys',
        'activeSessions' => 0,
        'dns' => 'Connected',
    ];

    /**
     * Respons GET /logs/{device} (diagnostik QR).
     *
     * @var list<string>
     */
    public array $logs = [];

    public function __construct(?SessionState $state = null)
    {
        $this->state = $state ?? new SessionState(SessionState::DISCONNECTED);
    }

    public static function connected(string $phone = '628123456789'): self
    {
        return new self(new SessionState(SessionState::CONNECTED, phone: $phone));
    }

    public static function waitingQr(string $qr = 'qr-payload-demo'): self
    {
        return new self(new SessionState(SessionState::WAITING_QR, qr: $qr));
    }

    public function startSession(string $sessionKey, bool $force = false): SessionState
    {
        $this->guard();

        $this->started[] = $sessionKey;

        if ($force) {
            $this->forced[] = $sessionKey;
        }

        return $this->state;
    }

    public function sessionState(string $sessionKey): SessionState
    {
        $this->guard();

        return $this->state;
    }

    public function logout(string $sessionKey): void
    {
        $this->loggedOut[] = $sessionKey;

        $this->state = new SessionState(SessionState::DISCONNECTED);
    }

    public function sendMessage(string $sessionKey, string $phone, string $message): void
    {
        $this->guard();

        $this->messages[] = [
            'session' => $sessionKey,
            'phone' => $phone,
            'message' => $message,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        $this->guard();

        return $this->health;
    }

    /**
     * Log gateway yang dikembalikan (diagnostik).
     *
     * @return list<string>
     */
    public function logs(string $sessionKey): array
    {
        $this->guard();

        return $this->logs;
    }

    /**
     * Nomor tujuan pesan terakhir (null bila belum ada).
     */
    public function lastPhone(): ?string
    {
        $last = end($this->messages);

        return $last === false ? null : $last['phone'];
    }

    /**
     * Isi pesan terakhir (null bila belum ada).
     */
    public function lastMessage(): ?string
    {
        $last = end($this->messages);

        return $last === false ? null : $last['message'];
    }

    protected function guard(): void
    {
        if ($this->failWith !== null) {
            throw WhatsAppException::requestFailed($this->failWith);
        }
    }
}
