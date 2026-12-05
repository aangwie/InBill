<?php

namespace App\Services\MikroTik;

/**
 * Kontrak minimal yang dibutuhkan aplikasi dari sebuah perangkat RouterOS.
 *
 * Implementasi nyata: {@see RouterOsClient} (evilfreelancer/routeros-api-php).
 * Implementasi palsu dipakai pada pengujian agar tidak perlu perangkat asli.
 */
interface MikroTikClientInterface
{
    /**
     * Identitas & versi router, dipakai tombol "Tes Koneksi".
     *
     * @return array<string, mixed>
     */
    public function connectionInfo(): array;

    /**
     * Isi /ppp/secret/print.
     *
     * @return list<array<string, mixed>>
     */
    public function pppSecrets(): array;

    /**
     * Isi /ip/hotspot/user/print.
     *
     * @return list<array<string, mixed>>
     */
    public function hotspotUsers(): array;

    /**
     * Isi /ip/dhcp-server/lease/print.
     *
     * @return list<array<string, mixed>>
     */
    public function dhcpLeases(): array;
}
