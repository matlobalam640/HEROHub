@php
    /** @var \App\Models\MembershipCoverageProfile|null $coverageProfile */
    $coverageProfile = $coverageProfile ?? null;
    $membership = $membership ?? null;
    $anchorId = $anchorId ?? 'enrollment-form';
    $panelTitle = $panelTitle ?? 'Submitted coverage form';
    $compact = (bool) ($compact ?? false);

    $humanize = static function (?string $value): ?string {
        if ($value === null || $value === '') {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (str_contains($trimmed, '_')) {
            return \Illuminate\Support\Str::of($trimmed)->replace('_', ' ')->title()->toString();
        }

        return $trimmed;
    };

    $sections = [
        'Coverage' => [
            'icon' => 'fa-calendar-check',
            'fields' => [
                'Preferred start' => optional($coverageProfile?->preferred_coverage_start_date)->format('M j, Y'),
                'Resident status' => $humanize($coverageProfile?->resident_status),
                'Occupation' => $coverageProfile?->occupation,
                'Mailing address' => trim(collect([
                    $coverageProfile?->mailing_street,
                    $coverageProfile?->mailing_city,
                    $coverageProfile?->mailing_state,
                    $coverageProfile?->mailing_zip_code,
                    $coverageProfile?->mailing_country,
                ])->filter()->implode(', ')) ?: null,
                'Notes' => $coverageProfile?->notes,
            ],
        ],
        'Emergency contact' => [
            'icon' => 'fa-phone',
            'fields' => [
                'Name' => trim(($coverageProfile?->emergency_contact_first_name ?? '').' '.($coverageProfile?->emergency_contact_last_name ?? '')) ?: null,
                'Relationship' => $humanize($coverageProfile?->emergency_contact_relationship),
                'Phone' => $coverageProfile?->emergency_contact_phone,
                'Gender' => $humanize($coverageProfile?->emergency_contact_gender),
            ],
        ],
        'Insurance' => [
            'icon' => 'fa-shield-halved',
            'fields' => [
                'Company' => $coverageProfile?->insurance_company,
                'Health plan provider' => $coverageProfile?->health_plan_provider,
                'Health insurer' => $coverageProfile?->health_insurer,
                'Policy number' => $coverageProfile?->insurance_policy_number,
                'Member ID' => $coverageProfile?->insurance_member_id,
                'Plan type' => $coverageProfile?->insurance_plan_type,
                'Provider phone' => $coverageProfile?->insurance_provider_phone,
                'Effective' => trim(collect([
                    optional($coverageProfile?->insurance_effective_start)->format('M j, Y'),
                    optional($coverageProfile?->insurance_effective_end)->format('M j, Y'),
                ])->filter()->implode(' – ')) ?: null,
                'Policy holder' => trim(collect([
                    $coverageProfile?->insurance_policy_holder_name,
                    $humanize($coverageProfile?->insurance_policy_holder_relationship),
                ])->filter()->implode(' · ')) ?: null,
                'Beneficiary' => trim(collect([
                    $coverageProfile?->insurance_beneficiary_name,
                    $humanize($coverageProfile?->insurance_beneficiary_relationship),
                ])->filter()->implode(' · ')) ?: null,
                'Medevac max benefit' => $coverageProfile?->medevac_max_benefit,
                'Medevac policy #' => $coverageProfile?->medevac_policy_number,
            ],
        ],
        'Medical' => [
            'icon' => 'fa-heart-pulse',
            'fields' => [
                'Blood type' => $humanize($coverageProfile?->blood_type),
                'Allergies' => $coverageProfile?->allergies,
                'Chronic conditions' => $coverageProfile?->chronic_conditions,
                'Height / weight' => trim(collect([
                    $coverageProfile?->height,
                    $coverageProfile?->weight,
                    $coverageProfile?->measurement_unit,
                ])->filter()->implode(' / ')) ?: null,
                'Primary care provider' => $coverageProfile?->primary_care_provider,
                'Other medical info' => $coverageProfile?->other_medical_info,
            ],
        ],
        'Documents & agreement' => [
            'icon' => 'fa-file-lines',
            'fields' => [
                'Photo ID on file' => $coverageProfile?->photo_id_path ? 'Yes' : null,
                'Passport on file' => $coverageProfile?->passport_path ? 'Yes' : null,
                'Passport issued by' => $coverageProfile?->passport_issued_by,
                'Applicant signature' => $coverageProfile?->applicant_signature,
                'Signature date' => optional($coverageProfile?->signature_date)->format('M j, Y'),
                'Terms accepted' => optional($coverageProfile?->terms_accepted_at)->format('M j, Y g:i A'),
            ],
        ],
    ];

    foreach ($sections as $name => $section) {
        $sections[$name]['fields'] = collect($section['fields'])->filter(fn ($value) => filled($value));
    }

    $flags = collect($coverageProfile?->medical_condition_flags ?? [])
        ->filter()
        ->map(fn ($flag) => $humanize(is_string($flag) ? $flag : (string) $flag))
        ->filter()
        ->values();
    $questionnaire = collect($coverageProfile?->health_questionnaire ?? [])->filter(fn ($v) => filled($v));
    $tripDetails = collect($coverageProfile?->trip_details ?? [])->filter(fn ($v) => filled($v));
    $travelPrefs = collect($coverageProfile?->travel_preferences ?? [])->filter(fn ($v) => filled($v));

    $hasSectionData = collect($sections)->contains(fn ($section) => $section['fields']->isNotEmpty());
    $hasAny = $coverageProfile && (
        $hasSectionData
        || $flags->isNotEmpty()
        || $questionnaire->isNotEmpty()
        || $tripDetails->isNotEmpty()
        || $travelPrefs->isNotEmpty()
    );

    $statusLabel = $membership?->enrollment_submitted_at
        ? 'Submitted'
        : ($hasAny ? 'Draft' : 'Not started');
    $statusTone = $membership?->enrollment_submitted_at
        ? 'bg-emerald-50 text-emerald-800 ring-emerald-200'
        : ($hasAny ? 'bg-amber-50 text-amber-900 ring-amber-200' : 'bg-slate-100 text-slate-600 ring-slate-200');

    $extraSections = collect([
        'Health questionnaire' => ['icon' => 'fa-clipboard-list', 'data' => $questionnaire],
        'Trip details' => ['icon' => 'fa-plane', 'data' => $tripDetails],
        'Travel preferences' => ['icon' => 'fa-suitcase', 'data' => $travelPrefs],
    ])->filter(fn ($meta) => $meta['data']->isNotEmpty());

    $openSections = [];
    foreach ($sections as $label => $section) {
        if ($section['fields']->isNotEmpty()) {
            $openSections[] = $label;
        }
    }
    if ($flags->isNotEmpty()) {
        $openSections[] = 'Medical condition flags';
    }
    // Keep long questionnaire/trip sections collapsed by default for density.
@endphp

<div
    id="{{ $anchorId }}"
    @class([
        'overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm',
        'membership-show-panel' => ! $compact,
    ])
    x-data="{
        open: @js(array_values($openSections)),
        toggle(name) {
            if (this.open.includes(name)) {
                this.open = this.open.filter((item) => item !== name);
            } else {
                this.open = [...this.open, name];
            }
        },
        isOpen(name) {
            return this.open.includes(name);
        },
    }"
