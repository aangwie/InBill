<?php

namespace App\Services\Maintenance;

use App\Models\GitHubSetting;

/**
 * Menarik kode terbaru dari GitHub ke direktori aplikasi (hosting).
 *
 * Alur sengaja memakai `fetch` + `merge --ff-only` (bukan `reset --hard`)
 * agar perubahan lokal di hosting tidak hilang tanpa peringatan: bila ada
 * konflik, perintah berhenti dan pesannya ditampilkan di terminal.
 *
 * Token tidak pernah ditulis ke `.git/config` — hanya dipakai pada satu
 * perintah `fetch` dan disensor dari keluaran (lihat ProcessRunner).
 */
class GitHubPuller
{
    public function __construct(protected ProcessRunner $process) {}

    /**
     * Jalankan proses pull lengkap.
     */
    public function pull(GitHubSetting $setting): CommandResult
    {
        if (! $setting->isConfigured()) {
            return CommandResult::failure([
                'Token GitHub belum diisi atau formatnya salah (github_pat_...).',
            ], 0);
        }

        $url = $setting->authenticatedUrl();
        $branch = $setting->branchName();

        if ($url === null) {
            return CommandResult::failure([
                'Repositori belum diisi dengan format "owner/repo" (mis. aangwie/InBill).',
            ], 0);
        }

        $this->process->redact((string) $setting->token);

        $git = ['git', '-c', 'core.quotepath=false'];
        $results = [];

        // 1. Pastikan git tersedia.
        $version = $this->process->run(['git', '--version']);

        if (! $version->isSuccessful()) {
            return CommandResult::combine([$version, CommandResult::failure([
                'Git tidak tersedia di server ini. Hubungi penyedia hosting.',
            ], 0)]);
        }

        $results[] = $version;

        // 2. Pastikan direktori aplikasi adalah repositori git.
        $isRepo = $this->process->run(['git', 'rev-parse', '--is-inside-work-tree']);

        if (! $isRepo->isSuccessful()) {
            return CommandResult::combine([$version, $isRepo, CommandResult::failure([
                'Direktori aplikasi bukan repositori git. Clone repositori terlebih dahulu di hosting.',
            ], 0)]);
        }

        $results[] = $isRepo;

        // 3. Catat posisi commit sebelum pull (untuk ringkasan perubahan).
        $results[] = $this->process->run(['git', 'rev-parse', '--short', 'HEAD']);

        // 4. Ambil commit terbaru dari GitHub.
        $fetch = $this->process->run(array_merge($git, ['fetch', '--prune', $url, $branch]));
        $results[] = $fetch;

        if (! $fetch->isSuccessful()) {
            return CommandResult::combine($results);
        }

        // 5. Fast-forward ke commit yang baru diambil.
        $results[] = $this->process->run(array_merge($git, ['merge', '--ff-only', 'FETCH_HEAD']));

        // 6. Ringkasan commit terakhir.
        $results[] = $this->process->run(array_merge($git, [
            'log', '-1', '--pretty=format:%h %s (%an, %ar)',
        ]));

        return CommandResult::combine($results);
    }
}
