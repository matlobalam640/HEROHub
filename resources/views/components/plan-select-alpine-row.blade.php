@props([
    'plans' => [],
    'withPrice' => false,
    'placeholder' => 'Select plan',
    'searchPlaceholder' => 'Search plans…',
    'nameExpr' => null,
    'model' => 'row.plan_id',
    'required' => false,
])

@php
    use Illuminate\Support\Js;

    $options = collect($plans)->map(function ($plan) use ($withPrice) {
        if (is_array($plan)) {
            return [
                'id' => (string) ($plan['id'] ?? ''),
                'label' => (string) ($plan['label'] ?? ''),
                'search' => (string) ($plan['search'] ?? mb_strtolower((string) ($plan['label'] ?? ''))),
            ];
        }

        $option = $plan->toPortalSelectOption((bool) $withPrice);

        return [
            'id' => (string) $option['id'],
            'label' => $option['label'],
            'search' => $option['search'],
        ];
    })->values()->all();

    $optionsJsonId = 'plan-select-row-'.substr(md5(($nameExpr ?? $model).count($options)), 0, 10);
@endphp

<script type="application/json" id="{{ $optionsJsonId }}">{!! json_encode($options, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) !!}</script>

<div
    class="relative z-30 min-w-[16rem]"
    style="overflow: visible;"
    x-data="{
        open: false,
        query: '',
        placeholder: {{ Js::from($placeholder) }},
        plans: [],
        init() {
            try {
                const el = document.getElementById({{ Js::from($optionsJsonId) }});
                this.plans = el ? (JSON.parse(el.textContent || '[]') || []) : [];
            } catch (e) {
                this.plans = [];
                console.error('Plan select row options failed to parse', e);
            }
        },
        get filteredPlans() {
            const q = (this.query || '').trim().toLowerCase();
            if (!q) return this.plans;
            return this.plans.filter((plan) => String(plan.search || plan.label || '').toLowerCase().includes(q));
        },
        labelFor(id) {
            const match = this.plans.find((plan) => String(plan.id) === String(id ?? ''));
            return match ? match.label : this.placeholder;
        },
        openMenu() {
            this.open = true;
            this.$nextTick(() => this.$refs.rowSearch?.focus());
        },
        closeMenu() {
            this.open = false;
            this.query = '';
        },
    }"
    @keydown.escape.window="closeMenu()"
>
    <input
        type="hidden"
        @if($nameExpr) :name="{!! $nameExpr !!}" @endif
        x-model="{{ $model }}"
        @if($required) required @endif
    >

    <button
        type="button"
        {{ $attributes->merge(['class' => 'flex w-full items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-left text-sm shadow-sm transition hover:border-slate-300 focus:border-hero-primary focus:outline-none focus:ring-2 focus:ring-hero-primary/20']) }}
        @click="open ? closeMenu() : openMenu()"
        :aria-expanded="open.toString()"
        aria-haspopup="listbox"
    >
        <span
            class="min-w-0 flex-1 truncate"
            :class="String({{ $model }} || '') ? 'font-medium text-slate-900' : 'text-slate-500'"
            x-text="labelFor({{ $model }})"
        ></span>
        <i class="fa-solid fa-chevron-down shrink-0 text-[10px] text-slate-500 transition-transform duration-200" :class="open && 'rotate-180'" aria-hidden="true"></i>
    </button>

    <div
        x-show="open"
        x-cloak
        @click.outside="closeMenu()"
        class="absolute left-0 top-full z-[120] mt-1 w-[min(24rem,70vw)] min-w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl ring-1 ring-slate-900/5"
    >
        <div class="border-b border-slate-100 p-2">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3.5 top-1/2 z-[1] -translate-y-1/2 text-sm text-slate-400" aria-hidden="true"></i>
                <input
                    type="text"
                    x-ref="rowSearch"
                    x-model="query"
                    placeholder="{{ $searchPlaceholder }}"
                    autocomplete="off"
                    class="w-full rounded-lg border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-hero-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-hero-primary/20"
                    @keydown.enter.prevent="filteredPlans[0] && ({{ $model }} = String(filteredPlans[0].id), closeMenu())"
                >
            </div>
        </div>
        <div class="max-h-56 overflow-y-auto py-1">
            <p class="px-3 py-2 text-sm text-slate-500" x-show="filteredPlans.length === 0" x-cloak>No matching plans.</p>
            <template x-for="plan in filteredPlans" :key="plan.id">
                <button
                    type="button"
                    class="flex w-full px-3 py-2.5 text-left text-sm leading-snug text-slate-800 hover:bg-slate-50"
                    :class="String({{ $model }} || '') === String(plan.id) ? 'bg-hero-primary-soft font-semibold text-hero-primary' : ''"
                    @click="{{ $model }} = String(plan.id); closeMenu()"
                >
                    <span class="whitespace-normal break-words" x-text="plan.label"></span>
                </button>
            </template>
        </div>
    </div>
</div>
