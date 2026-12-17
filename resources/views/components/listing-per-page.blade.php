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

    $choiceLabels = [];
    foreach ($options as $size) {
        $choiceLabels[(string) $size] = (string) $size;
    }
    $choiceLabels['all'] = 'All';

    $selectedLabel = $choiceLabels[$selected] ?? (string) $selected;

    $query = request()->except(['per_page', $pageName]);
    $query = array_filter(
        $query,
        static fn ($value) => $value !== null && $value !== ''
    );
@endphp

<form
    method="GET"
    action="{{ url()->current() }}"
    x-data="{
        open: false,
        value: @js($selected),
        label: @js($selectedLabel),
        pick(nextValue, nextLabel) {
            this.value = nextValue;
            this.label = nextLabel;
            this.open = false;
            this.$nextTick(() => this.$refs.form.submit());
        },
    }"
    x-ref="form"
    @keydown.escape.window="open = false"
    @click.outside="open = false"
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

    <input type="hidden" name="per_page" :value="value">

    <span id="listing-per-page-label-{{ $pageName }}" class="whitespace-nowrap text-xs font-semibold uppercase tracking-wide text-slate-500">
        Show
    </span>

    <div class="relative">
        <button
            type="button"
            id="listing-per-page-{{ $pageName }}"
            class="inline-flex min-w-[4.5rem] items-center justify-between gap-2 rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-900 shadow-sm transition hover:border-slate-400 hover:bg-slate-50 focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20"
            @click="open = ! open"
            :aria-expanded="open.toString()"
            aria-haspopup="listbox"
            aria-labelledby="listing-per-page-label-{{ $pageName }} listing-per-page-{{ $pageName }}"
            aria-label="Rows per page"
        >
            <span x-text="label">{{ $selectedLabel }}</span>
            <i
                class="fa-solid fa-chevron-down text-[10px] text-slate-700 transition-transform duration-150"
                :class="open ? 'rotate-180' : ''"
                aria-hidden="true"
            ></i>
        </button>

        <div
            x-show="open"
            x-cloak
            x-transition:enter="transition ease-out duration-100"
            x-transition:enter-start="opacity-0 translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-75"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-1"
            class="absolute bottom-full left-0 z-30 mb-1.5 min-w-[7.5rem] overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg shadow-slate-900/10 ring-1 ring-black/5"
            role="listbox"
            aria-labelledby="listing-per-page-label-{{ $pageName }}"
        >
            @foreach ($choiceLabels as $value => $label)
                <button
                    type="button"
                    role="option"
                    class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm font-medium transition"
                    :class="value === @js((string) $value)
                        ? 'bg-[color:var(--hero-primary)] text-white'
                        : 'text-slate-800 hover:bg-slate-50'"
                    @click="pick(@js((string) $value), @js($label))"
                    :aria-selected="(value === @js((string) $value)).toString()"
                >
                    <span>{{ $label }}</span>
                    <i
                        class="fa-solid fa-check text-[10px]"
                        x-show="value === @js((string) $value)"
                        x-cloak
                        aria-hidden="true"
                    ></i>
                </button>
            @endforeach
        </div>
    </div>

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
