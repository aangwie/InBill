<?php

namespace App\Services\WhatsApp;

/**
 * Hasil pembacaan status sesi dari gateway.
 */
final class SessionState
{
    public const CONNECTED = 'connected';

    public const WAITING_QR = 'waiting_qr';

    public const DISCONNECTED = 'disconnected';

    public const ERROR = 'error';

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $qr = null,
        public readonly ?string $phone = null,
        public readonly ?string $error = null,
        public readonly array $raw = [],
    ) {}

    public function isConnected(): bool
    {
        return $this->status === self::CONNECTED;
    }
}
