<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu eksekusi pada menu Pemeliharaan beserta keluaran terminalnya.
 */
class MaintenanceLog extends Model
{
    public const ACTION_PULL = 'pull';

    public const ACTION_MIGRATE = 'migrate';

    public const ACTION_CACHE = 'cache';

    public const ACTION_SYMLINK = 'symlink';

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    /**
     * @var array<string, string>
     */
    public const ACTIONS = [
        self::ACTION_PULL => 'Pull dari GitHub',
        self::ACTION_MIGRATE => 'Migrasi database',
        self::ACTION_CACHE => 'Bersihkan cache & config',
        self::ACTION_SYMLINK => 'Buat symlink storage',
    ];

    protected $fillable = [
        'action',
        'command',
        'status',
        'output',
        'duration_ms',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESS;
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }

    public function statusLabel(): string
    {
        return $this->isSuccessful() ? 'Berhasil' : 'Gagal';
    }

    public function statusClass(): string
    {
        return $this->isSuccessful() ? 'badge-success' : 'badge-danger';
    }

    /**
     * Durasi dalam bentuk ringkas (mis. "1,2 dtk").
     */
    public function durationLabel(): string
    {
        if ($this->duration_ms < 1000) {
            return $this->duration_ms.' ms';
        }

        return number_format($this->duration_ms / 1000, 1, ',', '.').' dtk';
    }

    /**
     * Baris keluaran siap ditampilkan pada panel terminal.
     *
     * @return list<string>
     */
    public function outputLines(): array
    {
        $output = trim((string) $this->output);

        return $output === '' ? [] : explode("\n", str_replace("\r\n", "\n", $output));
    }

    /**
     * Baris keluaran beserta kelas warna terminal (monospace berwarna).
     *
     * @return list<array{text: string, class: string}>
     */
    public function terminalLines(): array
    {
        return array_map(
            fn (string $line): array => ['text' => $line, 'class' => self::lineClass($line)],
            $this->outputLines(),
        );
    }

    /**
     * Warna satu baris keluaran:
     *  - perintah (`$ ...`)  → kuning
     *  - pesan gagal         → merah
     *  - pesan berhasil      → hijau
     */
    public static function lineClass(string $line): string
    {
        $trimmed = trim($line);

        if ($trimmed === '') {
            return 'text-slate-500';
        }

        if (str_starts_with($trimmed, '$')) {
            return 'text-amber-300 font-semibold';
        }

        if (preg_match('/\b(error|failed|fatal|gagal|tidak dapat|exception|denied|rejected)\b/i', $trimmed) === 1) {
            return 'text-rose-300';
        }

        if (preg_match('/\b(DONE|INFO|success(?:fully)?|berhasil|connected|nothing to migrate|cleared)\b/i', $trimmed) === 1) {
            return 'text-emerald-300';
        }

        return 'text-slate-200';
    }
}
