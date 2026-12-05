<?php

namespace App\Services\MikroTik;

/**
 * Ringkasan hasil eksekusi impor pelanggan.
 */
final class ImportResult
{
    /**
     * @param  list<string>  $messages
     */
    public function __construct(
        public readonly int $created = 0,
        public readonly int $skipped = 0,
        public readonly int $failed = 0,
        public readonly array $messages = [],
    ) {}

    public function summary(): string
    {
        $parts = [];

        if ($this->created > 0) {
            $parts[] = $this->created.' pelanggan baru diimpor';
        }

        if ($this->skipped > 0) {
            $parts[] = $this->skipped.' dilewati karena nomor internet sudah terdaftar';
        }

        if ($this->failed > 0) {
            $parts[] = $this->failed.' gagal disimpan';
        }

        if ($parts === []) {
            return 'Tidak ada pelanggan yang diimpor.';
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
            'summary' => $this->summary(),
            'messages' => $this->messages,
        ];
    }
}
