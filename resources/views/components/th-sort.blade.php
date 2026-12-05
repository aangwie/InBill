@props([
    'column',
    'label' => null,
    'align' => 'left',
])

@php
    $currentSort = (string) request()->query('sort', '');
    $currentDir = strtolower((string) request()->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

    $isActive = $currentSort === $column;
    $nextDir = $isActive && $currentDir === 'asc' ? 'desc' : 'asc';

    $url = request()->fullUrlWithQuery(['sort' => $column, 'dir' => $nextDir, 'page' => null]);

    $alignClass = match ($align) {
        'right' => 'text-right',
        'center' => 'text-center',
        default => 'text-left',
    };
@endphp

<th scope="col" {{ $attributes->merge(['class' => 'px-4 py-3 '.$alignClass]) }}>
    <a href="{{ $url }}"
       class="inline-flex items-center gap-1.5 text-xs font-semibold tracking-wide uppercase transition-colors
              {{ $isActive ? 'text-primary' : 'text-ink-muted hover:text-ink' }}"
       title="Urutkan berdasarkan {{ $label ?? $column }}">
        {{ $label ?? $column }}

        @if ($isActive)
            <svg class="size-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                @if ($currentDir === 'asc')
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 15.75 12 8.25l7.5 7.5"/>
                @else
                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"/>
                @endif
            </svg>
        @else
            <svg class="size-3.5 shrink-0 opacity-40" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 15 12 18.75 15.75 15M8.25 9 12 5.25 15.75 9"/>
            </svg>
        @endif
    </a>
</th>
