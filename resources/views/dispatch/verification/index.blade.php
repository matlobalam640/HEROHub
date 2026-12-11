<x-portal-layout>
    <div class="space-y-6">
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Dispatch · Emergency verification</div>
                    <h1 class="hero-dispatch-hero__title">Coverage verification</h1>
                    <p class="hero-dispatch-hero__lead">Search the live membership database for instant confirmation of coverage during emergencies. Results reflect current plan and status in this system.</p>
                </div>
                <div class="hidden shrink-0 sm:block" aria-hidden="true">
                    <span class="hero-dispatch-hero__icon">
                        <i class="fa-solid fa-user-shield" aria-hidden="true"></i>
                    </span>
                </div>
            </div>
        </div>

        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Member lookup</div>
                <p class="mt-1 text-xs text-slate-600">Search by <strong>member name</strong> (given, family, or full name), <strong>membership ID</strong>, <strong>phone</strong>, <strong>company name</strong>, or a <strong>household / family member</strong> (spouse, child, visitor) on the plan.</p>
            </div>
            <div class="p-6">
                <form method="GET" action="{{ route('dispatch.verification') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-slate-700" for="q">Search</label>
                        <input
                            id="q"
                            name="q"
                            value="{{ $q }}"
                            autocomplete="off"
                            class="mt-1 block w-full rounded-xl border-slate-200 shadow-sm focus:border-hero-primary focus:ring-hero-primary"
                            placeholder="e.g. Maria Garcia, HERO-PR-ABC123, 555-0100, Acme Corp…"
                        />
                    </div>
                    <button type="submit" class="inline-flex justify-center rounded-xl bg-hero-primary px-5 py-2.5 text-sm font-semibold text-white shadow-hero-cta transition hover:bg-hero-primary-hover focus:outline-none focus:ring-2 focus:ring-hero-primary/35 focus:ring-offset-2">
                        <span class="mr-2"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i></span>
                        Verify coverage
                    </button>
                </form>

                @if (! $hasSearched)
                    <div class="hero-dispatch-empty mt-6">
                        <p class="font-semibold text-[color:var(--hero-primary)]">Enter a search term to load results</p>
                        <p class="mt-1 text-slate-600">For fastest verification, use the membership number from the ID card, or the account holder’s phone number. You can also find a plan by searching a dependent’s name.</p>
                    </div>
                @else
                    <div class="mt-6 overflow-x-auto rounded-xl border border-slate-200/80">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                                <tr>
                                    <x-listing-sort-th label="Membership ID" column="membership_number" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                                    <th class="px-4 py-3">Account holder</th>
                                    <th class="px-4 py-3">Phone</th>
                                    <th class="px-4 py-3">Membership type</th>
                                    <th class="px-4 py-3">Coverage level</th>
                                    <x-listing-sort-th label="Activation status" column="status" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                                    <th class="px-4 py-3">Eligible</th>
                                    <x-listing-sort-th label="Start date" column="starts_on" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                                    <x-listing-sort-th label="Expiration" column="ends_on" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                                    <th class="px-4 py-3">Company</th>
                                    <th class="px-4 py-3">Household</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white text-slate-900">
                                @forelse($memberships as $membership)
                                    @php
                                        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
                                        $plan = $membership->plan;
                                        $status = $membership->status;
                                        $eligible = $membership->isBenefitEligible();
                                        $statusClass = match ($status) {
                                            'active' => 'bg-[color:var(--hero-primary)] text-white ring-[color:var(--hero-primary)]',
                                            'pending_enrollment' => 'bg-amber-100 text-amber-900 ring-amber-500/20',
                                            'pending_activation' => 'bg-sky-100 text-sky-900 ring-sky-500/20',
                                            'scheduled' => 'bg-indigo-100 text-indigo-900 ring-indigo-500/20',
                                            'inactive' => 'bg-[color:var(--hero-secondary-soft)] text-[color:var(--hero-secondary-hover)] ring-[color:var(--hero-secondary-ring)]',
                                            'expired' => 'bg-slate-100 text-slate-700 ring-slate-500/15',
                                            'cancelled' => 'bg-[color:var(--hero-secondary-soft)] text-[color:var(--hero-secondary-hover)] ring-[color:var(--hero-secondary-ring)]',
                                            default => 'bg-slate-100 text-slate-700 ring-slate-500/15',
                                        };
                                        $statusLabel = $membership->statusLabel();
                                        $deps = $membership->dependents;
                                        $householdParts = $deps->map(function ($d) {
                                            $rel = $d->relationship ? ' ('.$d->relationship.')' : '';

                                            return trim($d->first_name.' '.$d->last_name).$rel;
                                        })->filter()->take(4);
                                    @endphp
                                    <tr class="align-top">
                                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-800">{{ $membership->membership_number }}</td>
                                        <td class="px-4 py-3">
                                            @if($primary)
                                                <span class="font-semibold text-slate-900">{{ $primary->first_name }} {{ $primary->last_name }}</span>
                                            @else
                                                <span class="text-slate-500">—</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $primary?->phone ?? '—' }}</td>
                                        <td class="px-4 py-3 text-slate-800">
                                            @if($plan)
                                                <span class="font-medium">{{ $plan->dispatchMembershipTypeLabel() }}</span>
                                                <div class="text-xs text-slate-500">{{ $plan->name }}</div>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-slate-800">
                                            {{ $plan ? $plan->dispatchCoverageLevelLabel() : '—' }}
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 {{ $statusClass }}">
                                                {{ $statusLabel }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3">
                                            @if($eligible)
                                                <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-900">Yes — ACTIVE</span>
                                            @else
                                                <span class="inline-flex rounded-full bg-rose-100 px-2.5 py-1 text-xs font-semibold text-rose-900">No</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ $membership->coverage_starts_on?->format('M j, Y') ?? '—' }}</td>
                                        <td class="whitespace-nowrap px-4 py-3 text-slate-700">{{ $membership->coverage_ends_on?->format('M j, Y') ?? '—' }}</td>
                                        <td class="max-w-[10rem] px-4 py-3 text-slate-700">{{ $membership->company?->name ?? '—' }}</td>
                                        <td class="max-w-[14rem] px-4 py-3 text-xs text-slate-600">
                                            @if($deps->isEmpty())
                                                —
                                            @else
                                                <span class="leading-relaxed">{{ $householdParts->join('; ') }}@if($deps->count() > 4) <span class="text-slate-400">(+{{ $deps->count() - 4 }} more)</span>@endif</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="px-4 py-10 text-center text-slate-600">No memberships match this search. Try membership number, another spelling, or company name.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4 flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                        <x-listing-per-page :default="$perPageDefault ?? 25" :paginator="$memberships" />
                        @if($memberships->hasPages())
                            <div>{{ $memberships->links() }}</div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-portal-layout>
