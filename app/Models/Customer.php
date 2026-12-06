<?php

namespace App\Models;

use App\Exceptions\InternetNumberException;
use App\Models\Concerns\BelongsToTenant;
use App\Services\Customers\InternetNumberGenerator;
use App\Support\InternetNumber;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Master data pelanggan internet milik satu mitra.
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    /** Sumber data pada perangkat MikroTik. */
    public const SERVICE_PPP = 'ppp';

    public const SERVICE_HOTSPOT = 'hotspot';

    public const SERVICE_DHCP = 'dhcp';

    /**
     * Label sumber data; dipakai pada checkbox impor, filter, dan badge.
     *
     * @var array<string, string>
     */
    public const SERVICE_TYPES = [
        self::SERVICE_PPP => 'PPP (PPPoE)',
        self::SERVICE_HOTSPOT => 'Hotspot',
        self::SERVICE_DHCP => 'DHCP',
    ];

    /** Endpoint RouterOS untuk setiap sumber data. */
    public const SERVICE_ENDPOINTS = [
        self::SERVICE_PPP => '/ppp/secret/print',
        self::SERVICE_HOTSPOT => '/ip/hotspot/user/print',
        self::SERVICE_DHCP => '/ip/dhcp-server/lease/print',
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_ISOLATED = 'isolated';

    public const STATUS_STOPPED = 'stopped';

    /**
     * @var array<string, string>
     */
    public const STATUSES = [
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_INACTIVE => 'Nonaktif',
        self::STATUS_ISOLATED => 'Terisolir',
        self::STATUS_STOPPED => 'Berhenti',
    ];

    protected $fillable = [
        'tenant_id',
        'router_id',
        'package_id',
        'internet_number',
        'name',
        'whatsapp',
        'package_name',
        'monthly_fee',
        'status',
        'mikrotik_service_type',
        'mikrotik_username',
        'mikrotik_profile',
        'mikrotik_id',
        'ip_address',
        'mac_address',
        'address',
        'notes',
        'installed_at',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'monthly_fee' => 'decimal:2',
            'installed_at' => 'datetime',
            'imported_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        /*
         * Nomor internet = kode mitra (3 digit) + 8 digit urutan.
         *
         * Bila admin tidak mengisi angka, nomor dibangkitkan otomatis dari
         * urutan terakhir mitra. Nomor yang sudah pernah terpakai ditolak
         * (lihat tabel ledger `internet_numbers`).
         */
        static::creating(function (self $customer): void {
            $customer->internet_number = static::issueInternetNumber($customer);
        });

        static::created(function (self $customer): void {
            app(InternetNumberGenerator::class)->register(
                (string) $customer->internet_number,
                (int) $customer->tenant_id,
            );
        });

        /*
         * Nomor lama tetap tercatat di ledger walaupun pelanggan mengganti
         * nomornya, sehingga tidak dapat dipakai ulang.
         */
        static::updated(function (self $customer): void {
            if (! $customer->wasChanged('internet_number')) {
                return;
            }

            app(InternetNumberGenerator::class)->register(
                (string) $customer->internet_number,
                (int) $customer->tenant_id,
            );
        });

        static::saving(function (self $customer): void {
            $customer->internet_number = trim((string) $customer->internet_number);

            if ($customer->mikrotik_username === null || $customer->mikrotik_username === '') {
                $customer->mikrotik_username = $customer->internet_number;
            }

            if ($customer->whatsapp !== null) {
                $customer->whatsapp = static::normalizeWhatsapp($customer->whatsapp);
            }

            /*
             * Sinkronkan harga & nama paket setiap kali paket diterapkan
             * (package_id berubah). Harga paket adalah sumber kebenaran,
             * sehingga tagihan bulanan otomatis memakai harga yang benar.
             * Perubahan manual pada pelanggan yang paketnya tidak berubah
             * tetap dipertahankan.
             */
            if ($customer->isDirty('package_id') && $customer->package_id !== null) {
                $package = Package::query()
                    ->forTenant((int) $customer->tenant_id)
                    ->find($customer->package_id);

                if ($package !== null) {
                    $customer->package_name = $package->name;
                    $customer->monthly_fee = $package->monthly_fee;
                }
            }
        });

        /*
        |----------------------------------------------------------------------
        | Hapus berantai (cascade) saat pelanggan dihapus
        |----------------------------------------------------------------------
        | Data pelanggan adalah induk dari tagihan (termasuk tunggakan) dan
        | riwayat pembayaran. Menghapus pelanggan tanpa membersihkan turunannya
        | akan meninggalkan data yatim yang mengacaukan laporan keuangan, jadi
        | seluruh turunannya dihapus otomatis di sini.
        |
        | Catatan: bila pelanggan di-soft delete, turunannya juga di-soft delete
        | sehingga masih dapat dipulihkan. Bila di-force delete (hapus permanen),
        | turunannya ikut terhapus permanen.
        */
        static::deleting(function (self $customer): void {
            $force = method_exists($customer, 'isForceDeleting') && $customer->isForceDeleting();

            // Pembayaran lebih dulu agar tidak ada referensi ke invoice yang hilang.
            $customer->payments()->get()->each(function (Payment $payment) use ($force): void {
                $force ? $payment->forceDelete() : $payment->delete();
            });

            // Tagihan + tunggakan (tunggakan tersimpan sebagai invoice terbuka).
            $customer->invoices()->get()->each(function (Invoice $invoice) use ($force): void {
                $force ? $invoice->forceDelete() : $invoice->delete();
            });
        });
    }

    /**
     * Terbitkan nomor internet untuk pelanggan baru.
     *
     * Kosong → dibangkitkan otomatis. Terisi → harus 8 digit (urutan) atau
     * 11 digit (lengkap dengan kode mitra) dan belum pernah dipakai.
     *
     * @throws InternetNumberException
     */
    protected static function issueInternetNumber(self $customer): string
    {
        $tenant = Tenant::query()->find($customer->tenant_id);

        if ($tenant === null) {
            throw InternetNumberException::invalidTenantCode('-');
        }

        $generator = app(InternetNumberGenerator::class);

        return $generator->resolveOrGenerate($tenant, $customer->internet_number);
    }

    /**
     * Nomor internet dalam format tampilan (mis. `001 00000042`).
     */
    public function internetNumberLabel(): string
    {
        return InternetNumber::pretty($this->internet_number);
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, $this->getTenantColumnName());
    }

    /**
     * @return BelongsTo<Router, $this>
     */
    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    /**
     * Paket internet yang dipakai pelanggan.
     *
     * @return BelongsTo<Package, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /**
     * Terapkan paket internet: menyalin nama & harga paket ke pelanggan.
     */
    public function applyPackage(Package $package, bool $save = true): self
    {
        $this->package_id = $package->getKey();
        $this->package_name = $package->name;
        $this->monthly_fee = $package->monthly_fee;

        if ($save) {
            $this->save();
        }

        return $this;
    }

    /**
     * Seluruh tagihan pelanggan ini.
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Seluruh riwayat pembayaran pelanggan ini.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeServiceType(Builder $query, string $serviceType): Builder
    {
        return $query->where('mikrotik_service_type', $serviceType);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? Str::headline((string) $this->status);
    }

    public function serviceTypeLabel(): string
    {
        return self::SERVICE_TYPES[$this->mikrotik_service_type]
            ?? Str::headline((string) $this->mikrotik_service_type);
    }

    public function initials(): string
    {
        return Str::upper(Str::substr(trim((string) $this->name), 0, 2));
    }

    /**
     * Format WhatsApp ke bentuk 08xxxxxxxxxx agar konsisten di seluruh aplikasi.
     */
    public static function normalizeWhatsapp(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }
}
