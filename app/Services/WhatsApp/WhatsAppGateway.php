<?php

namespace App\Services\WhatsApp;

/**
 * Kontrak minimal yang dibutuhkan aplikasi dari gateway WhatsApp.
 *
 * Gateway yang dipakai adalah gateway Baileys multi-perangkat
 * (`https://gateway.billnesia.com`): satu `device_id` = satu nomor WhatsApp,
 * sehingga setiap mitra memakai perangkatnya sendiri.
 *
 * Implementasi nyata: {@see HttpWhatsAppGateway}.
 * Implementasi palsu dipakai pada pengujian sehingga tidak ada HTTP keluar.
 */
interface WhatsAppGateway
{
    /**
     * Mulai / ambil sesi. Mengembalikan status + QR bila perlu scan.
     *
     * @param  bool  $force  hapus sesi di gateway lalu minta QR baru
     *
     * @throws WhatsAppException
     */
    public function startSession(string $sessionKey, bool $force = false): SessionState;

    /**
     * Baca status sesi saat ini (dipakai polling halaman QR).
     *
     * @throws WhatsAppException
     */
    public function sessionState(string $sessionKey): SessionState;

    /**
     * Putuskan sesi (logout perangkat).
     *
     * @throws WhatsAppException
     */
    public function logout(string $sessionKey): void;

    /**
     * Kirim pesan teks. Nomor dalam format internasional tanpa "+".
     *
     * @throws WhatsAppException
     */
    public function sendMessage(string $sessionKey, string $phone, string $message): void;

    /**
     * Cek kesehatan gateway (dipakai tombol "Tes Koneksi" Super Admin).
     *
     * @return array<string, mixed>
     *
     * @throws WhatsAppException
     */
    public function health(): array;

    /**
     * Log internal gateway untuk satu perangkat (diagnostik).
     *
     * Berguna saat QR tidak kunjung muncul: gateway mencatat setiap tahap
     * inisialisasi sesi di sini.
     *
     * @return list<string>
     *
     * @throws WhatsAppException
     */
    public function logs(string $sessionKey): array;
}
