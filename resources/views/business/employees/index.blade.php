<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-sm font-medium text-hero-primary">Business / Corporate</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Employees</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $company->name }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('business.employees.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-3 py-2 text-xs font-semibold text-white shadow-sm hover:bg-hero-primary-hover">Add Employee</a>
                <a href="{{ route('business.portal') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary">← Portal</a>
                <a href="{{ route('business.billing.edit') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary">Billing</a>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        @include('companies.partials.plan-employee-csvs', [
            'planEmployeeCsvs' => $planEmployeeCsvs ?? [],
            'downloadZipRoute' => route('business.employees.plan-csvs.zip'),
            'downloadRoute' => fn (string $key) => route('business.employees.plan-csvs.show', $key),
            'uploadRoute' => route('business.employees.plan-csvs.import'),
        ])

        <style>
            .hero-coverage-filter a {
                display: inline-flex;
                align-items: center;
                border-radius: 9999px;
                padding: 0.25rem 0.75rem;
                font-size: 0.875rem;
                font-weight: 500;
                text-decoration: none;
                background-color: #f1f5f9;
                color: #334155;
                border: 1px solid rgb(226 232 240 / 0.85);
                transition: background-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
            }
            .hero-coverage-filter a:hover {
                background-color: #e2e8f0;
            }
            .hero-coverage-filter a[data-coverage-active] {
                background-color: #141d35;
                background-image: none;
                color: #fff !important;
                border-color: transparent;
                box-shadow: 0 6px 18px -8px rgba(40, 59, 105, 0.5);
            }
            .dark-theme .hero-coverage-filter a {
                background-color: #1e293b;
                color: #e2e8f0;
                border-color: #334155;
            }
            .dark-theme .hero-coverage-filter a:hover {
                background-color: #334155;
            }
            .dark-theme .hero-coverage-filter a[data-coverage-active] {
                background-color: #141d35;
                background-image: none;
                color: #fff !important;
                border-color: transparent;
            }
        </style>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <nav class="hero-coverage-filter flex flex-wrap gap-2" aria-label="Coverage filter">
                <a href="{{ route('business.employees.index', array_filter(['coverage' => 'all', 'q' => $search ?? null, 'sort' => $listingSort['sort'] ?? null, 'direction' => $listingSort['direction'] ?? null])) }}" @if ($filter === 'all') data-coverage-active @endif>All</a>
                <a href="{{ route('business.employees.index', array_filter(['coverage' => 'active', 'q' => $search ?? null, 'sort' => $listingSort['sort'] ?? null, 'direction' => $listingSort['direction'] ?? null])) }}" @if ($filter === 'active') data-coverage-active @endif>Active</a>
                <a href="{{ route('business.employees.index', array_filter(['coverage' => 'inactive', 'q' => $search ?? null, 'sort' => $listingSort['sort'] ?? null, 'direction' => $listingSort['direction'] ?? null])) }}" @if ($filter === 'inactive') data-coverage-active @endif>Inactive / expired</a>
            </nav>
            <x-listing-search
                :action="route('business.employees.index')"
                :value="$search ?? ''"
                placeholder="Search name, email, membership #, plan…"
                :preserve="['coverage' => $filter]"
            />
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-900">Listed employees</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <x-listing-sort-th class="text-left" label="Employee" column="membership_number" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <th class="px-4 py-3 text-left">Plan</th>
                            <x-listing-sort-th class="text-left" label="Status" column="status" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($employees as $m)
                            @php
                                $mem = $m->members->firstWhere('is_primary', true) ?? $m->members->first();
                                $inviteEligible = (bool) $m->plan?->requiresPrivateEnrollmentInvitation();
                                $latestInvite = $m->enrollmentInvitations->first();
                                $openInvite = $m->enrollmentInvitations->first(fn ($inv) => $inv->isOpen());
                                $inviteSent = (bool) ($openInvite?->sent_at ?? $latestInvite?->sent_at);
                            @endphp
                            <tr class="align-top">
                                <td class="px-4 py-3">
                                    <a href="{{ route('business.employees.edit', $m) }}" class="font-medium text-slate-900 hover:text-hero-primary hover:underline">
                                        {{ $mem ? $mem->first_name.' '.$mem->last_name : '—' }}
                                    </a>
                                    <div class="text-xs text-slate-500">{{ $mem?->email ?? '—' }}</div>
                                    <div class="text-xs text-slate-500">DOB: {{ $mem?->date_of_birth?->format('Y-m-d') ?? '—' }}</div>
                                    @if ($mem?->position)
                                        <div class="text-xs text-slate-500">Position: {{ $mem->position }}</div>
                                    @endif
                                    @if ($mem?->duty_station)
                                        <div class="text-xs text-slate-500">Duty station: {{ $mem->duty_station }}</div>
                                    @endif
                                    <div class="font-mono text-xs text-slate-400">{{ $m->membership_number }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-700">
                                    {{ $m->plan?->portalSelectLabel() ?? $m->plan?->name ?? '—' }}
                                    @if ($m->plan?->isExcludedFromPrivateEnrollmentInvitation())
                                        <div class="mt-1 text-xs text-slate-500">Workplace process (no private invite)</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="mb-1.5">@include('portal.partials.membership-status-badge', ['status' => $m->status])</div>
                                    @if ($m->status === \App\Models\Membership::STATUS_PENDING_ENROLLMENT && $inviteEligible)
                                        <div class="text-[11px] text-amber-800">
                                            @if ($inviteSent)
                                                Invite sent{{ $openInvite?->sent_at ? ' · '.$openInvite->sent_at->format('M j') : '' }}
                                            @elseif ($openInvite)
                                                Invite ready (not emailed)
                                            @else
                                                Awaiting enrollment invite
                                            @endif
                                        </div>
                                    @elseif ($m->status === \App\Models\Membership::STATUS_PENDING_ENROLLMENT)
                                        <div class="text-[11px] text-amber-800">Awaiting enrollment</div>
                                    @endif
                                    @if ($m->coverageProfile?->preferred_coverage_start_date)
                                        <div class="mt-1 text-[11px] text-sky-800">
                                            Requested start {{ $m->coverageProfile->preferred_coverage_start_date->format('M j, Y') }}
                                        </div>
                                    @endif
                                    <form method="POST" action="{{ route('business.employees.status', $m) }}" class="mt-1.5">
                                        @csrf
                                        @method('PATCH')
                                        <select name="status" class="rounded-lg border-slate-300 text-xs" onchange="this.form.submit()">
                                            @foreach(['pending_enrollment','pending_activation','scheduled','active','inactive','expired','cancelled'] as $st)
                                                <option value="{{ $st }}" @selected($m->status === $st)>{{ str_replace('_', ' ', ucfirst($st)) }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="flex flex-col items-end gap-2">
                                        @if ($inviteEligible && $m->status === \App\Models\Membership::STATUS_PENDING_ENROLLMENT && ! $m->enrollment_submitted_at)
                                            <form method="POST" action="{{ route('business.employees.send-enrollment', $m) }}">
                                                @csrf
                                                <button
                                                    type="submit"
                                                    class="inline-flex items-center gap-1.5 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-xs font-semibold text-amber-950 shadow-sm hover:border-amber-300"
                                                >
                                                    <i class="fa-solid fa-paper-plane text-amber-700" aria-hidden="true"></i>
                                                    {{ $inviteSent || $openInvite ? 'Resend enrollment form' : 'Send enrollment form' }}
                                                </button>
                                            </form>
                                        @endif
                                        <a
                                            href="{{ route('business.employees.edit', $m) }}"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 shadow-sm hover:border-hero-primary hover:text-hero-primary"
                                        >
                                            <i class="fa-solid fa-pen text-hero-primary" aria-hidden="true"></i>
                                            Edit details
                                        </a>
                                        <a
                                            href="{{ route('business.employees.card-pdf', $m) }}"
                                            data-no-page-loader
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 shadow-sm hover:border-hero-primary hover:text-hero-primary"
                                        >
                                            <i class="fa-solid fa-id-card text-hero-primary" aria-hidden="true"></i>
                                            Download card
                                        </a>
                                        <form method="POST" action="{{ route('business.employees.destroy', $m) }}" data-swal-confirm="This will remove the employee and their membership coverage for your company." data-swal-title="Remove employee?" data-swal-confirm-text="Remove employee" data-swal-cancel-text="Cancel">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-red-700 hover:underline">Remove</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-slate-500">
                                    No employees match this filter.
                                    <a href="{{ route('business.employees.create') }}" class="ml-1 font-semibold text-hero-primary hover:underline">Add Employee</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-portal-layout>
