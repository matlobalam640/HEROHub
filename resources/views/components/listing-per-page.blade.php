@props([
    /** Default page size for this listing when per_page is absent. */
    'default' => 25,
    /** @var \Illuminate\Contracts\Pagination\Paginator|null */
    'paginator' => null,
    /** Page query key when not using the default "page". */
    'pageName' => 'page',
])

@php
    use App\Support\ListingPerPage;

    $selected = ListingPerPage::selectedValue(request(), (int) $default);
    $options = array_values(array_unique(array_merge(ListingPerPage::OPTIONS, [(int) $default])));
    sort($options);

    $query = request()->except(['per_page', $pageName]);
    $query = array_filter(
        $query,
        static fn ($value) => $value !== null && $value !== ''
    );
@endphp

<form
    method="GET"
    action="{{ url()->current() }}"
    {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2 text-sm text-slate-600']) }}
>
    @foreach ($query as $key => $value)
        @if (is_array($value))
            @foreach ($value as $nested)
                @if ($nested !== null && $nested !== '')
                    <input type="hidden" name="{{ $key }}[]" value="{{ $nested }}">
                @endif
            @endforeach
        @else
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endif
    @endforeach

    <label for="listing-per-page-{{ $pageName }}" class="whitespace-nowrap text-xs font-semibold uppercase tracking-wide text-slate-500">
        Show
    </label>
    <select
        id="listing-per-page-{{ $pageName }}"
        name="per_page"
        class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-sm font-medium text-slate-800 focus:border-hero-primary focus:outline-none focus:ring-2 focus:ring-hero-primary/20"
        onchange="this.form.submit()"
        aria-label="Rows per page"
    >
        @foreach ($options as $size)
            <option value="{{ $size }}" @selected($selected === (string) $size)>{{ $size }}</option>
        @endforeach
        <option value="all" @selected($selected === 'all')>All</option>
    </select>
    <span class="text-xs text-slate-500">per page</span>

    @if ($paginator)
        <span class="text-xs text-slate-500">
            · {{ number_format($paginator->total()) }} total
            @if ($selected === 'all' || ! $paginator->hasPages())
                · showing all
            @endif
        </span>
    @endif
</form>
