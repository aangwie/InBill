<?php

namespace App\Services\Maintenance;

use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Penjalan perintah `php artisan` dari dalam aplikasi.
 *
 * Memakai `Artisan::call()` (bukan shell) sehingga aman di shared hosting
 * yang mematikan `exec()`/`shell_exec()`. Seluruh keluaran perintah
 * dikembalikan untuk ditampilkan pada panel terminal.
 */
class ArtisanRunner
{
    /**
     * Jalankan satu perintah artisan.
     *
     * @param  array<string, mixed>  $parameters  mis. ['--force' => true]
     */
    public function run(string $command, array $parameters = []): CommandResult
    {
        $started = microtime(true);

        $display = trim('php artisan '.$command.' '.$this->renderParameters($parameters));

        try {
            $exitCode = Artisan::call($command, $parameters);
            $output = trim((string) Artisan::output());
        } catch (Throwable $e) {
            return CommandResult::failure(
                ['$ '.$display, 'Perintah gagal: '.$e->getMessage()],
                $this->elapsed($started),
            );
        }

        $lines = $output === '' ? [] : explode("\n", str_replace("\r\n", "\n", $output));

        return new CommandResult(
            (int) $exitCode,
            array_merge(['$ '.$display], $lines),
            $this->elapsed($started),
        );
    }

    /**
     * Jalankan beberapa perintah berurutan lalu gabungkan keluarannya.
     *
     * @param  list<array{0: string, 1?: array<string, mixed>}>  $commands
     */
    public function runMany(array $commands): CommandResult
    {
        $results = [];

        foreach ($commands as $entry) {
            $results[] = $this->run($entry[0], $entry[1] ?? []);
        }

        return CommandResult::combine($results);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    protected function renderParameters(array $parameters): string
    {
        $parts = [];

        foreach ($parameters as $key => $value) {
            if (is_string($key)) {
                $parts[] = $value === true ? $key : $key.'='.$value;

                continue;
            }

            $parts[] = (string) $value;
        }

        return implode(' ', $parts);
    }

    protected function elapsed(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }
}
