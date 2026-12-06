<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kredensial GitHub milik PLATFORM (Super Admin).
 *
 * Dipakai halaman Pemeliharaan untuk menarik (pull) kode terbaru dari GitHub
 * langsung ke hosting. Token berupa Personal Access Token berformat
 * `github_pat_xxxxxxxxxxxxxxxxxxxxxx`, disimpan **terenkripsi** dan tidak
 * pernah ikut terserialisasi.
 */
class GitHubSetting extends Model
{
    /** Awalan token GitHub fine-grained yang diterima. */
    public const TOKEN_PREFIX = 'github_pat_';

    /**
     * Eloquent akan menebak `git_hub_settings`; nama tabel sengaja ditulis
     * eksplisit agar konsisten dengan migrasi.
     */
    protected $table = 'github_settings';

    protected $fillable = [
        'token',
        'repository',
        'branch',
        'updated_by',
        'last_pulled_at',
        'last_pull_status',
        'last_pull_message',
    ];

    protected $hidden = [
        'token',
    ];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'last_pulled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Baris tunggal pengaturan (dibuat otomatis bila belum ada).
     */
    public static function singleton(): self
    {
        return static::query()->firstOrCreate([], [
            'branch' => 'main',
        ]);
    }

    /**
     * Token sudah diisi dan formatnya sesuai?
     */
    public function isConfigured(): bool
    {
        return self::isValidToken((string) $this->token);
    }

    /**
     * Format token yang diterima: `github_pat_` + minimal 20 karakter.
     */
    public static function isValidToken(?string $token): bool
    {
        return preg_match('/^'.self::TOKEN_PREFIX.'[A-Za-z0-9_]{20,}$/', (string) $token) === 1;
    }

    /**
     * Label aman untuk UI (hanya 4 karakter terakhir).
     */
    public function maskedToken(): ?string
    {
        $value = (string) ($this->token ?? '');

        if ($value === '') {
            return null;
        }

        return self::TOKEN_PREFIX.str_repeat('•', 8).substr($value, -4);
    }

    public function statusLabel(): string
    {
        if (! $this->isConfigured()) {
            return 'Belum dikonfigurasi';
        }

        return $this->last_pull_status === 'success' ? 'Siap dipakai' : 'Token tersimpan';
    }

    /**
     * Repositori `owner/repo` yang valid.
     */
    public function repositoryName(): ?string
    {
        $value = trim((string) $this->repository);

        return preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $value) === 1 ? $value : null;
    }

    /**
     * Nama branch yang valid (dipakai pada perintah git).
     */
    public function branchName(): string
    {
        $value = trim((string) $this->branch);

        return preg_match('/^[A-Za-z0-9._\/-]+$/', $value) === 1 ? $value : 'main';
    }

    /**
     * URL clone ber-token untuk git fetch (tidak pernah disimpan).
     */
    public function authenticatedUrl(): ?string
    {
        $repository = $this->repositoryName();

        if ($repository === null || ! $this->isConfigured()) {
            return null;
        }

        return 'https://x-access-token:'.$this->token.'@github.com/'.$repository.'.git';
    }
}
