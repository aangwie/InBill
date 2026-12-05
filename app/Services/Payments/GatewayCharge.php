<?php

namespace App\Services\Payments;

use Illuminate\Support\Carbon;

/**
 * Hasil pembuatan charge dari payment gateway.
 */
final class GatewayCharge
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $externalId,
        public readonly string $status,
        public readonly ?string $vaNumber = null,
        public readonly ?string $qrString = null,
        public readonly ?string $paymentUrl = null,
        public readonly ?Carbon $expiresAt = null,
        public readonly ?string $reference = null,
        public readonly array $raw = [],
    ) {}
}
