<?php

namespace App\Services\Billing;

/**
 * Ringkasan hasil pembuatan tagihan (satu mitra atau gabungan semua mitra).
 */
final class GenerationResult
{
    /**
     * @param  list<string>  $messages
     */
    public function __construct(
        public readonly int $created = 0,
        public readonly int $skipped = 0,
        public readonly int $failed = 0,
        public readonly float $totalAmount = 0.0,
        public readonly float $arrearsAmount = 0.0,
        public readonly array $messages = [],
    ) {}

    public function merge(self $other): self
    {
        return new self(
            created: $this->created + $other->created,
            skipped: $this->skipped + $other->skipped,
            failed: $this->failed + $other->failed,
            totalAmount: $this->totalAmount + $other->totalAmount,
            arrearsAmount: $this->arrearsAmount + $other->arrearsAmount,
            messages: array_merge($this->messages, $other->messages),
        );
    }

    public function summary(): string
    {
        $parts = [];

        if ($this->created > 0) {
            $parts[] = $this->created.' tagihan dibuat';
        }

        if ($this->skipped > 0) {
            $parts[] = $this->skipped.' dilewati (sudah ada)';
        }

        if ($this->failed > 0) {
            $parts[] = $this->failed.' gagal';
        }

        if ($parts === []) {
            return 'Tidak ada tagihan yang dibuat.';
        }

        return ucfirst(implode(', ', $parts)).'.';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'created' => $this->created,
            'skipped' => $this->skipped,
            'failed' => $this->failed,
            'total_amount' => round($this->totalAmount, 2),
            'arrears_amount' => round($this->arrearsAmount, 2),
            'summary' => $this->summary(),
            'messages' => $this->messages,
        ];
    }
}
