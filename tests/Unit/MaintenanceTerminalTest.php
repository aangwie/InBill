<?php

namespace Tests\Unit;

use App\Models\MaintenanceLog;
use App\Services\Maintenance\CommandResult;
use App\Services\Maintenance\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * Panel terminal menu Pemeliharaan: pewarnaan baris, penyensoran token, dan
 * penggabungan keluaran beberapa perintah.
 */
class MaintenanceTerminalTest extends TestCase
{
    public function test_command_lines_are_highlighted(): void
    {
        $this->assertSame('text-amber-300 font-semibold', MaintenanceLog::lineClass('$ php artisan migrate --force'));
        $this->assertSame('text-slate-500', MaintenanceLog::lineClass('   '));
        $this->assertSame('text-slate-200', MaintenanceLog::lineClass('Migrating: 2026_12_13_000001_create_github_settings_table'));
    }

    public function test_failure_lines_are_red(): void
    {
        foreach ([
            'error: Your local changes would be overwritten',
            'Perintah gagal: boom',
            'fatal: not a git repository',
            'Tidak dapat menjalankan perintah: git',
            'SQLSTATE: Access denied',
        ] as $line) {
            $this->assertSame('text-rose-300', MaintenanceLog::lineClass($line), $line);
        }
    }

    public function test_success_lines_are_green(): void
    {
        foreach ([
            'INFO  Nothing to migrate.',
            'DONE  Migrated',
            'Configuration cache cleared successfully.',
            'Pull berhasil dijalankan.',
        ] as $line) {
            $this->assertSame('text-emerald-300', MaintenanceLog::lineClass($line), $line);
        }
    }

    public function test_terminal_lines_pair_text_with_class(): void
    {
        $log = new MaintenanceLog([
            'action' => MaintenanceLog::ACTION_MIGRATE,
            'command' => 'php artisan migrate --force',
            'status' => MaintenanceLog::STATUS_SUCCESS,
            'output' => "$ php artisan migrate --force\nINFO  Nothing to migrate.",
        ]);

        $lines = $log->terminalLines();

        $this->assertCount(2, $lines);
        $this->assertSame('$ php artisan migrate --force', $lines[0]['text']);
        $this->assertSame('text-amber-300 font-semibold', $lines[0]['class']);
        $this->assertSame('text-emerald-300', $lines[1]['class']);
    }

    public function test_combine_keeps_the_first_failure_exit_code(): void
    {
        $combined = CommandResult::combine([
            CommandResult::success(['satu'], 10),
            CommandResult::failure(['dua'], 20, 7),
            CommandResult::success(['tiga'], 30),
        ]);

        $this->assertFalse($combined->isSuccessful());
        $this->assertSame(7, $combined->exitCode);
        $this->assertSame(60, $combined->durationMs);
        $this->assertStringContainsString("satu\n\ndua\n\ntiga", $combined->output());
    }

    /**
     * Token GitHub yang muncul pada keluaran perintah harus disensor.
     */
    public function test_process_output_redacts_github_tokens(): void
    {
        $token = 'github_pat_'.str_repeat('z', 22);

        $runner = (new ProcessRunner)->redact($token);

        $result = $runner->run([
            PHP_BINARY,
            '-r',
            'echo "token='.$token.'";',
        ], sys_get_temp_dir(), 30);

        $this->assertTrue($result->isSuccessful());
        $this->assertStringNotContainsString($token, $result->output());
        $this->assertStringContainsString('token=••••••••', $result->output());
    }

    public function test_process_output_masks_any_github_pat_pattern(): void
    {
        $runner = new ProcessRunner;

        // Tidak didaftarkan lewat redact(), tetapi tetap disensor oleh pola.
        $result = $runner->run([
            PHP_BINARY,
            '-r',
            'echo "github_pat_abcdefghijklmnopqrstuvwxyz1234";',
        ], sys_get_temp_dir(), 30);

        $this->assertStringContainsString('github_pat_••••••••', $result->output());
        $this->assertStringNotContainsString('abcdefghijklmnopqrstuvwxyz1234', $result->output());
    }

    public function test_process_runner_reports_a_missing_binary_without_throwing(): void
    {
        $result = (new ProcessRunner)->run(['perintah-yang-tidak-ada-xyz'], sys_get_temp_dir(), 5);

        $this->assertFalse($result->isSuccessful());
        $this->assertStringContainsString('perintah-yang-tidak-ada-xyz', $result->output());
    }
}
