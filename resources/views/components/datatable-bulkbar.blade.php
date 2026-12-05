@props([
    'total' => 0,
    'label' => 'Hapus Terpilih',
])

{{--
    Bar aksi massal.
    Taruh di dalam elemen ber-atribut `data-datatable-bulk` (lihat datatable.js).
    Tombol sengaja type="button": form pengiriman dibuat oleh JS saat diklik
    agar tidak terjadi <form> bersarang dengan form aksi per baris.
--}}
<div class="flex flex-col gap-3 border-b border-line bg-canvas/60 px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex items-center gap-2 text-xs text-ink-muted">
        <span class="flex size-6 items-center justify-center rounded-lg bg-primary-soft text-primary">
            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75"/>
            </svg>
        </span>
        <span>
            <span class="font-semibold text-ink" data-bulk-count>0</span> dipilih
            dari <span class="font-semibold text-ink">{{ $total }}</span> baris
        </span>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <button type="button" data-bulk-clear class="btn-ghost !px-3 !py-1.5 text-xs">
            Bersihkan
        </button>

        <button type="button" data-bulk-submit disabled class="btn-primary !px-3 !py-1.5 text-xs">
            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round"
                      d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/>
            </svg>
            {{ $label }}
        </button>
    </div>
</div>
