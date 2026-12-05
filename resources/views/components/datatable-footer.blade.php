@props([
    'paginator',
    'perPage' => 15,
    'perPageOptions' => [10, 15, 25, 50, 100],
])

@php
    $first = $paginator->firstItem();
    $last = $paginator->lastItem();
    $total = $paginator->total();
@endphp

<div class="flex flex-col gap-3 border-t border-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex flex-wrap items-center gap-3 text-xs text-ink-muted">
        <span>
            Menampilkan
            <span class="font-semibold text-ink">{{ $first ?? 0 }}</span>&ndash;<span class="font-semibold text-ink">{{ $last ?? 0 }}</span>
            dari <span class="font-semibold text-ink">{{ number_format($total, 0, ',', '.') }}</span> baris
        </span>

        <span class="hidden h-3 w-px bg-line sm:block"></span>

        {{-- Slice data: ubah jumlah baris per halaman --}}
        <form method="GET" action="{{ request()->url() }}" class="flex items-center gap-1.5">
            @foreach (request()->except(['per_page', 'page']) as $key => $value)
                @if (is_scalar($value))
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach

            <label for="per_page" class="text-ink-muted">Baris</label>
            <select id="per_page" name="per_page" data-auto-submit
                    class="rounded-lg border border-line bg-surface px-2 py-1 text-xs text-ink focus:border-accent focus:outline-none">
                @foreach ($perPageOptions as $option)
                    <option value="{{ $option }}" @selected((int) $perPage === $option)>{{ $option }}</option>
                @endforeach
            </select>
        </form>
    </div>

    @if ($paginator->hasPages())
        <div>{{ $paginator->links() }}</div>
    @endif
</div>
