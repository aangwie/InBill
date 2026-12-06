<?php

namespace App\Services\Maintenance;

/**
 * Hasil satu perintah pemeliharaan (artisan maupun proses eksternal).
 */
final class CommandResult
{
    /**
     * @param  list<string>  $lines  keluaran terminal per baris
     */
    public function __construct(
        public readonly int $exitCode,
        public readonly array $lines,
        public readonly int $durationMs,
    ) {}

    public static function success(array $lines, int $durationMs): self
    {
        return new self(0, array_values($lines), $durationMs);
    }

    public static function failure(array $lines, int $durationMs, int $exitCode = 1): self
    {
        return new self($exitCode === 0 ? 1 : $exitCode, array_values($lines), $durationMs);
    }

    public function isSuccessful(): bool
    {
        return $this->exitCode === 0;
    }

    public function output(): string
    {
        return implode("\n", $this->lines);
    }

    /**
     * Gabungkan beberapa hasil menjadi satu blok keluaran.
     *
     * Dipakai saat satu tombol menjalankan beberapa perintah berurutan
     * (mis. clear cache + clear config).
     *
     * @param  list<self>  $results
     */
    public static function combine(array $results): self
    {
        $lines = [];
        $duration = 0;
        $exitCode = 0;

        foreach ($results as $index => $result) {
            if ($index > 0) {
                $lines[] = '';
            }

            $lines = array_merge($lines, $result->lines);
            $duration += $result->durationMs;

            if (! $result->isSuccessful() && $exitCode === 0) {
                $exitCode = $result->exitCode;
            }
        }

        return new self($exitCode, $lines, $duration);
    }
}
