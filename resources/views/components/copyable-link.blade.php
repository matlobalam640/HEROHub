@props([
    'url',
    'label' => 'Payment link',
    'hint' => null,
])

@php
    $url = trim((string) $url);
@endphp

@if ($url !== '')
    <div
        {{ $attributes->class('rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-3') }}
        x-data="{
            copied: false,
            async copy() {
                try {
                    await navigator.clipboard.writeText(@js($url));
                    this.copied = true;
                    setTimeout(() => this.copied = false, 2000);
                } catch (e) {
                    const input = this.$refs.linkInput;
                    if (input) {
                        input.focus();
                        input.select();
                    }
                }
            }
        }"
    >
        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</div>
        <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center">
            <input
                type="text"
                readonly
                x-ref="linkInput"
                value="{{ $url }}"
                class="w-full min-w-0 flex-1 rounded-lg border border-slate-200 bg-white px-3 py-2 font-mono text-xs text-slate-800 shadow-sm focus:border-hero-primary focus:ring-hero-primary"
                @focus="$event.target.select()"
            >
            <button
                type="button"
                class="inline-flex shrink-0 items-center justify-center gap-2 rounded-lg bg-[color:var(--hero-primary)] px-3 py-2 text-xs font-semibold text-white hover:opacity-95"
                @click="copy()"
            >
                <i class="fa-solid fa-copy" aria-hidden="true"></i>
                <span x-text="copied ? 'Copied' : 'Copy link'"></span>
            </button>
        </div>
        @if ($hint)
            <p class="mt-2 text-xs text-slate-500">{{ $hint }}</p>
        @endif
    </div>
@endif
