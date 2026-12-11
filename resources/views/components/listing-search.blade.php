@props([
    'action',
    'value' => '',
    'placeholder' => 'Search…',
    'name' => 'q',
    /** @var array<string, string|int|null> Extra query params to preserve (filters, tabs). */
    'preserve' => [],
])

@php
    $preserve = array_merge(
        array_filter([
            'sort' => request('sort'),
            'direction' => request('direction'),
            'per_page' => request('per_page'),
        ], static fn ($v) => $v !== null && $v !== ''),
        $preserve
    );
@endphp

<form method="GET" action="{{ $action }}" {{ $attributes->merge(['class' => 'flex min-w-0 flex-1 flex-wrap items-center gap-2 sm:justify-end']) }}>
    @foreach ($preserve as $key => $preserved)
        @if ($preserved !== null && $preserved !== '' && $key !== $name)
            <input type="hidden" name="{{ $key }}" value="{{ $preserved }}">
        @endif
    @endforeach
    <label class="sr-only" for="listing-search-{{ $name }}">Search</label>
    <input
        id="listing-search-{{ $name }}"
        type="search"
        name="{{ $name }}"
        value="{{ $value }}"
        placeholder="{{ $placeholder }}"
        class="min-w-[12rem] flex-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-hero-primary focus:outline-none focus:ring-2 focus:ring-hero-primary/20 sm:max-w-xs"
    >
    <button type="submit" class="rounded-xl bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-200">
        Search
    </button>
    @if (filled($value))
        <a href="{{ $action }}{{ $preserve === [] ? '' : ('?'.http_build_query(array_filter($preserve, fn ($v) => $v !== null && $v !== ''))) }}"
           class="rounded-xl px-3 py-2 text-sm font-semibold text-slate-600 hover:text-hero-primary">
            Clear
        </a>
    @endif
</form>
