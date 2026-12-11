@php
    $old = $old ?? [];
    $selectedAudience = old('audience', $old['audience'] ?? \App\Models\NewsletterCampaign::AUDIENCE_HISTORICAL_ALL);
    $selectedLocale = old('locale', $old['locale'] ?? 'en');
    $selectedTemplate = old('template_key', $old['template_key'] ?? 'welcome_back');
    $selectedPlan = old('previous_plan_code', $old['previous_plan_code'] ?? '');
@endphp
<x-portal-layout>
    <div class="space-y-6" x-data="{ audience: @js($selectedAudience) }">
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Admin · Newsletters</div>
                    <h1 class="hero-dispatch-hero__title">New campaign</h1>
                    <p class="hero-dispatch-hero__lead">
                        Choose audience, language, and template. Check the recipient count before you save the draft.
                    </p>
                </div>
                <a href="{{ route('admin.newsletters.index') }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    Back to campaigns
                </a>
            </div>
        </div>

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <ul class="list-disc pl-4 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="hero-portal-panel lg:col-span-2 p-4 sm:p-6 space-y-5">
                <form method="POST" action="{{ route('admin.newsletters.store') }}" class="space-y-5" id="newsletter-create-form">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Campaign name</label>
                        <input type="text" name="name" value="{{ old('name', $old['name'] ?? '') }}" required
                               class="mt-1 w-full rounded-xl border border-slate-200 text-sm"
                               placeholder="e.g. Welcome back — historical renewal (EN)">
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Language</label>
                            <select name="locale" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                                <option value="en" @selected($selectedLocale === 'en')>English</option>
                                <option value="fr" @selected($selectedLocale === 'fr')>Français</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Template</label>
                            <select name="template_key" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                                @foreach ($templates as $key => $meta)
                                    <option value="{{ $key }}" @selected($selectedTemplate === $key)>{{ $meta['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Subject</label>
                        <input type="text" name="subject" value="{{ old('subject', $old['subject'] ?? $defaultSubject) }}"
                               class="mt-1 w-full rounded-xl border border-slate-200 text-sm"
                               placeholder="Leave blank to use the template default">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Audience</label>
                        <select name="audience" x-model="audience" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                            @foreach ($audienceOptions as $value => $label)
                                @continue($value === \App\Models\NewsletterCampaign::AUDIENCE_MANUAL_SELECTION)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div x-show="audience === 'historical_previous_plan'" x-cloak>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Previous membership plan code</label>
                        <select name="previous_plan_code" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                            <option value="">Select plan…</option>
                            @foreach ($planCodes as $code)
                                <option value="{{ $code }}" @selected($selectedPlan === $code)>{{ $code }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Matches historical members whose last or previous plan code equals this value.</p>
                    </div>

                    <div class="flex flex-wrap gap-2 pt-2">
                        <button type="submit"
                                class="rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:opacity-95">
                            Save draft
                        </button>
                        <button type="submit" formaction="{{ route('admin.newsletters.audience-count') }}" formmethod="GET"
                                class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            Count recipients
                        </button>
                    </div>
                </form>
            </div>

            <div class="space-y-4">
                <div class="hero-portal-panel p-4 sm:p-5">
                    <h2 class="text-sm font-semibold text-slate-900">Recipient count</h2>
                    @if ($audiencePreview)
                        <p class="mt-3 text-3xl font-bold tabular-nums text-slate-900">{{ number_format($audiencePreview['count']) }}</p>
                        <p class="mt-1 text-xs text-slate-500">Unique emails after excluding unsubscribed addresses.</p>
                        @if (count($audiencePreview['sample']))
                            <ul class="mt-4 space-y-2 text-xs text-slate-600">
                                @foreach ($audiencePreview['sample'] as $row)
                                    <li class="truncate">
                                        <span class="font-medium text-slate-800">{{ $row['email'] }}</span>
                                        <span class="text-slate-400">· {{ $row['source'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @else
                        <p class="mt-3 text-sm text-slate-500">Use “Count recipients” to see how many people this audience will reach.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-portal-layout>
