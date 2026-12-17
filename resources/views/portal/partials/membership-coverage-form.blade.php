@php
    /** @var \App\Models\MembershipCoverageProfile|null $coverageProfile */
    $coverageProfile = $coverageProfile ?? null;
    $membership = $membership ?? null;
    $anchorId = $anchorId ?? 'enrollment-form';
    $panelTitle = $panelTitle ?? 'Submitted coverage form';
    $compact = (bool) ($compact ?? false);

    $scalarFields = [
        'Preferred coverage start' => optional($coverageProfile?->preferred_coverage_start_date)->toFormattedDateString(),
        'Emergency contact' => trim(collect([
            trim(($coverageProfile?->emergency_contact_first_name ?? '').' '.($coverageProfile?->emergency_contact_last_name ?? '')),
            $coverageProfile?->emergency_contact_relationship,
            $coverageProfile?->emergency_contact_phone,
            $coverageProfile?->emergency_contact_gender,
        ])->filter()->implode(' · ')) ?: null,
        'Notes' => $coverageProfile?->notes,
        'Insurance company' => $coverageProfile?->insurance_company,
        'Health plan provider' => $coverageProfile?->health_plan_provider,
        'Health insurer' => $coverageProfile?->health_insurer,
        'Policy number' => $coverageProfile?->insurance_policy_number,
        'Member ID' => $coverageProfile?->insurance_member_id,
        'Policy holder' => trim(collect([
            $coverageProfile?->insurance_policy_holder_name,
            $coverageProfile?->insurance_policy_holder_relationship,
        ])->filter()->implode(' · ')) ?: null,
        'Beneficiary' => trim(collect([
            $coverageProfile?->insurance_beneficiary_name,
            $coverageProfile?->insurance_beneficiary_relationship,
        ])->filter()->implode(' · ')) ?: null,
        'Provider phone' => $coverageProfile?->insurance_provider_phone,
        'Plan type' => $coverageProfile?->insurance_plan_type,
        'Insurance effective' => trim(collect([
            optional($coverageProfile?->insurance_effective_start)->toFormattedDateString(),
            optional($coverageProfile?->insurance_effective_end)->toFormattedDateString(),
        ])->filter()->implode(' – ')) ?: null,
        'Medevac max benefit' => $coverageProfile?->medevac_max_benefit,
        'Medevac policy #' => $coverageProfile?->medevac_policy_number,
        'Blood type' => $coverageProfile?->blood_type,
        'Allergies' => $coverageProfile?->allergies,
        'Chronic conditions' => $coverageProfile?->chronic_conditions,
        'Resident status' => $coverageProfile?->resident_status,
        'Height / weight' => trim(collect([
            $coverageProfile?->height,
            $coverageProfile?->weight,
            $coverageProfile?->measurement_unit,
        ])->filter()->implode(' / ')) ?: null,
        'Occupation' => $coverageProfile?->occupation,
        'Primary care provider' => $coverageProfile?->primary_care_provider,
        'Other medical info' => $coverageProfile?->other_medical_info,
        'Mailing address' => trim(collect([
            $coverageProfile?->mailing_street,
            $coverageProfile?->mailing_city,
            $coverageProfile?->mailing_state,
            $coverageProfile?->mailing_zip_code,
            $coverageProfile?->mailing_country,
        ])->filter()->implode(', ')) ?: null,
        'Passport issued by' => $coverageProfile?->passport_issued_by,
        'Applicant signature' => $coverageProfile?->applicant_signature,
        'Signature date' => optional($coverageProfile?->signature_date)->toFormattedDateString(),
        'Terms accepted' => optional($coverageProfile?->terms_accepted_at)->format('M j, Y g:i A'),
        'Photo ID on file' => $coverageProfile?->photo_id_path ? 'Yes' : null,
        'Passport on file' => $coverageProfile?->passport_path ? 'Yes' : null,
    ];

    $filledScalars = collect($scalarFields)->filter(fn ($value) => filled($value));
    $flags = collect($coverageProfile?->medical_condition_flags ?? [])->filter()->values();
    $questionnaire = collect($coverageProfile?->health_questionnaire ?? [])->filter(fn ($v) => filled($v));
    $tripDetails = collect($coverageProfile?->trip_details ?? [])->filter(fn ($v) => filled($v));
    $travelPrefs = collect($coverageProfile?->travel_preferences ?? [])->filter(fn ($v) => filled($v));
    $hasAny = $coverageProfile && (
        $filledScalars->isNotEmpty()
        || $flags->isNotEmpty()
        || $questionnaire->isNotEmpty()
        || $tripDetails->isNotEmpty()
        || $travelPrefs->isNotEmpty()
    );
@endphp

<div id="{{ $anchorId }}" @class([
    'overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm',
    'membership-show-panel' => ! $compact,
])>
    <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
        <div class="text-sm font-semibold text-slate-900">{{ $panelTitle }}</div>
        <div class="mt-1 text-xs text-slate-500">
            @if ($membership)
                <span class="font-mono text-slate-700">{{ $membership->membership_number }}</span>
                @if ($membership->plan?->name)
                    · {{ $membership->plan->name }}
                @endif
                ·
            @endif
            @if ($membership?->enrollment_submitted_at)
                Submitted {{ $membership->enrollment_submitted_at->format('M j, Y g:i A') }}
            @elseif ($hasAny)
                Draft / partial coverage information on file
            @else
                No coverage enrollment form submitted yet
            @endif
        </div>
    </div>

    @if (! $hasAny)
        <p class="px-6 py-6 text-sm text-slate-500">
            The member has not submitted coverage information yet.
        </p>
    @else
        <dl class="divide-y divide-slate-100">
            @foreach ($filledScalars as $label => $value)
                <div class="flex flex-wrap items-start justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500">{{ $label }}</dt>
                    <dd class="max-w-xl text-right text-sm font-medium text-slate-900 whitespace-pre-wrap">{{ $value }}</dd>
                </div>
            @endforeach
            @if ($flags->isNotEmpty())
                <div class="flex flex-wrap items-start justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500">Medical condition flags</dt>
                    <dd class="max-w-xl text-right text-sm font-medium text-slate-900">{{ $flags->implode(', ') }}</dd>
                </div>
            @endif
            @foreach ([
                'Health questionnaire' => $questionnaire,
                'Trip details' => $tripDetails,
                'Travel preferences' => $travelPrefs,
            ] as $sectionLabel => $section)
                @if ($section->isNotEmpty())
                    <div class="px-6 py-3">
                        <div class="text-sm text-slate-500">{{ $sectionLabel }}</div>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach ($section as $key => $value)
                                <li class="flex flex-wrap justify-between gap-2">
                                    <span class="capitalize text-slate-500">{{ str_replace('_', ' ', (string) $key) }}</span>
                                    <span class="font-medium text-right text-slate-900">
                                        @if (is_array($value))
                                            {{ collect($value)->filter()->implode(', ') }}
                                        @else
                                            {{ $value }}
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach
        </dl>
    @endif
</div>
