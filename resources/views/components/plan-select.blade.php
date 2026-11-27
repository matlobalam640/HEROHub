@props([
    'plans' => [],
    'name' => 'plan_id',
    'id' => null,
    'value' => null,
    'required' => false,
    'disabled' => false,
    'placeholder' => 'Select a plan',
    'searchPlaceholder' => 'Search plans…',
    'withPrice' => false,
    'label' => null,
])

@php
    use Illuminate\Support\Js;

    $fieldId = $id ?: $name;
    $selectedValue = old($name, $value);
    $selectedValue = $selectedValue === null || $selectedValue === '' ? '' : (string) $selectedValue;

    $options = collect($plans)->map(function ($plan) use ($withPrice) {
        if (is_array($plan)) {
            return [
                'id' => (string) ($plan['id'] ?? ''),
                'label' => (string) ($plan['label'] ?? ''),
                'search' => (string) ($plan['search'] ?? mb_strtolower((string) ($plan['label'] ?? ''))),
            ];
        }

        /** @var \App\Models\Plan $plan */
        $option = $plan->toPortalSelectOption((bool) $withPrice);

        return [
            'id' => (string) $option['id'],
            'label' => $option['label'],
            'search' => $option['search'],
        ];
    })->values()->all();

    $selectedLabel = collect($options)->firstWhere('id', $selectedValue)['label'] ?? $placeholder;
    $optionsJsonId = 'plan-select-options-'.$fieldId.'-'.substr(md5($fieldId.count($options).$selectedValue), 0, 8);
@endphp

<script type="application/json" id="{{ $optionsJsonId }}">{!! json_encode($options, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP) !!}</script>

<div
    {{ $attributes->class(['relative z-20']) }}
    x-data="{
        open: false,
        query: '',
        disabled: {{ $disabled ? 'true' : 'false' }},
        required: {{ $required ? 'true' : 'false' }},
        placeholder: {{ Js::from($placeholder) }},
        selectedId: {{ Js::from($selectedValue) }},
        selectedLabel: {{ Js::from($selectedLabel) }},
        plans: [],
        init() {
            try {
                const el = document.getElementById({{ Js::from($optionsJsonId) }});
                this.plans = el ? (JSON.parse(el.textContent || '[]') || []) : [];
            } catch (e) {
                this.plans = [];
                console.error('Plan select options failed to parse', e);
            }
        },
        get filteredPlans() {
            const q = (this.query || '').trim().toLowerCase();
            if (!q) return this.plans;
            return this.plans.filter((plan) => String(plan.search || plan.label || '').toLowerCase().includes(q));
        },
        openMenu() {
            if (this.disabled) return;
            this.open = true;
            this.$nextTick(() => this.$refs.search?.focus());
        },
        closeMenu() {
            this.open = false;
            this.query = '';
        },
        pick(plan) {
            this.selectedId = String(plan.id);
            this.selectedLabel = plan.label;
            this.closeMenu();
        },
    }"
    @keydown.escape.window="closeMenu()"
>
    @if ($label)
        <label for="{{ $fieldId }}_trigger" class="block text-xs font-medium text-slate-600">{{ $label }}</label>
    @endif

    <input type="hidden" name="{{ $name }}" id="{{ $fieldId }}" x-model="selectedId" @if($required) required @endif @if($disabled) disabled @endif>

    <button
        type="button"
        id="{{ $fieldId }}_trigger"
        class="mt-1 flex w-full items-center justify-between gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-left text-sm shadow-sm transition hover:border-slate-400 focus:border-hero-primary focus:outline-none focus:ring-2 focus:ring-hero-primary/25 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400"
        :disabled="disabled"
        @click="open ? closeMenu() : openMenu()"
        :aria-expanded="open.toString()"
        aria-haspopup="listbox"
        aria-controls="{{ $fieldId }}_listbox"
    >
        <span class="min-w-0 flex-1 truncate" :class="selectedId ? 'font-medium text-slate-900' : 'text-slate-500'" x-text="selectedLabel"></span>
        <i class="fa-solid fa-chevron-down shrink-0 text-xs text-slate-500 transition-transform duration-200" :class="open && 'rotate-180'" aria-hidden="true"></i>
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition
        @click.outside="closeMenu()"
        class="absolute left-0 right-0 z-[80] mt-1 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl ring-1 ring-slate-900/5"
    >
        <div class="border-b border-slate-100 p-2">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3.5 top-1/2 z-[1] -translate-y-1/2 text-sm text-slate-400" aria-hidden="true"></i>
                <input
                    type="text"
                    x-ref="search"
                    x-model="query"
                    placeholder="{{ $searchPlaceholder }}"
                    autocomplete="off"
                    class="w-full rounded-lg border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-hero-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-hero-primary/20"
                    @keydown.enter.prevent="filteredPlans[0] && pick(filteredPlans[0])"
                >
            </div>
        </div>

        <div
            id="{{ $fieldId }}_listbox"
            role="listbox"
            class="max-h-60 overflow-y-auto overscroll-contain py-1"
        >
            <p class="px-3 py-3 text-sm text-slate-500" x-show="filteredPlans.length === 0" x-cloak>No plans match your search.</p>
            <template x-for="plan in filteredPlans" :key="plan.id">
                <button
                    type="button"
                    role="option"
                    class="flex w-full px-3 py-2.5 text-left text-sm leading-snug text-slate-800 hover:bg-slate-50"
                    :class="String(selectedId) === String(plan.id) ? 'bg-hero-primary-soft font-semibold text-hero-primary' : ''"
                    :aria-selected="(String(selectedId) === String(plan.id)).toString()"
                    @click="pick(plan)"
                >
                    <span x-text="plan.label"></span>
                </button>
            </template>
        </div>
    </div>
</div>
