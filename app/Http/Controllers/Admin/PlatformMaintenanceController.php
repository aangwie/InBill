<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GitHubTokenRequest;
use App\Models\GitHubSetting;
use App\Models\MaintenanceLog;
use App\Services\Maintenance\ArtisanRunner;
use App\Services\Maintenance\CommandResult;
use App\Services\Maintenance\GitHubPuller;
use App\Services\Maintenance\ProcessRunner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;

/**
 * Menu Pemeliharaan PLATFORM (khusus Super Admin).
 *
 * Menyediakan:
 *  - penyimpanan token GitHub (github_pat_...) untuk menarik kode ke hosting;
 *  - tombol `php artisan migrate --force`;
 *  - tombol pembersihan cache & config;
 *  - tombol pembuatan symlink `public/storage`;
 *  - panel terminal berisi seluruh keluaran perintah.
 *
 * Seluruh aksi memakai `Artisan::call()` / proses tanpa shell sehingga aman
 * di shared hosting yang mematikan `exec()`.
 */
class PlatformMaintenanceController extends Controller
{
    /** Jumlah riwayat yang ditampilkan pada daftar. */
    protected const HISTORY_LIMIT = 12;

    public function index(Request $request, ProcessRunner $process): View
    {
        $setting = GitHubSetting::singleton();

        $logs = MaintenanceLog::query()
            ->with('user')
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get();

        // Panel terminal menampilkan log yang dipilih, atau yang terbaru.
        $activeLog = $request->filled('log')
            ? $logs->firstWhere('id', (int) $request->query('log'))
            : $logs->first();

        return view('admin.settings.maintenance', [
            'setting' => $setting,
            'logs' => $logs,
            'activeLog' => $activeLog,
            'storageLink' => $this->storageLinkStatus(),
            'environment' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'environment' => app()->environment(),
                'base_path' => base_path(),
                'git' => $this->gitVersion($process),
            ],
        ]);
    }

    /**
     * Simpan token GitHub (dan repositori/branch).
     */
    public function updateToken(GitHubTokenRequest $request): RedirectResponse
    {
        $setting = GitHubSetting::singleton();
        $data = $request->validated();

        $token = trim((string) ($data['token'] ?? ''));

        // Token kosong = pertahankan token lama, kecuali memang belum pernah diisi.
        if ($token === '' && ! $setting->isConfigured()) {
            return back()->withInput()->withErrors([
                'token' => 'Token GitHub wajib diisi pada penyimpanan pertama (format github_pat_...).',
            ]);
        }

        if ($token !== '') {
            $setting->token = $token;
        }

        $setting->forceFill([
            'repository' => trim((string) $data['repository']),
            'branch' => trim((string) $data['branch']),
            'updated_by' => $request->user()?->getKey(),
        ])->save();

        return back()->with('status', 'Kredensial GitHub disimpan. Token tidak akan ditampilkan lagi.');
    }

    /**
     * Hapus token tersimpan.
     */
    public function forgetToken(): RedirectResponse
    {
        $setting = GitHubSetting::singleton();

        $setting->forceFill([
            'token' => null,
            'last_pull_status' => null,
            'last_pull_message' => null,
            'last_pulled_at' => null,
        ])->save();

        return back()->with('status', 'Token GitHub dihapus.');
    }

    /**
     * Tarik kode terbaru dari GitHub ke hosting.
     */
    public function pull(GitHubPuller $puller, Request $request): RedirectResponse
    {
        $setting = GitHubSetting::singleton();

        $result = $puller->pull($setting);

        $setting->forceFill([
            'last_pulled_at' => now(),
            'last_pull_status' => $result->isSuccessful()
                ? MaintenanceLog::STATUS_SUCCESS
                : MaintenanceLog::STATUS_FAILED,
            'last_pull_message' => $result->isSuccessful()
                ? $this->lastMeaningfulLine($result)
                : 'Pull gagal — lihat keluaran terminal.',
        ])->save();

        return $this->record(
            MaintenanceLog::ACTION_PULL,
            'git fetch + merge --ff-only ('.$setting->branchName().')',
            $result,
            $request,
        );
    }

    /**
     * Jalankan `php artisan migrate --force`.
     */
    public function migrate(ArtisanRunner $artisan, Request $request): RedirectResponse
    {
        return $this->record(
            MaintenanceLog::ACTION_MIGRATE,
            'php artisan migrate --force',
            $artisan->run('migrate', ['--force' => true]),
            $request,
        );
    }

    /**
     * Bersihkan cache, config, route, dan view.
     */
    public function cache(ArtisanRunner $artisan, Request $request): RedirectResponse
    {
        return $this->record(
            MaintenanceLog::ACTION_CACHE,
            'php artisan optimize:clear && config:clear && cache:clear',
            $artisan->runMany([
                ['optimize:clear'],
                ['config:clear'],
                ['cache:clear'],
            ]),
            $request,
        );
    }

    /**
     * Buat symlink `public/storage` → `storage/app/public`.
     */
    public function symlink(ArtisanRunner $artisan, Request $request): RedirectResponse
    {
        $first = $artisan->run('storage:link');

        // Laravel tetap mengembalikan exit code 0 saat tautan sudah ada,
        // sehingga teks keluarannya yang dipakai sebagai penanda.
        $needsForce = ! $first->isSuccessful()
            || str_contains($first->output(), 'already exists');

        $result = $needsForce
            ? CommandResult::combine([$first, $artisan->run('storage:link', ['--force' => true])])
            : $first;

        return $this->record(
            MaintenanceLog::ACTION_SYMLINK,
            'php artisan storage:link',
            $result,
            $request,
        );
    }

    /**
     * Simpan hasil eksekusi lalu kembali ke halaman dengan panel terminal aktif.
     */
    protected function record(string $action, string $command, CommandResult $result, Request $request): RedirectResponse
    {
        $log = MaintenanceLog::query()->create([
            'action' => $action,
            'command' => $command,
            'status' => $result->isSuccessful()
                ? MaintenanceLog::STATUS_SUCCESS
                : MaintenanceLog::STATUS_FAILED,
            'output' => $result->output(),
            'duration_ms' => $result->durationMs,
            'user_id' => $request->user()?->getKey(),
        ]);

        $label = MaintenanceLog::ACTIONS[$action] ?? $action;

        return redirect()
            ->route('admin.settings.maintenance.index', ['log' => $log->getKey()])
            ->with(
                $result->isSuccessful() ? 'status' : 'maintenance_error',
                $result->isSuccessful()
                    ? $label.' berhasil dijalankan.'
                    : $label.' gagal dijalankan. Periksa keluaran terminal di bawah.',
            );
    }

    /**
     * Baris terakhir yang berisi informasi (untuk ringkasan status pull).
     */
    protected function lastMeaningfulLine(CommandResult $result): string
    {
        foreach (array_reverse($result->lines) as $line) {
            $line = trim($line);

            if ($line !== '' && ! str_starts_with($line, '$')) {
                return mb_substr($line, 0, 250);
            }
        }

        return 'Selesai.';
    }

    /**
     * Status symlink `public/storage`.
     *
     * @return array{path: string, target: string, exists: bool, linked: bool}
     */
    protected function storageLinkStatus(): array
    {
        $path = public_path('storage');
        $target = storage_path('app/public');

        return [
            'path' => $path,
            'target' => $target,
            'exists' => File::exists($path),
            'linked' => is_link($path),
        ];
    }

    /**
     * Versi git pada server (null bila tidak tersedia).
     */
    protected function gitVersion(ProcessRunner $process): ?string
    {
        $result = $process->run(['git', '--version'], base_path(), 10);

        if (! $result->isSuccessful()) {
            return null;
        }

        return trim((string) str_replace('$ git --version', '', $result->output())) ?: null;
    }
}
