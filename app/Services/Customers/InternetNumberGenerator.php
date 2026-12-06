<?php

namespace App\Services\Customers;

use App\Exceptions\InternetNumberException;
use App\Models\Customer;
use App\Models\InternetNumberRecord;
use App\Models\Tenant;
use App\Support\InternetNumber;

/**
 * Penerbit nomor internet pelanggan: kode mitra 3 digit + 8 digit angka.
 *
 * Aturan yang dijaga:
 *  - nomor unik **global** (bukan hanya per mitra), karena prefiks kode mitra
 *    sudah membedakan tiap mitra;
 *  - nomor yang pernah diterbitkan tidak dipakai ulang, termasuk setelah
 *    pelanggannya dihapus permanen (lihat tabel `internet_numbers`);
 *  - 8 digit angka dibangkitkan **acak** sehingga nomor tidak mudah ditebak
 *    (mis. `58465882`, bukan berurutan `00000001`).
 */
class InternetNumberGenerator
{
    /** Jumlah percobaan acak sebelum menyerah (tabrakan sangat jarang). */
    public const RANDOM_ATTEMPTS = 50;

    /**
     * Nomor acak yang belum pernah dipakai mitra ini.
     *
     * Nomor yang sudah dipakai pelanggan mitra tersebut (termasuk yang
     * soft-delete) maupun yang tercatat di ledger tidak akan dipilih.
     *
     * @param  (callable(): int)|null  $picker  sumber angka acak (untuk pengujian)
     *
     * @throws InternetNumberException
     */
    public function random(Tenant|int $tenant, ?callable $picker = null): string
    {
        $record = $tenant instanceof Tenant ? $tenant : Tenant::query()->find($tenant);

        if ($record === null) {
            throw InternetNumberException::invalidTenantCode('-');
        }

        $code = $record->numberPrefix();

        $picker ??= static fn (): int => random_int(1, InternetNumber::MAX_DIGITS);

        for ($attempt = 0; $attempt < self::RANDOM_ATTEMPTS; $attempt++) {
            $number = InternetNumber::format($code, (int) $picker());

            if ($this->isAvailable($number)) {
                return $number;
            }
        }

        throw InternetNumberException::exhausted($code);
    }

    /**
     * Ubah masukan admin (8 atau 11 digit) menjadi nomor lengkap yang sah.
     *
     * @param  int|null  $ignoreCustomerId  pelanggan yang sedang diubah
     *
     * @throws InternetNumberException
     */
    public function resolve(Tenant $tenant, ?string $input, ?int $ignoreCustomerId = null): string
    {
        $code = $tenant->numberPrefix();
        $number = InternetNumber::compose($code, $input);

        if ($number === null) {
            throw InternetNumberException::invalidFormat($code);
        }

        if (! $this->isAvailable($number, $ignoreCustomerId)) {
            throw InternetNumberException::alreadyUsed($number);
        }

        return $number;
    }

    /**
     * Nomor siap pakai: pakai masukan admin bila ada, selain itu dibangkitkan
     * secara acak.
     *
     * @throws InternetNumberException
     */
    public function resolveOrGenerate(Tenant $tenant, ?string $input, ?int $ignoreCustomerId = null): string
    {
        $digits = InternetNumber::digitsOnly($input);

        if ($digits === '') {
            return $this->random($tenant);
        }

        return $this->resolve($tenant, $input, $ignoreCustomerId);
    }

    /**
     * Nomor belum pernah diterbitkan (registry) dan tidak dipakai pelanggan
     * mana pun, termasuk yang sudah di-soft-delete.
     */
    public function isAvailable(string $number, ?int $ignoreCustomerId = null): bool
    {
        if (InternetNumberRecord::query()->where('number', $number)->exists()) {
            return false;
        }

        return ! Customer::query()
            ->withoutTenantScope()
            ->withTrashed()
            ->where('internet_number', $number)
            ->when($ignoreCustomerId !== null, fn ($query) => $query->whereKeyNot($ignoreCustomerId))
            ->exists();
    }

    /**
     * Catat nomor sebagai terpakai (idempoten).
     */
    public function register(string $number, Tenant|int|null $tenant = null): InternetNumberRecord
    {
        $tenantId = $tenant instanceof Tenant ? (int) $tenant->getKey() : $tenant;

        return InternetNumberRecord::query()->firstOrCreate(
            ['number' => $number],
            [
                'tenant_id' => $tenantId,
                'digits' => InternetNumber::digitsOf($number) ?? 0,
            ],
        );
    }
}
