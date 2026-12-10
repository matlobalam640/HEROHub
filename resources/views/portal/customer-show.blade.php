<x-portal-layout>
    <div class="space-y-4">
        @include('portal.partials.module-page-header', [
            'title' => $customer->name ?: $customer->email,
            'eyebrow' => 'Customer',
            'capitalizeTitle' => false,
            'subtitle' => $customer->email,
            'metrics' => [
                ['label' => 'Memberships', 'value' => $memberships->count()],
                ['label' => 'Active', 'value' => $memberships->where('status', 'active')->count()],
                ['label' => 'Joined', 'value' => optional($customer->created_at)->format('M j, Y') ?? '—'],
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

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Account</div>
            </div>
            <dl class="divide-y divide-slate-100">
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500">Name</dt>
                    <dd class="text-sm font-medium text-slate-900">{{ $customer->name ?: '—' }}</dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500">Email</dt>
                    <dd class="text-sm font-medium text-slate-900">{{ $customer->email }}</dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500">Email verified</dt>
                    <dd class="text-sm font-medium text-slate-900">
                        {{ $customer->email_verified_at ? $customer->email_verified_at->format('M j, Y g:i A') : 'Not verified' }}
                    </dd>
                </div>
            </dl>
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Memberships</div>
                <div class="mt-1 text-xs text-slate-500">Plans linked to this portal login · open a row for full detail</div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Membership</th>
                            <th class="px-6 py-3">Primary member</th>
                            <th class="px-6 py-3">Plan</th>
                            <th class="px-6 py-3">Status</th>
                            <th class="px-6 py-3">Company</th>
                            <th class="px-6 py-3">Coverage</th>
                            <th class="px-6 py-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($memberships as $membership)
                            @php
                                $pm = $membership->primaryMember;
                                $primaryLabel = $pm ? trim($pm->first_name.' '.$pm->last_name) : null;
                            @endphp
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-6 py-3 font-mono text-xs font-semibold">
                                    <a href="{{ route('portal.membership.show', $membership) }}" class="text-hero-primary hover:underline">
                                        {{ $membership->membership_number }}
                                    </a>
                                </td>
                                <td class="px-6 py-3 text-slate-800">
                                    @if ($primaryLabel)
                                        <span class="font-medium">{{ $primaryLabel }}</span>
                                        @if ($pm?->email)
                                            <div class="mt-0.5 text-xs text-slate-500">{{ $pm->email }}</div>
                                        @endif
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-6 py-3 text-slate-700">{{ $membership->plan?->name ?? '—' }}</td>
                                <td class="px-6 py-3">
                                    @include('portal.partials.membership-status-badge', ['status' => $membership->status])
                                </td>
                                <td class="px-6 py-3 text-slate-600">
                                    @if ($membership->company)
                                        <a href="{{ route('admin.companies.show', $membership->company) }}" class="font-medium text-hero-primary hover:underline">
                                            {{ $membership->company->name }}
                                        </a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-3 text-slate-600">
                                    {{ $membership->coverage_starts_on?->format('M j, Y') ?? '—' }}
                                    <span class="text-slate-400">–</span>
                                    {{ $membership->coverage_ends_on?->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="px-6 py-3">
                                    <div class="flex flex-wrap gap-2">
                                        <a
                                            href="{{ route('portal.membership.show', $membership) }}"
                                            class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 shadow-sm hover:bg-slate-50"
                                        >
                                            Open
                                        </a>
                                        @if ($customer->email)
                                            <form method="POST" action="{{ route('portal.membership.resend-invite', $membership) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 shadow-sm hover:bg-slate-50">
                                                    Resend invite
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-8 text-center text-slate-500">
                                    No memberships linked to this customer account yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-portal-layout>
