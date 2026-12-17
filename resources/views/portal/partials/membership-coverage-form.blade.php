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
@endphp

<div id="{{ $anchorId }}" @class([
    'overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm',
    'membership-show-panel' => ! $compact,
])>
    <div class="border-b border-slate-100 bg-gradient-to-r from-slate-50 via-white to-[color:var(--hero-primary-soft)]/40 px-5 py-4 sm:px-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm font-semibold text-slate-900">{{ $panelTitle }}</h3>
                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 {{ $statusTone }}">
                        {{ $statusLabel }}
                    </span>
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                    @if ($membership)
                        <span class="font-mono font-semibold text-slate-700">{{ $membership->membership_number }}</span>
                        @if ($membership->plan?->name)
                            <span class="text-slate-300" aria-hidden="true">·</span>
                            <span>{{ $membership->plan->name }}</span>
                        @endif
                    @endif
                    @if ($membership?->enrollment_submitted_at)
                        <span class="text-slate-300" aria-hidden="true">·</span>
                        <span>{{ $membership->enrollment_submitted_at->format('M j, Y g:i A') }}</span>
                    @endif
                </div>
            </div>
            @if ($compact && $membership)
                <a
                    href="{{ route('portal.membership.show', $membership) }}#enrollment-form"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 shadow-sm hover:border-[color:var(--hero-primary)]/30 hover:text-[color:var(--hero-primary)]"
                >
                    Open membership
                    <i class="fa-solid fa-arrow-up-right-from-square text-[10px] opacity-70" aria-hidden="true"></i>
                </a>
            @endif
        </div>
    </div>

    @if (! $hasAny)
        <div class="px-6 py-10 text-center">
            <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
            </div>
            <p class="mt-3 text-sm font-medium text-slate-700">No coverage form yet</p>
            <p class="mt-1 text-xs text-slate-500">The member has not submitted coverage information.</p>
        </div>
    @else
        <div class="space-y-4 p-4 sm:p-5">
            @foreach ($sections as $sectionLabel => $section)
                @continue($section['fields']->isEmpty())
                <section class="rounded-xl border border-slate-200/80 bg-slate-50/60">
                    <div class="flex items-center gap-2 border-b border-slate-200/70 px-4 py-2.5">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-white text-[color:var(--hero-primary)] shadow-sm ring-1 ring-slate-200/80">
                            <i class="fa-solid {{ $section['icon'] }} text-[11px]" aria-hidden="true"></i>
                        </span>
                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-600">{{ $sectionLabel }}</h4>
                    </div>
                    <div class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($section['fields'] as $label => $value)
                            <div @class([
                                'rounded-lg bg-white px-3 py-2.5 ring-1 ring-slate-200/70',
                                'sm:col-span-2 lg:col-span-3' => in_array($label, ['Mailing address', 'Notes', 'Other medical info', 'Chronic conditions', 'Allergies'], true),
                            ])>
                                <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</div>
                                <div class="mt-1 text-sm font-medium leading-snug text-slate-900 whitespace-pre-wrap">
                                    @if (in_array($label, ['Photo ID on file', 'Passport on file'], true) && $value === 'Yes')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                            <i class="fa-solid fa-check text-[10px]" aria-hidden="true"></i>
                                            Yes
                                        </span>
                                    @else
                                        {{ $value }}
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach

            @if ($flags->isNotEmpty())
                <section class="rounded-xl border border-slate-200/80 bg-slate-50/60">
                    <div class="flex items-center gap-2 border-b border-slate-200/70 px-4 py-2.5">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-white text-[color:var(--hero-primary)] shadow-sm ring-1 ring-slate-200/80">
                            <i class="fa-solid fa-flag text-[11px]" aria-hidden="true"></i>
                        </span>
                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-600">Medical condition flags</h4>
                    </div>
                    <div class="flex flex-wrap gap-2 p-4">
                        @foreach ($flags as $flag)
                            <span class="inline-flex items-center rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-slate-800 ring-1 ring-slate-200">
                                {{ $flag }}
                            </span>
                        @endforeach
                    </div>
                </section>
            @endif

            @foreach ([
                'Health questionnaire' => ['icon' => 'fa-clipboard-list', 'data' => $questionnaire],
                'Trip details' => ['icon' => 'fa-plane', 'data' => $tripDetails],
                'Travel preferences' => ['icon' => 'fa-suitcase', 'data' => $travelPrefs],
            ] as $sectionLabel => $meta)
                @continue($meta['data']->isEmpty())
                <section class="rounded-xl border border-slate-200/80 bg-slate-50/60">
                    <div class="flex items-center gap-2 border-b border-slate-200/70 px-4 py-2.5">
                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-white text-[color:var(--hero-primary)] shadow-sm ring-1 ring-slate-200/80">
                            <i class="fa-solid {{ $meta['icon'] }} text-[11px]" aria-hidden="true"></i>
                        </span>
                        <h4 class="text-xs font-semibold uppercase tracking-wide text-slate-600">{{ $sectionLabel }}</h4>
                    </div>
                    <div class="grid gap-3 p-4 sm:grid-cols-2">
                        @foreach ($meta['data'] as $key => $value)
                            <div class="rounded-lg bg-white px-3 py-2.5 ring-1 ring-slate-200/70">
                                <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    {{ \Illuminate\Support\Str::of((string) $key)->replace('_', ' ')->title() }}
                                </div>
                                <div class="mt-1 text-sm font-medium text-slate-900">
                                    @if (is_array($value))
                                        {{ collect($value)->filter()->implode(', ') }}
                                    @else
                                        {{ $value }}
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</div>