>
    <div class="border-b border-slate-100 bg-slate-50/80 px-4 py-3 sm:px-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0 flex flex-wrap items-center gap-x-2 gap-y-1">
                <h3 class="text-sm font-semibold text-slate-900">{{ $panelTitle }}</h3>
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 {{ $statusTone }}">
                    {{ $statusLabel }}
                </span>
                @if ($membership)
                    <span class="font-mono text-[11px] font-semibold text-slate-600">{{ $membership->membership_number }}</span>
                    @if ($membership->plan?->name)
                        <span class="text-xs text-slate-500">{{ $membership->plan->name }}</span>
                    @endif
                @endif
                @if ($membership?->enrollment_submitted_at)
                    <span class="text-xs text-slate-500">{{ $membership->enrollment_submitted_at->format('M j, Y g:i A') }}</span>
                @elseif ($hasAny && ! $membership?->enrollment_submitted_at)
                    <span class="text-xs font-medium text-amber-800">Awaiting member to finish &amp; submit</span>
                @endif
            </div>
            @if ($compact && $membership)
                <a
                    href="{{ route('portal.membership.show', $membership) }}#enrollment-form"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-700 hover:text-[color:var(--hero-primary)]"
                >
                    Open membership
                    <i class="fa-solid fa-arrow-up-right-from-square text-[9px] opacity-70" aria-hidden="true"></i>
                </a>
            @endif
        </div>
    </div>

    @if (! $hasAny)
        <div class="px-4 py-6 text-center">
            <p class="text-sm font-medium text-slate-700">No coverage form yet</p>
            <p class="mt-0.5 text-xs text-slate-500">The member has not submitted coverage information.</p>
        </div>
    @else
        <div class="divide-y divide-slate-100">
            @foreach ($sections as $sectionLabel => $section)
                @continue($section['fields']->isEmpty())
                <section>
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 bg-white px-4 py-2 text-left hover:bg-slate-50/80 sm:px-5"
                        @click="toggle(@js($sectionLabel))"
                        :aria-expanded="isOpen(@js($sectionLabel)).toString()"
                    >
                        <span class="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <i class="fa-solid {{ $section['icon'] }} w-3.5 text-[10px] text-[color:var(--hero-primary)]" aria-hidden="true"></i>
                            {{ $sectionLabel }}
                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold normal-case tracking-normal text-slate-500">{{ $section['fields']->count() }}</span>
                        </span>
                        <i class="fa-solid fa-chevron-down text-[10px] text-slate-500 transition-transform" :class="isOpen(@js($sectionLabel)) ? 'rotate-180' : ''" aria-hidden="true"></i>
                    </button>
                    <div x-show="isOpen(@js($sectionLabel))" x-cloak class="border-t border-slate-100 bg-white px-4 pb-2.5 pt-1 sm:px-5">
                        <table class="w-full border-collapse text-left" style="table-layout: fixed;">
                            <colgroup>
                                <col style="width: 10rem;">
                                <col>
                            </colgroup>
                            <tbody>
                                @foreach ($section['fields'] as $label => $value)
                                    <tr class="border-b border-slate-100 last:border-b-0">
                                        <th scope="row" class="py-1.5 pr-3 align-middle text-[11px] font-medium text-slate-500" style="width: 10rem; white-space: nowrap; vertical-align: middle;">
                                            {{ $label }}
                                        </th>
                                        <td class="py-1.5 align-middle text-xs font-semibold text-slate-900" style="vertical-align: middle; word-break: break-word;">
                                            @if (in_array($label, ['Photo ID on file', 'Passport on file'], true) && $value === 'Yes')
                                                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-1.5 py-0.5 text-[11px] font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                                    <i class="fa-solid fa-check text-[9px]" aria-hidden="true"></i>
                                                    Yes
                                                </span>
                                            @else
                                                {{ $value }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach

            @if ($flags->isNotEmpty())
                <section>
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 bg-white px-4 py-2 text-left hover:bg-slate-50/80 sm:px-5"
                        @click="toggle('Medical condition flags')"
                        :aria-expanded="isOpen('Medical condition flags').toString()"
                    >
                        <span class="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <i class="fa-solid fa-flag w-3.5 text-[10px] text-[color:var(--hero-primary)]" aria-hidden="true"></i>
                            Medical condition flags
                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold normal-case tracking-normal text-slate-500">{{ $flags->count() }}</span>
                        </span>
                        <i class="fa-solid fa-chevron-down text-[10px] text-slate-500 transition-transform" :class="isOpen('Medical condition flags') ? 'rotate-180' : ''" aria-hidden="true"></i>
                    </button>
                    <div x-show="isOpen('Medical condition flags')" x-cloak class="flex flex-wrap gap-1.5 border-t border-slate-100 px-4 py-2 sm:px-5">
                        @foreach ($flags as $flag)
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-800">
                                {{ $flag }}
                            </span>
                        @endforeach
                    </div>
                </section>
            @endif

            @foreach ($extraSections as $sectionLabel => $meta)
                <section>
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 bg-white px-4 py-2 text-left hover:bg-slate-50/80 sm:px-5"
                        @click="toggle(@js($sectionLabel))"
                        :aria-expanded="isOpen(@js($sectionLabel)).toString()"
                    >
                        <span class="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-600">
                            <i class="fa-solid {{ $meta['icon'] }} w-3.5 text-[10px] text-[color:var(--hero-primary)]" aria-hidden="true"></i>
                            {{ $sectionLabel }}
                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold normal-case tracking-normal text-slate-500">{{ $meta['data']->count() }}</span>
                        </span>
                        <i class="fa-solid fa-chevron-down text-[10px] text-slate-500 transition-transform" :class="isOpen(@js($sectionLabel)) ? 'rotate-180' : ''" aria-hidden="true"></i>
                    </button>
                    <div x-show="isOpen(@js($sectionLabel))" x-cloak class="border-t border-slate-100 px-4 pb-2.5 pt-1 sm:px-5">
                        <table class="w-full border-collapse text-left" style="table-layout: fixed;">
                            <colgroup>
                                <col style="width: 10rem;">
                                <col>
                            </colgroup>
                            <tbody>
                                @foreach ($meta['data'] as $key => $value)
                                    <tr class="border-b border-slate-100 last:border-b-0">
                                        <th scope="row" class="py-1.5 pr-3 align-middle text-[11px] font-medium text-slate-500" style="width: 10rem; white-space: nowrap; vertical-align: middle;">
                                            {{ \Illuminate\Support\Str::of((string) $key)->replace('_', ' ')->title() }}
                                        </th>
                                        <td class="py-1.5 align-middle text-xs font-semibold text-slate-900" style="vertical-align: middle; word-break: break-word;">
                                            @if (is_array($value))
                                                {{ collect($value)->filter()->implode(', ') }}
                                            @else
                                                {{ $value }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</div>
