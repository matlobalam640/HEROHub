<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                @include('customer.membership.partials.portal-eyebrow')
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">My Membership</h1>
            </div>
            @if ($membership?->tax_exempt)
                <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">Tax exempt (TCA waived)</span>
            @endif
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                {{ session('status') }}
            </div>
        @endif

            @if(!$membership)
                <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="p-6 text-slate-900">
                        <div class="text-lg font-semibold">No membership found</div>
                        <p class="mt-1 text-slate-600">Once a membership is assigned to your account, it will appear here.</p>
                        <div class="mt-5 rounded-xl border border-slate-100 bg-slate-50 p-4 text-sm text-slate-600">
                            <p class="font-semibold text-slate-800">Try demo data</p>
                            <p class="mt-1">Sign in as <span class="font-mono text-xs font-semibold text-slate-800">customer1@demo.herohub.local</span> (password <span class="font-mono text-xs">password</span>) — that account already has a membership after seeding.</p>
                            <p class="mt-3">If you use <span class="font-mono text-xs font-semibold">admin@demo.herohub.local</span> or <span class="font-mono text-xs font-semibold">business@demo.herohub.local</span>, run <span class="font-mono text-xs">php artisan db:seed</span> so <span class="font-mono text-xs">BindDemoMembershipSeeder</span> can link a demo personal membership to that login.</p>
                            <p class="mt-2">Or set <span class="font-mono text-xs">HERO_BIND_MEMBERSHIP_EMAIL</span> in <span class="font-mono text-xs">.env</span> to your email and run <span class="font-mono text-xs">php artisan db:seed --class=BindDemoMembershipSeeder</span>.</p>
                            @if(auth()->user()->hasRole('business'))
                                <p class="mt-3 text-slate-700">For company HR: your <strong>My membership</strong> card reflects a membership tied to <em>this</em> login (<span class="font-mono text-xs">account_user_id</span>), separate from employees you manage under Company / HR.</p>
                            @endif
                        </div>
                    </div>
                </div>
            @else
                @php
                    $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
                    $householdMemberships = $householdMemberships ?? collect();
                    $showHouseholdWindow = $membership->household_order_id && $householdMemberships->isNotEmpty();
                    $incompleteHouseholdCount = $showHouseholdWindow
                        ? $householdMemberships->filter(fn ($hm) => ! \App\Support\CoverageProfileRequirement::isComplete($hm))->count()
                        : 0;
                @endphp

                @if($showHouseholdWindow)
                    <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-md shadow-slate-200/50 ring-1 ring-slate-100">
                        <div class="hero-panel-header flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-gradient-to-r from-slate-50 to-[color:var(--dashboard-gold-soft)] px-6 py-4">
                            <div>
                                <div class="text-sm font-semibold uppercase tracking-wide text-slate-900">Household package</div>
                                <div class="text-xs text-slate-500">
                                    Complete a separate enrollment for each plan under this login
                                    @if($householdOrder)
                                        · Ref <span class="font-mono">{{ $householdOrder->reference }}</span>
                                    @endif
                                </div>
                                @if($incompleteHouseholdCount > 0)
                                    <div class="mt-2 text-xs font-semibold text-amber-800">
                                        {{ $incompleteHouseholdCount }} plan{{ $incompleteHouseholdCount === 1 ? '' : 's' }} still need enrollment forms.
                                    </div>
                                @endif
                            </div>
                            @if($householdOrder)
                                <a href="{{ route('customer.membership.household-invoice') }}"
                                   data-no-page-loader
                                   class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary hover:text-hero-primary">
                                    <i class="fa-solid fa-file-pdf text-red-600" aria-hidden="true"></i>
                                    Combined invoice PDF
                                </a>
                            @endif
                        </div>
                        <div class="divide-y divide-slate-100">
                            @foreach($householdMemberships as $hm)
                                @php
                                    $hmPrimary = $hm->members->firstWhere('is_primary', true) ?? $hm->members->first();
                                    $covered = collect([$hmPrimary ? trim($hmPrimary->first_name.' '.$hmPrimary->last_name) : null])
                                        ->merge($hm->dependents->where('relationship', '!=', 'visitor')->map(fn ($d) => trim($d->first_name.' '.$d->last_name)))
                                        ->filter()
                                        ->implode(', ');
                                    $isSelected = (int) $hm->id === (int) $membership->id;
                                    $enrollmentComplete = \App\Support\CoverageProfileRequirement::isComplete($hm);
                                @endphp
                                <div class="flex flex-wrap items-start justify-between gap-3 px-6 py-4 {{ $isSelected ? 'bg-slate-50' : '' }}">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <div class="font-medium text-slate-900">{{ $hm->plan?->name ?? 'Plan' }}</div>
                                            @include('portal.partials.membership-status-badge', ['status' => $hm->status])
                                            @if($enrollmentComplete)
                                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Enrollment complete</span>
                                            @else
                                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-900">Enrollment needed</span>
                                            @endif
                                            @if($hm->auto_renew)
                                                <span class="text-xs font-semibold text-emerald-700">Auto-renew</span>
                                            @endif
                                        </div>
                                        <div class="mt-1 font-mono text-xs text-slate-500">{{ $hm->membership_number }}</div>
                                        <div class="mt-1 text-sm text-slate-600">{{ $covered !== '' ? $covered : '—' }}</div>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <a href="{{ route('customer.membership', ['membership' => $hm->id]) }}"
                                           class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:border-hero-primary hover:text-hero-primary">
                                            {{ $isSelected ? 'Viewing' : 'Select' }}
                                        </a>
                                        <a href="{{ route('customer.membership.coverage', ['membership' => $hm->id]) }}"
                                           class="rounded-lg bg-hero-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-hero-primary-hover">
                                            {{ $enrollmentComplete ? 'View coverage form' : 'Complete enrollment' }}
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($card)
                    <div id="digital-membership-card" class="scroll-mt-28 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-md shadow-slate-200/50 ring-1 ring-slate-100">
                        <div class="hero-panel-header border-b border-slate-100 bg-gradient-to-r from-slate-50 to-[color:var(--dashboard-gold-soft)] px-6 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <div class="text-sm font-semibold uppercase tracking-wide text-slate-900">Digital membership card</div>
                                    <div class="text-xs text-slate-500">Save or print — QR encodes your membership reference</div>
                                </div>
                                <a href="{{ route('customer.membership.card-pdf') }}"
                                   download
                                   data-no-page-loader
                                   class="inline-flex shrink-0 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:border-hero-primary hover:text-hero-primary">
                                    <i class="fa-solid fa-file-pdf text-red-600" aria-hidden="true"></i>
                                    Download PDF
                                </a>
                            </div>
                        </div>
                        <div class="p-6 text-slate-900">
                            <div class="max-w-md w-full">
                                <x-membership-digital-card :card="$card" compact />
                            </div>

                            @include('customer.membership.partials.auto-renew-panel')
                        </div>
                    </div>
                @else
                    <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-md shadow-slate-200/50 ring-1 ring-slate-100">
                        <div class="hero-panel-header border-b border-slate-100 bg-gradient-to-r from-slate-50 to-[color:var(--dashboard-gold-soft)] px-6 py-4">
                            <div class="text-sm font-semibold text-slate-900">Membership details</div>
                            <div class="text-xs text-slate-500">Linked to your login</div>
                        </div>
                        <div class="p-6 text-slate-900">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <div class="text-sm text-slate-600">Membership ID</div>
                                    <div class="font-mono text-lg">{{ $membership->membership_number }}</div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm text-slate-600">Status</div>
                                    @include('portal.partials.membership-status-badge', ['status' => $membership->status])
                                </div>
                            </div>

                            <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <div class="text-sm text-slate-600">Plan</div>
                                    <div class="font-medium">{{ $membership->plan?->name ?? '—' }}</div>
                                </div>
                                <div>
                                    <div class="text-sm text-slate-600">Coverage</div>
                                    <div class="font-medium">
                                        {{ $membership->coverage_starts_on?->format('Y-m-d') ?? '—' }}
                                        →
                                        {{ $membership->coverage_ends_on?->format('Y-m-d') ?? '—' }}
                                    </div>
                                </div>
                                @if($membership->enrollment_submitted_at)
                                    <div>
                                        <div class="text-sm text-slate-600">Enrollment completed</div>
                                        <div class="font-medium">{{ $membership->enrollment_submitted_at->format('M j, Y g:i A') }}</div>
                                    </div>
                                @endif
                                @if($membership->activation_scheduled_at && $membership->status !== 'active')
                                    <div>
                                        <div class="text-sm text-slate-600">Coverage activates</div>
                                        <div class="font-medium">{{ $membership->activation_scheduled_at->format('M j, Y g:i A') }}</div>
                                    </div>
                                @endif
                            </div>

                            <div class="mt-6">
                                <div class="text-sm text-slate-600">Primary member</div>
                                <div class="font-medium">
                                    {{ $primary ? $primary->first_name.' '.$primary->last_name : '—' }}
                                </div>
                                @if($primary)
                                    <div class="text-sm text-slate-600">{{ $primary->phone }}</div>
                                @endif
                            </div>

                            @if($membership->status === 'pending_enrollment')
                                <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                                    <p class="font-semibold">Complete enrollment to start your waiting period</p>
                                    <p class="mt-1">Payment alone does not activate coverage. The 120-hour wait begins only after you submit the coverage form.</p>
                                    <a href="{{ route('customer.membership.coverage', ['membership' => $membership->id]) }}" class="mt-2 inline-flex font-semibold text-[color:var(--hero-primary)] underline">Open coverage form</a>
                                </div>
                            @endif

                            @if($membership->isBenefitEligible())
                                <div class="mt-6 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800">
                                    <div class="font-semibold uppercase tracking-wide text-[color:var(--hero-primary)]">HERO 24/7 Emergency DISPATCH</div>
                                    <ul class="mt-2 space-y-1">
                                        <li>Natcom: <a class="font-semibold underline" href="tel:+50933334376">+509 3333 4376</a></li>
                                        <li>Digicel: <a class="font-semibold underline" href="tel:+50949224376">+509 4922 4376</a></li>
                                        <li>Emergency Short Code: <span class="font-semibold">*476</span></li>
                                    </ul>
                                </div>
                            @endif

                            @include('customer.membership.partials.auto-renew-panel')
                        </div>
                    </div>
                @endif
            @endif
    </div>
</x-portal-layout>
