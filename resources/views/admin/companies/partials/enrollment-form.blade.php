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

<div id="enrollment-form" class="hero-portal-panel overflow-hidden">
    <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
        <div class="text-sm font-semibold text-slate-900">Submitted enrollment form</div>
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
