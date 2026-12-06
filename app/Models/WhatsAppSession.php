<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\WhatsAppSessionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Perangkat WhatsApp milik satu mitra (dipakai admin mitra tersebut).
 *
 * `session_key` adalah **`device_id`** pada gateway Baileys
 * (`gateway.billnesia.com`), sehingga sesi antar mitra terpisah: perangkat
 * mitra A yang sudah terhubung tidak membuat mitra B ikut terhubung, dan
 * pesan pelanggan mitra A selalu keluar dari nomor mitra A.
 */
class WhatsAppSession extends Model
{
    /** @use HasFactory<WhatsAppSessionFactory> */
    use BelongsToTenant, HasFactory;

    public const STATUS_DISCONNECTED = 'disconnected';

    public const STATUS_WAITING_QR = 'waiting_qr';

    public const STATUS_CONNECTED = 'connected';

    public const STATUS_ERROR = 'error';

    /**
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_DISCONNECTED => 'Belum terhubung',
        self::STATUS_WAITING_QR => 'Menunggu scan QR',
        self::STATUS_CONNECTED => 'Terhubung',
        self::STATUS_ERROR => 'Gangguan',
    ];

    /**
     * Template bawaan notifikasi (dapat diubah admin).
     */
    public const DEFAULT_PAID_TEMPLATE = 'Halo {nama}, pembayaran tagihan internet {periode} sebesar {nominal} sudah kami terima. Terima kasih. - {mitra}';

    public const DEFAULT_UNPAID_TEMPLATE = 'Halo {nama}, tagihan internet {periode} sebesar {nominal} belum kami terima. Mohon melakukan pembayaran sebelum {jatuh_tempo}. Terima kasih. - {mitra}';

    /**
     * Eloquent akan menebak `whats_app_sessions`; nama tabel sengaja ditulis
     * eksplisit agar konsisten dengan migrasi.
     */
    protected $table = 'whatsapp_sessions';

    protected $fillable = [
        'tenant_id',
        'session_key',
        'status',
        'qr_string',
        'qr_expires_at',
        'phone_number',
        'connected_at',
        'last_checked_at',
        'last_error',
        'notify_on_paid',
        'notify_on_unpaid',
        'paid_template',
        'unpaid_template',
    ];

    protected function casts(): array
    {
        return [
            'qr_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'notify_on_paid' => 'boolean',
            'notify_on_unpaid' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $session): void {
            if (blank($session->session_key)) {
                $session->session_key = 'mitra-'.$session->tenant_id;
            }

            $session->paid_template ??= self::DEFAULT_PAID_TEMPLATE;
            $session->unpaid_template ??= self::DEFAULT_UNPAID_TEMPLATE;
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, $this->getTenantColumnName());
    }

    public function scopeConnected(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CONNECTED);
    }

    public function isConnected(): bool
    {
        return $this->status === self::STATUS_CONNECTED;
    }

    public function isWaitingQr(): bool
    {
        return $this->status === self::STATUS_WAITING_QR;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? Str::headline((string) $this->status);
    }

    /**
     * Label status yang memperhitungkan QR kedaluwarsa.
     */
    public function effectiveStatusLabel(): string
    {
        if ($this->isWaitingQr() && $this->qrIsExpired()) {
            return 'QR kedaluwarsa';
        }

        return $this->statusLabel();
    }

    public function qrIsExpired(): bool
    {
        return $this->qr_expires_at !== null && $this->qr_expires_at->isPast();
    }

    /**
     * QR hanya ditampilkan bila masih menunggu scan dan belum kedaluwarsa.
     */
    public function activeQr(): ?string
    {
        if (! $this->isWaitingQr() || $this->qrIsExpired()) {
            return null;
        }

        return $this->qr_string;
    }

    /**
     * Gateway Baileys mengirim QR sebagai data URL PNG, bukan string payload.
     *
     * Halaman menampilkannya sebagai <img>; payload mentah (bila ada gateway
     * lain) tetap didukung dengan menggambarnya di <canvas>.
     */
    public function qrIsImage(): bool
    {
        return is_string($this->qr_string) && str_starts_with($this->qr_string, 'data:image');
    }

    public function statusClass(): string
    {
        return match ($this->status) {
            self::STATUS_CONNECTED => 'badge-success',
            self::STATUS_WAITING_QR => 'badge-warning',
            self::STATUS_ERROR => 'badge-danger',
            default => 'badge-neutral',
        };
    }

    public function paidTemplate(): string
    {
        return $this->paid_template ?: self::DEFAULT_PAID_TEMPLATE;
    }

    public function unpaidTemplate(): string
    {
        return $this->unpaid_template ?: self::DEFAULT_UNPAID_TEMPLATE;
    }

    /**
     * Ambil (atau buat) sesi WhatsApp untuk sebuah mitra.
     */
    public static function forTenant(int $tenantId): self
    {
        return static::query()->firstOrCreate(
            ['tenant_id' => $tenantId],
            ['session_key' => 'mitra-'.$tenantId, 'status' => self::STATUS_DISCONNECTED]
        );
    }
}
