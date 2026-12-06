<?php

namespace Tests\Support;

use App\Services\Maintenance\CommandResult;
use App\Services\Maintenance\ProcessRunner;

/**
 * ProcessRunner palsu: mengembalikan hasil yang sudah disiapkan pengujian
 * sehingga alur pull GitHub dapat diuji tanpa memanggil `git` sungguhan.
 */
class FakeProcessRunner extends ProcessRunner
{
    /**
     * Hasil yang akan dikembalikan berurutan.
     *
     * @var list<CommandResult>
     */
    protected array $queue = [];

    /**
     * Perintah yang diminta (untuk asersi).
     *
     * @var list<list<string>>
     */
    public array $calls = [];

    /**
     * @param  list<CommandResult>  $results
     */
    public function queue(array $results): self
    {
        $this->queue = $results;

        return $this;
    }

    /**
     * @param  list<string>  $command
     */
    public function run(array $command, ?string $cwd = null, ?int $timeout = null): CommandResult
    {
        $this->calls[] = $command;

        $result = array_shift($this->queue) ?? CommandResult::success(['ok'], 1);

        // Tiru ProcessRunner asli: baris pertama adalah perintah yang dijalankan.
        return new CommandResult(
            $result->exitCode,
            array_merge(['$ '.implode(' ', $command)], $result->lines),
            $result->durationMs,
        );
    }
}
