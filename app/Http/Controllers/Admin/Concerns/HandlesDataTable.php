<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Http\Request;

/**
 * Helper bersama untuk tabel gaya datatable: slicing (per-page) dan sorting.
 *
 * Dipakai seluruh halaman daftar agar perilaku kolom & jumlah baris konsisten.
 */
trait HandlesDataTable
{
    /**
     * Pilihan jumlah baris per halaman yang diizinkan.
     *
     * @var list<int>
     */
    protected array $perPageOptions = [10, 15, 25, 50, 100];

    /**
     * Jumlah baris per halaman yang dipilih pengguna (di-whitelist).
     */
    protected function perPage(Request $request, int $default = 15): int
    {
        $value = (int) $request->query('per_page', $default);

        return in_array($value, $this->perPageOptions, true) ? $value : $default;
    }

    /**
     * Kolom & arah pengurutan yang aman (di-whitelist agar tidak SQL injection).
     *
     * @param  list<string>  $allowed
     * @return array{0: string, 1: string}
     */
    protected function sortParams(
        Request $request,
        array $allowed,
        string $defaultColumn,
        string $defaultDirection = 'desc',
    ): array {
        $column = (string) $request->query('sort', $defaultColumn);

        if (! in_array($column, $allowed, true)) {
            $column = $defaultColumn;
        }

        $direction = strtolower((string) $request->query('dir', $defaultDirection));

        return [$column, $direction === 'asc' ? 'asc' : 'desc'];
    }

    /**
     * Ambil daftar ID untuk aksi massal (dibersihkan dari nilai kosong).
     *
     * @return list<int>
     */
    protected function selectedIds(Request $request): array
    {
        $ids = $request->input('ids', []);

        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            fn (int $id): bool => $id > 0
        )));
    }
}
