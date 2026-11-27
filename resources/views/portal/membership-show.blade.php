<x-portal-layout>
    <div class="space-y-4">
        @include('portal.partials.module-page-header', [
            'title' => $membership->membership_number,
            'eyebrow' => 'Membership',
            'capitalizeTitle' => false,
            'titleClass' => '!font-mono !font-semibold',
            'metrics' => [
                ['label' => 'Status', 'value' => ucfirst((string) $membership->status)],
                ['label' => 'Plan', 'value' => \Illuminate\Support\Str::limit($membership->plan?->name ?? '—', 24)],
                ['label' => 'Coverage ends', 'value' => optional($membership->coverage_ends_on)->toFormattedDateString() ?? '—'],
            ],
            'toolbarLink' => [
                'href' => route('portal.coming-soon', ['page' => 'customers']),
                'label' => 'Back to customers',
                'icon' => 'fa-solid fa-arrow-left',
            ],
        ])
        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('status') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                {{ $errors->first() }}
            </div>
        @endif

        @if($membership->accountUser)
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-700">
                    Account holder:
                    <span class="font-semibold text-[color:var(--hero-ink)]">{{ $membership->accountUser->name }}</span>
                    <span class="text-slate-500"> · </span>
                    <span class="font-medium text-slate-800">{{ $membership->accountUser->email }}</span>
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($membership->status === 'inactive' && ! $membership->company_id)
                        <form method="POST" action="{{ route('portal.membership.activate-manual', $membership) }}"
                              onsubmit="return confirm('Mark this walk-in as paid by cash/check? This activates coverage and emails portal credentials.')">
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-hero-primary-hover">
                                <i class="fa-solid fa-money-check-dollar" aria-hidden="true"></i>
                                Mark paid (cash/check) &amp; activate
                            </button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('portal.membership.resend-invite', $membership) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-sm hover:bg-slate-50">
                            <i class="fa-solid fa-paper-plane text-hero-primary" aria-hidden="true"></i>
                            Resend portal invite
                        </button>
                    </form>
                </div>
            </div>
        @endif

        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-md shadow-slate-200/50 ring-1 ring-slate-100 dark:border-slate-600/80 dark:bg-[#2f3349] dark:shadow-none dark:ring-slate-600/50">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4 dark:border-slate-600">
                <div class="text-sm font-semibold text-slate-800 dark:text-slate-100">Details</div>
            </div>
            <dl class="divide-y divide-slate-100 dark:divide-slate-600">
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500 dark:text-slate-400">Status</dt>
                    <dd class="text-sm font-medium text-slate-800 dark:text-slate-200">
                        @include('portal.partials.membership-status-badge', ['status' => $membership->status])
                    </dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500 dark:text-slate-400">Plan</dt>
                    <dd class="text-sm font-medium text-slate-800 dark:text-slate-200">{{ $membership->plan?->name ?? '—' }}</dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500 dark:text-slate-400">Company</dt>
                    <dd class="text-sm font-medium text-slate-800 dark:text-slate-200">{{ $membership->company?->name ?? '—' }}</dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500 dark:text-slate-400">Coverage</dt>
                    <dd class="text-sm font-medium text-slate-800 dark:text-slate-200">
                        {{ optional($membership->coverage_starts_on)->toFormattedDateString() ?? '—' }}
                        –
                        {{ optional($membership->coverage_ends_on)->toFormattedDateString() ?? '—' }}
                    </dd>
                </div>
            </dl>
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-md shadow-slate-200/50 ring-1 ring-slate-100 dark:border-slate-600/80 dark:bg-[#2f3349] dark:shadow-none dark:ring-slate-600/50">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4 dark:border-slate-600">
                <div class="text-sm font-semibold text-slate-800 dark:text-slate-100">Members</div>
                <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">People covered on this membership</div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-600">
                    <thead class="bg-slate-50 dark:bg-slate-800/60">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Member name</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">DOB</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Sex</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Role</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-600">
                        @forelse ($coveredPeople as $person)
                            <tr>
                                <td class="px-6 py-3 font-medium text-slate-900 dark:text-slate-100">{{ $person['name'] }}</td>
                                <td class="px-6 py-3 text-slate-700 dark:text-slate-300">
                                    {{ optional($person['dob'])->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="px-6 py-3 text-slate-700 dark:text-slate-300">
                                    {{ $person['sex'] ? ucfirst((string) $person['sex']) : '—' }}
                                </td>
                                <td class="px-6 py-3 text-slate-700 dark:text-slate-300">{{ $person['role'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-8 text-center text-slate-500 dark:text-slate-400">
                                    No members listed yet. DOB/sex appear after coverage details are completed.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-portal-layout>
