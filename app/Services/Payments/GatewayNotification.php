<?php

namespace App\Services\Payments;

use Illuminate\Support\Carbon;

/**
 * Notifikasi webhook yang sudah diverifikasi & dinormalisasi.
 */
final class GatewayNotification
{
    public const STATUS_PAID = 'paid';

    public const STATUS_PENDING = 'pending';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REFUNDED = 'refunded';

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $externalId,
        public readonly string $status,
        public readonly ?float $amount = null,
        public readonly ?Carbon $paidAt = null,
        public readonly ?string $reference = null,
        public readonly array $raw = [],
    ) {}

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }
}
