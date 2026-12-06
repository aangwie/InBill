<?php

namespace App\Services\Maintenance;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Penjalan perintah eksternal (mis. `git`) untuk menu Pemeliharaan.
 *
 * Semua perintah dikirim sebagai **array argumen** (tanpa shell) sehingga
 * tidak ada risiko injeksi perintah dari input pengguna. Nilai sensitif
 * (token GitHub) disaring dari keluaran sebelum ditampilkan/disimpan.
 */
class ProcessRunner
{
    /** Batas waktu satu perintah (detik). */
    public const TIMEOUT = 180;

    /**
     * Nilai rahasia yang harus disensor pada keluaran.
     *
     * @var list<string>
     */
    protected array $secrets = [];

    /**
     * Daftarkan nilai rahasia yang tidak boleh muncul di terminal/log.
     */
    public function redact(string ...$secrets): self
    {
        foreach ($secrets as $secret) {
            $secret = trim($secret);

            if ($secret !== '') {
                $this->secrets[] = $secret;
            }
        }

        return $this;
    }

    /**
     * Jalankan perintah pada direktori aplikasi.
     *
     * @param  list<string>  $command
     */
    public function run(array $command, ?string $cwd = null, ?int $timeout = null): CommandResult
    {
        $started = microtime(true);

        $process = new Process(
            $command,
            $cwd ?? base_path(),
            null,
            null,
            (float) ($timeout ?? self::TIMEOUT),
        );

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            return CommandResult::failure(
                $this->lines(['$ '.implode(' ', $command), 'Perintah melebihi batas waktu '.($timeout ?? self::TIMEOUT).' detik.']),
                $this->elapsed($started),
            );
        } catch (Throwable $e) {
            return CommandResult::failure(
                $this->lines(['$ '.implode(' ', $command), 'Tidak dapat menjalankan perintah: '.$e->getMessage()]),
                $this->elapsed($started),
            );
        }

        $raw = trim($process->getOutput()."\n".$process->getErrorOutput());

        $lines = $raw === '' ? [] : explode("\n", str_replace("\r\n", "\n", $raw));

        return new CommandResult(
            $process->getExitCode() ?? 1,
            $this->lines(array_merge(['$ '.implode(' ', $command)], $lines)),
            $this->elapsed($started),
        );
    }

    /**
     * Sensor nilai rahasia pada setiap baris keluaran.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    protected function lines(array $lines): array
    {
        foreach ($this->secrets as $secret) {
            $lines = array_map(
                fn (string $line): string => str_replace($secret, '••••••••', $line),
                $lines,
            );
        }

        // Jaga-jaga: token GitHub yang lolos dengan bentuk lain.
        return array_map(
            fn (string $line): string => preg_replace(
                '/github_pat_[A-Za-z0-9_]{10,}/',
                'github_pat_••••••••',
                $line,
            ) ?? $line,
            $lines,
        );
    }

    protected function elapsed(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
