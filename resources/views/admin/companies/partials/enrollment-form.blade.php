@php
    /** @var \App\Models\CompanyEnrollmentProfile|null $enrollmentProfile */
    $enrollmentProfile = $enrollmentProfile ?? null;
    $kind = $enrollmentProfile?->enrollment_kind ?: 'corporate';
    $submittedAt = $enrollmentProfile?->submitted_at ?? $enrollmentProfile?->small_business_submitted_at;
    $tiers = [
        'workplace' => 'Workplace',
        'manager' => 'Manager',
        'executive' => 'Executive',
    ];
@endphp

@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\OrganizationEnrollmentRequest>|null $orgLeads */
    $orgLeads = $orgLeads ?? collect();
@endphp

<div id="enrollment-form" class="space-y-4">
    @if (! empty($enrollmentLead) && ! empty($enrollmentPlans))
        @include('admin.organization-enrollment-requests.partials.plan-editor', [
            'enrollmentLead' => $enrollmentLead,
            'plans' => $enrollmentPlans,
            'canEditPlans' => ! empty($canEditCompanyEnrollment),
            'unpaidInvoice' => $unpaidEnrollmentInvoice ?? null,
            'formAction' => route('admin.companies.enrollment.update', $company),
            'saveLabel' => 'Save enrollment',
            'editorHint' => ! empty($canEditCompanyEnrollment)
                ? 'This enrollment is unpaid. Change the plans and employee counts here, then save. The unpaid invoice updates to match.'
                : 'Plans and employee counts lock after this enrollment is paid.',
            'taxRate' => \App\Support\TcaTax::rate($company),
        ])
    @endif

    @include('companies.partials.plan-employee-csvs', [
        'planEmployeeCsvs' => $planEmployeeCsvs ?? [],
        'downloadZipRoute' => route('admin.companies.drafts.plan-csvs.zip', $company),
        'downloadRoute' => fn (string $key) => route('admin.companies.drafts.plan-csvs.show', [$company, $key]),
    ])

    @if ($orgLeads->isNotEmpty())
        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Org enrollment lead</div>
                <p class="mt-1 text-xs text-slate-500">Website lead that converted into this company</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-6 py-2">Reference</th>
                            <th class="px-6 py-2">Contact</th>
                            <th class="px-6 py-2">Status</th>
                            <th class="px-6 py-2">Payment</th>
                            <th class="px-6 py-2">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($orgLeads as $lead)
                            <tr>
                                <td class="px-6 py-3">
                                    <a href="{{ route('admin.organization-enrollment-requests.show', $lead) }}" class="font-mono text-xs font-semibold text-hero-primary hover:underline">
                                        {{ $lead->reference }}
                                    </a>
                                    <div class="text-xs text-slate-500 capitalize">{{ str_replace('_', ' ', (string) $lead->segment) }}</div>
                                </td>
                                <td class="px-6 py-3">
                                    <div class="font-medium text-slate-900">{{ $lead->contact_name ?: '—' }}</div>
                                    <div class="text-xs text-slate-500">{{ $lead->contact_email }}</div>
                                </td>
                                <td class="px-6 py-3 capitalize text-slate-700">{{ str_replace('_', ' ', (string) $lead->status) }}</td>
                                <td class="px-6 py-3 capitalize text-slate-700">
                                    {{ str_replace('_', ' ', (string) ($lead->payment_preference ?: '—')) }}
                                    · {{ str_replace('_', ' ', (string) ($lead->payment_status ?: '—')) }}
                                </td>
                                <td class="px-6 py-3 tabular-nums text-slate-800">
                                    @if ($lead->total_amount !== null)
                                        ${{ number_format((float) $lead->total_amount, 2) }}
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="hero-portal-panel overflow-hidden">
    <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
        <div class="text-sm font-semibold text-slate-900">HR enrollment form</div>
        <p class="mt-1 text-xs text-slate-500">
            @if ($submittedAt)
                {{ str_replace('_', ' ', (string) $kind) }} · submitted {{ $submittedAt->format('M j, Y g:i A') }}
            @elseif ($enrollmentProfile)
                {{ str_replace('_', ' ', (string) $kind) }} · draft / incomplete
            @else
                No company enrollment form on file
            @endif
        </p>
    </div>

    @if (! $enrollmentProfile)
        <p class="px-6 py-6 text-sm text-slate-500">HR has not submitted a corporate or small-business enrollment form yet.</p>
    @else
        <dl class="divide-y divide-slate-100">
            @foreach ([
                'Business name' => $enrollmentProfile->business_name,
                'Contact' => trim(collect([
                    trim(($enrollmentProfile->contact_first_name ?? '').' '.($enrollmentProfile->contact_last_name ?? '')),
                    $enrollmentProfile->contact_position,
                    $enrollmentProfile->contact_phone,
                ])->filter()->implode(' · ')) ?: null,
                'Terms accepted' => optional($enrollmentProfile->terms_accepted_at)->format('M j, Y g:i A'),
                'Corporate submitted' => optional($enrollmentProfile->submitted_at)->format('M j, Y g:i A'),
                'Small business submitted' => optional($enrollmentProfile->small_business_submitted_at)->format('M j, Y g:i A'),
            ] as $label => $value)
                @if (filled($value))
                    <div class="flex flex-wrap items-start justify-between gap-2 px-6 py-3">
                        <dt class="text-sm text-slate-500">{{ $label }}</dt>
                        <dd class="max-w-xl text-right text-sm font-medium text-slate-900">{{ $value }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>

        @foreach ($tiers as $tierKey => $tierLabel)
            @php
                $rows = collect($enrollmentProfile->{$tierKey.'_enrollments'} ?? [])
                    ->filter(fn ($row) => is_array($row) && (
                        filled($row['first_name'] ?? null)
                        || filled($row['last_name'] ?? null)
                        || filled($row['plan_id'] ?? null)
                    ))
                    ->values();
            @endphp
            @if ($rows->isNotEmpty())
                <div class="border-t border-slate-100">
                    <div class="bg-slate-50 px-6 py-2 text-xs font-semibold uppercase tracking-wide text-slate-600">
                        {{ $tierLabel }} enrollments ({{ $rows->count() }})
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-white text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-6 py-2">Name</th>
                                    <th class="px-6 py-2">DOB</th>
                                    <th class="px-6 py-2">Plan ID</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($rows as $row)
                                    <tr>
                                        <td class="px-6 py-2 font-medium text-slate-900">
                                            {{ trim(($row['first_name'] ?? '').' '.($row['last_name'] ?? '')) ?: '—' }}
                                        </td>
                                        <td class="px-6 py-2 text-slate-700">{{ $row['date_of_birth'] ?? '—' }}</td>
                                        <td class="px-6 py-2 font-mono text-xs text-slate-700">{{ $row['plan_id'] ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endforeach
    @endif
    </div>
</div>
