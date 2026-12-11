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
        class="group inline-flex items-center gap-1.5 font-semibold uppercase tracking-wide text-slate-600 hover:text-slate-900"
        title="Sort by {{ $label }}"
    >
        <span>{{ $label }}</span>
        <span class="inline-flex h-4 w-3 flex-col items-center justify-center text-[10px] leading-none" aria-hidden="true">
            @if ($active && $currentDirection === 'asc')
                <span class="text-[color:var(--hero-primary)]">▲</span>
            @elseif ($active && $currentDirection === 'desc')
                <span class="text-[color:var(--hero-primary)]">▼</span>
            @else
                <span class="text-slate-300 group-hover:text-slate-400">↕</span>
            @endif
        </span>
    </a>
</th>
