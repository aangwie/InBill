<?php

namespace App\Models;

use App\Support\InternetNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan nomor internet yang pernah diterbitkan.
 *
 * Tabel ini adalah **ledger** yang bertahan walaupun pelanggannya dihapus
 * (termasuk hapus permanen). Dengan begitu kode mitra + angka yang sudah
 * terpakai tidak pernah dipakai ulang oleh pelanggan lain.
 */
class InternetNumberRecord extends Model
{
    protected $table = 'internet_numbers';

    protected $fillable = [
        'number',
        'tenant_id',
        'digits',
    ];

    protected function casts(): array
    {
        return [
            'digits' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Bagian urutan (8 digit) pada nomor yang tersimpan.
     */
    public function sequence(): int
    {
        return (int) ($this->digits ?? InternetNumber::digitsOf((string) $this->number) ?? 0);
    }
}
