<x-portal-layout>
    @php
        $extendedForm = $usesVip10DayForm || $usesVipIndividualForm || $usesIndividualPlanForm;
        $pageClass = match (true) {
            $usesVip10DayForm => 'coverage-vip10-page',
            $usesVipIndividualForm => 'coverage-vip-page',
            $usesIndividualPlanForm => 'coverage-individual-plan-page',
            default => 'space-y-5',
        };
    @endphp
    <div class="w-full max-w-none {{ $pageClass }}">
        @unless ($extendedForm)
            <div>
                @include('customer.membership.partials.portal-eyebrow')
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">{{ $formTitle }}</h1>
                @unless ($usesFamilyForm)
                    <p class="mt-2 text-sm text-slate-600">{{ \App\Support\CoverageFormTranslations::en('individual_intro') }}</p>
                @endunless
            </div>
        @endunless

        @if ($membership->status === 'pending_enrollment' || ! $membership->enrollment_submitted_at)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                <p class="font-semibold">IMPORTANT – YOUR MEMBERSHIP COVERAGE START DATE</p>
                <p class="mt-1">Your HERO Client Rescue membership coverage will begin five days (120 hours) after you successfully complete this enrollment form. Payment alone does not activate your coverage. Emergency services and medical evacuations are not covered until your coverage officially becomes active.</p>
            </div>
        @endif

        @php
            $householdMemberships = $householdMemberships ?? collect();
            $otherHouseholdPlans = $householdMemberships->filter(fn ($hm) => (int) $hm->id !== (int) $membership->id);
        @endphp
        @if ($otherHouseholdPlans->isNotEmpty())
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-800">
                <p class="font-semibold">Household package — separate enrollment</p>
                <p class="mt-1">You are completing enrollment for <span class="font-semibold">{{ $plan?->name ?? 'this plan' }}</span> ({{ $membership->membership_number }}). Other plans in this package need their own forms:</p>
                <ul class="mt-2 space-y-1">
                    @foreach ($otherHouseholdPlans as $hm)
                        <li>
                            {{ $hm->plan?->name ?? 'Plan' }}
                            ·
                            @if (\App\Support\CoverageProfileRequirement::isComplete($hm))
                                <span class="font-semibold text-emerald-700">Enrollment complete</span>
                            @else
                                <a href="{{ route('customer.membership.coverage', ['membership' => $hm->id]) }}" class="font-semibold text-[color:var(--hero-primary)] underline">Complete enrollment</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('customer.membership', ['membership' => $membership->id]) }}" class="mt-2 inline-flex text-xs font-semibold text-slate-600 underline">Back to household package</a>
            </div>
        @endif

        @if (session('status'))
            <div class="rounded-xl border px-4 py-3 text-sm {{ $usesVip10DayForm ? 'coverage-vip10-alert border-green-300/40 bg-green-900/30 text-green-100' : 'border-green-200 bg-green-50 text-green-800' }} {{ ($usesVipIndividualForm || $usesIndividualPlanForm) ? 'coverage-vip-alert' : '' }}">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border px-4 py-3 text-sm {{ $usesVip10DayForm ? 'coverage-vip10-alert border-red-300/40 bg-red-900/30 text-red-100' : 'border-red-200 bg-red-50 text-red-800' }} {{ ($usesVipIndividualForm || $usesIndividualPlanForm) ? 'coverage-vip-alert' : '' }}">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($usesVip10DayForm)
            @include('customer.membership.partials.coverage-information-vip-10-day-form')
        @elseif ($usesVipIndividualForm)
            @include('customer.membership.partials.coverage-information-vip-individual-form')
        @elseif ($usesIndividualPlanForm)
            @include('customer.membership.partials.coverage-information-individual-plan-form')
        @elseif ($usesFamilyForm)
            @include('customer.membership.partials.coverage-information-family-form')
        @else
            @include('customer.membership.partials.coverage-information-individual-form')
        @endif
    </div>
</x-portal-layout>
