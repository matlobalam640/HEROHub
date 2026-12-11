@props([
    'label',
    'column',
    'sort' => null,
    'direction' => 'desc',
    /** Preferred direction when first clicking this column. */
    'defaultDirection' => 'asc',
    /** @var array<string, string|int|null> Extra query params to keep (usually unused; request query is kept). */
    'preserve' => [],
])

@php
    $currentSort = $sort;
    $currentDirection = in_array(strtolower((string) $direction), ['asc', 'desc'], true)
        ? strtolower((string) $direction)
        : 'desc';
    $active = $currentSort === $column;
    $nextDirection = $active
        ? ($currentDirection === 'asc' ? 'desc' : 'asc')
        : $defaultDirection;

    $query = array_merge(
        request()->except(['sort', 'direction', 'page']),
        $preserve,
        [
            'sort' => $column,
            'direction' => $nextDirection,
        ]
    );
    $query = array_filter(
        $query,
        static fn ($value) => $value !== null && $value !== ''
    );
    $href = url()->current().(count($query) ? ('?'.http_build_query($query)) : '');
    $ariaSort = $active ? ($currentDirection === 'asc' ? 'ascending' : 'descending') : 'none';
@endphp

<th {{ $attributes->merge(['class' => 'px-4 py-3']) }} aria-sort="{{ $ariaSort }}">
    <a
        href="{{ $href }}"
        class="group inline-flex items-center gap-1.5 font-semibold uppercase tracking-wide text-slate-700 hover:text-slate-950"
        title="Sort by {{ $label }}"
    >
        <span>{{ $label }}</span>
        <span class="inline-flex shrink-0 items-center justify-center" aria-hidden="true">
            @if ($active && $currentDirection === 'asc')
                <svg class="h-3.5 w-3.5 text-[color:var(--hero-primary)]" viewBox="0 0 12 12" fill="currentColor">
                    <path d="M6 2.25 10.25 8H1.75L6 2.25Z"/>
                </svg>
            @elseif ($active && $currentDirection === 'desc')
                <svg class="h-3.5 w-3.5 text-[color:var(--hero-primary)]" viewBox="0 0 12 12" fill="currentColor">
                    <path d="M6 9.75 1.75 4h8.5L6 9.75Z"/>
                </svg>
            @else
                <svg class="h-3.5 w-3.5 text-slate-500 group-hover:text-slate-800" viewBox="0 0 12 12" fill="currentColor">
                    <path d="M6 1.5 9.25 5.25H2.75L6 1.5Z"/>
                    <path d="M6 10.5 2.75 6.75h6.5L6 10.5Z"/>
                </svg>
            @endif
        </span>
    </a>
</th>
