<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Hapus permanen untuk aksi massal (bulk delete).
 *
 * Berbeda dengan hapus satuan yang memakai soft delete (data masih dapat
 * dipulihkan), aksi massal sengaja menghapus langsung dari database agar
 * tidak menumpuk baris `deleted_at` pada data yang memang dibuang massal.
 */
trait PurgesRecords
{
    /**
     * Hapus satu model langsung dari database.
     *
     * `forceDelete()` tetap memicu event `deleting` sehingga cascade di level
     * model (mis. pelanggan -> tagihan + pembayaran) ikut berjalan.
     */
    protected function purge(Model $model): void
    {
        if (method_exists($model, 'forceDelete')) {
            $model->forceDelete();

            return;
        }

        $model->delete();
    }
}
