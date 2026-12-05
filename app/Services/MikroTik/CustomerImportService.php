<?php

namespace App\Services\MikroTik;

use App\Exceptions\MikroTikException;
use App\Models\Customer;
use App\Models\Router;
use App\Support\TenantContext;
use Illuminate\Support\Str;
use Throwable;

/**
 * Alur impor pelanggan dari MikroTik dalam dua tahap:
 *
 *  1. preview()  → membaca router, menormalkan data, dan menandai duplikat.
 *  2. import()   → membaca ulang router lalu menyimpan hanya baris yang dicentang.
 *
 * Tahap konfirmasi sengaja membaca ulang perangkat (bukan mempercayai data
 * kiriman browser), sehingga data yang tersimpan selalu yang terbaru dan
 * penanda duplikat tidak bisa dimanipulasi dari sisi klien.
 */
class CustomerImportService
{
    public function __construct(
        protected MikroTikGateway $gateway,
        protected RouterOsDataMapper $mapper,
        protected TenantContext $context,
    ) {}

    /**
     * Pratinjau: semua baris dari sumber terpilih + status duplikasi.
     *
     * @return list<array<string, mixed>>
     *
     * @throws MikroTikException
     */
    public function preview(Router $router, ImportOptions $options): array
    {
        $rows = $this->fetchRows($router, $options);
        $existing = $this->existingNumbers((int) $router->tenant_id);
        $seenInBatch = [];
        $preview = [];

        foreach ($rows as $row) {
            $normalized = Str::lower($row->internetNumber);

            $isDuplicate = isset($existing[$normalized]);
            $reason = $isDuplicate ? 'Nomor internet sudah terdaftar di sistem billing' : null;
            $existingId = $existing[$normalized] ?? null;

            // Nomor yang sama muncul lebih dari sekali dalam satu batch router
            // (mis. nama user PPP dan Hotspot identik) hanya boleh dipilih sekali.
            if (! $isDuplicate && isset($seenInBatch[$normalized])) {
                $isDuplicate = true;
                $reason = 'Nomor internet ganda di dalam data router';
            }

            $seenInBatch[$normalized] = true;

            $preview[] = $row->toArray() + [
                'is_duplicate' => $isDuplicate,
                'duplicate_reason' => $reason,
                'existing_customer_id' => $existingId,
                'is_selectable' => ! $isDuplicate,
            ];
        }

        return $preview;
    }

    /**
     * Simpan baris yang dipilih pada tahap pratinjau.
     *
     * @param  list<string>  $selectedKeys  kunci baris (serviceType:mikrotikId)
     *
     * @throws MikroTikException
     */
    public function import(Router $router, ImportOptions $options, array $selectedKeys): ImportResult
    {
        $selectedKeys = array_values(array_unique(array_filter(
            array_map('strval', $selectedKeys),
            fn (string $key): bool => $key !== ''
        )));

        if ($selectedKeys === []) {
            return new ImportResult(messages: ['Tidak ada pelanggan yang dipilih untuk diimpor.']);
        }

        return $this->context->run($router->tenant_id, function () use ($router, $options, $selectedKeys): ImportResult {
            $rows = $this->fetchRows($router, $options);
            $selected = array_flip($selectedKeys);
            $existing = $this->existingNumbers((int) $router->tenant_id);

            $created = 0;
            $skipped = 0;
            $failed = 0;
            $messages = [];

            foreach ($rows as $row) {
                if (! isset($selected[$row->key()])) {
                    continue;
                }

                $normalized = Str::lower($row->internetNumber);

                if (isset($existing[$normalized])) {
                    $skipped++;
                    $messages[] = sprintf(
                        '%s (%s) dilewati: nomor internet sudah terdaftar.',
                        $row->internetNumber,
                        $row->serviceLabel()
                    );

                    continue;
                }

                try {
                    $customer = Customer::query()->create(
                        $row->toCustomerAttributes((int) $router->getKey(), (int) $router->tenant_id)
                    );

                    $existing[$normalized] = $customer->getKey();
                    $created++;
                } catch (Throwable $e) {
                    $failed++;
                    $messages[] = sprintf('%s gagal disimpan: %s', $row->internetNumber, $e->getMessage());
                }
            }

            return new ImportResult($created, $skipped, $failed, $messages);
        });
    }

    /**
     * Tes koneksi ke router dan simpan status sinkronisasi terakhir.
     *
     * @return array<string, mixed>
     *
     * @throws MikroTikException
     */
    public function testConnection(Router $router): array
    {
        try {
            $info = $this->gateway->for($router)->connectionInfo();
        } catch (MikroTikException $e) {
            $router->markSyncFailed($e->userMessage());

            throw $e;
        }

        $router->markSynced('Tes koneksi berhasil');

        return $info;
    }

    /**
     * Ambil & normalisasi data dari seluruh sumber yang dicentang.
     *
     * @return list<ImportRow>
     *
     * @throws MikroTikException
     */
    protected function fetchRows(Router $router, ImportOptions $options): array
    {
        if (! $options->hasAnySource()) {
            return [];
        }

        $client = $this->gateway->for($router);
        $rows = [];

        try {
            if ($options->ppp) {
                $rows = array_merge($rows, $this->mapper->mapPpp($client->pppSecrets()));
            }

            if ($options->hotspot) {
                $rows = array_merge($rows, $this->mapper->mapHotspot($client->hotspotUsers()));
            }

            if ($options->dhcp) {
                $leases = $client->dhcpLeases();

                if ($options->dhcpStaticOnly) {
                    $leases = array_values(array_filter(
                        $leases,
                        fn (array $lease): bool => ! $this->isDynamicLease($lease)
                    ));
                }

                $rows = array_merge($rows, $this->mapper->mapDhcp($leases));
            }
        } catch (MikroTikException $e) {
            $router->markSyncFailed($e->userMessage());

            throw $e;
        }

        $router->markSynced(sprintf('%d entri dibaca dari %s', count($rows), $options->label()));

        return $rows;
    }

    /**
     * Lease DHCP dianggap dinamis bila flag "dynamic" bernilai true.
     *
     * Pada RouterOS, lease static tidak mengirim field "dynamic" sama sekali,
     * sehingga hanya nilai true yang perlu dianggap dinamis.
     *
     * @param  array<string, mixed>  $lease
     */
    protected function isDynamicLease(array $lease): bool
    {
        return filter_var($lease['dynamic'] ?? false, FILTER_VALIDATE_BOOLEAN) === true;
    }

    /**
     * Peta nomor internet (huruf kecil) → id pelanggan milik tenant.
     *
     * Pelanggan yang sudah di-soft-delete tetap dihitung karena unique index
     * database juga masih memblokir nomor tersebut.
     *
     * @return array<string, int>
     */
    protected function existingNumbers(int $tenantId): array
    {
        return Customer::query()
            ->forTenant($tenantId)
            ->withTrashed()
            ->get(['id', 'internet_number'])
            ->mapWithKeys(fn (Customer $customer): array => [
                Str::lower((string) $customer->internet_number) => (int) $customer->getKey(),
            ])
            ->all();
    }
}
