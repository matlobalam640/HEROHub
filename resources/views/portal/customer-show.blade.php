<x-portal-layout>
    @php
        $primaryMember = $memberships
            ->map(fn ($m) => $m->primaryMember)
            ->filter()
            ->first();
        $payerPhone = $householdOrders->first()?->payer_phone
            ?: ($primaryMember?->phone ?? null);

        $submittedForms = $memberships->filter(fn ($m) => $m->enrollment_submitted_at || $m->coverageProfile)->count();
        $awaitingHousehold = $householdOrders->filter(fn ($o) => $o->isAwaitingPayment() || $o->status === \App\Models\HouseholdOrder::STATUS_DRAFT)->count();

        $accountErrors = $errors->hasAny(['name', 'email', 'phone']);
        $initialPanel = 'memberships';
        if ($accountErrors) {
            $initialPanel = 'account';
        } elseif (request()->query('panel') === 'account') {
            $initialPanel = 'account';
        } elseif (request()->query('panel') === 'household') {
            $initialPanel = 'household';
        } elseif (request()->query('panel') === 'enrollment') {
            $initialPanel = 'enrollment';
        } elseif ($awaitingHousehold > 0 && $memberships->isEmpty()) {
            $initialPanel = 'household';
        }
    @endphp

    <div
        class="space-y-4"
        x-data="{
            panel: @js($initialPanel),
            editingAccount: {{ $accountErrors ? 'true' : 'false' }},
            openPanel(name) {
                this.panel = name || 'memberships';
                if (name !== 'account') {
                    this.editingAccount = false;
                }
            },
            init() {
                const hash = window.location.hash || '';
                if (hash === '#enrollment-data' || hash.startsWith('#enrollment-form')) {
                    this.panel = 'enrollment';
                } else if (hash === '#household') {
                    this.panel = 'household';
                } else if (hash === '#account') {
                    this.panel = 'account';
                }
            },
        }"
    >
        @include('portal.partials.module-page-header', [
            'title' => $customer->name ?: $customer->email,
            'eyebrow' => 'Customer',
            'capitalizeTitle' => false,
            'subtitle' => $customer->email,
            'metrics' => [
                ['label' => 'Memberships', 'value' => $memberships->count()],
                ['label' => 'Packages', 'value' => $householdOrders->count()],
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

        <div class="hero-portal-panel overflow-hidden">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 bg-white px-4 pt-3 sm:px-5">
                <nav class="-mb-px flex flex-wrap gap-1" aria-label="Customer sections" role="tablist">
                    <button type="button"
                            role="tab"
                            @click="openPanel('memberships')"
                            :aria-selected="panel === 'memberships'"
                            class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                            :class="panel === 'memberships'
                                ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                        <i class="fa-solid fa-id-card text-xs opacity-70" aria-hidden="true"></i>
                        Memberships
                        @if ($memberships->isNotEmpty())
                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">{{ $memberships->count() }}</span>
                        @endif
                    </button>
                    <button type="button"
                            role="tab"
                            @click="openPanel('household')"
                            :aria-selected="panel === 'household'"
                            class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                            :class="panel === 'household'
                                ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                        <i class="fa-solid fa-people-roof text-xs opacity-70" aria-hidden="true"></i>
                        Household packages
                        @if ($householdOrders->isNotEmpty())
                            <span @class([
                                'rounded-md px-1.5 py-0.5 text-[10px] font-bold',
                                'bg-amber-100 text-amber-900' => $awaitingHousehold > 0,
                                'bg-slate-100 text-slate-700' => $awaitingHousehold === 0,
                            ])>{{ $householdOrders->count() }}</span>
                        @endif
                    </button>
                    <button type="button"
                            role="tab"
                            @click="openPanel('enrollment')"
                            :aria-selected="panel === 'enrollment'"
                            class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                            :class="panel === 'enrollment'
                                ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                        <i class="fa-solid fa-file-signature text-xs opacity-70" aria-hidden="true"></i>
                        Enrollment data
                        @if ($submittedForms > 0)
                            <span class="rounded-md bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800">{{ $submittedForms }}</span>
                        @endif
                    </button>
                    <button type="button"
                            role="tab"
                            @click="openPanel('account')"
                            :aria-selected="panel === 'account'"
                            class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                            :class="panel === 'account'
                                ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                        <i class="fa-solid fa-user text-xs opacity-70" aria-hidden="true"></i>
                        Account
                    </button>
                </nav>
            </div>
            <p class="bg-slate-50/80 px-4 py-2.5 text-xs text-slate-500 sm:px-5">
                Retail / household portal login. Only the selected tab’s content is shown below.
            </p>
        </div>

        {{-- Memberships --}}
        <div x-show="panel === 'memberships'" x-cloak class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="hero-panel-header flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Memberships</div>
                    <div class="mt-1 text-xs text-slate-500">Every membership on this portal login, with covered people</div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        href="{{ route('admin.enrollment.index', ['customer' => $customer->id]) }}"
                        class="rounded-lg bg-hero-primary px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-hero-primary-hover"
                    >
                        Add membership
                    </a>
                    <a
                        href="{{ route('admin.household-enrollment.index', ['customer' => $customer->id]) }}"
                        class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-800 shadow-sm hover:bg-slate-50"
                    >
                        Add household package
                    </a>
                </div>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse ($memberships as $membership)
                    @php
                        $pm = $membership->primaryMember;
                        $primaryLabel = $pm ? trim($pm->first_name.' '.$pm->last_name) : null;
                        $covered = collect();
                        foreach ($membership->members->sortByDesc('is_primary') as $member) {
                            $covered->push([
                                'name' => trim($member->first_name.' '.$member->last_name) ?: '—',
                                'dob' => $member->date_of_birth,
                                'sex' => $member->gender,
                                'role' => $member->is_primary ? 'Primary' : 'Member',
                                'contact' => trim(implode(' · ', array_filter([$member->email, $member->phone]))),
                            ]);
                        }
                        foreach ($membership->dependents->sortBy('id') as $dependent) {
                            $relationship = trim((string) ($dependent->relationship ?? ''));
                            $covered->push([
                                'name' => trim($dependent->first_name.' '.$dependent->last_name) ?: '—',
                                'dob' => $dependent->date_of_birth,
                                'sex' => $dependent->gender,
                                'role' => $relationship !== '' ? ucfirst($relationship) : 'Dependent',
                                'contact' => $dependent->phone ?: '',
                            ]);
                        }
                    @endphp
                    <div class="space-y-3 px-6 py-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <a href="{{ route('portal.membership.show', $membership) }}" class="font-mono text-sm font-semibold text-hero-primary hover:underline">
                                    {{ $membership->membership_number }}
                                </a>
                                <div class="mt-1 text-sm font-medium text-slate-900">
                                    {{ $membership->plan?->name ?? '—' }}
                                    @if ($membership->plan?->code)
                                        <span class="font-mono text-xs font-normal text-slate-500">({{ $membership->plan->code }})</span>
                                    @endif
                                </div>
                                <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                    @include('portal.partials.membership-status-badge', ['status' => $membership->status])
                                    @include('portal.partials.enrollment-form-status-badge', ['membership' => $membership])
                                    <span>
                                        Coverage
                                        {{ $membership->coverage_starts_on?->format('M j, Y') ?? '—' }}
                                        –
                                        {{ $membership->coverage_ends_on?->format('M j, Y') ?? '—' }}
                                    </span>
                                    @if ($membership->payment_billing_interval)
                                        <span>· Billing {{ $membership->payment_billing_interval }}</span>
                                    @endif
                                    @if ($membership->payment_total_amount)
                                        <span>· Paid ${{ number_format((float) $membership->payment_total_amount, 2) }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <a
                                    href="{{ route('portal.membership.show', $membership) }}"
                                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 shadow-sm hover:bg-slate-50"
                                >
                                    Open membership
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
                        </div>

                        @include('portal.partials.staff-membership-plan-form', [
                            'membership' => $membership,
                            'planChoices' => $planChoicesByMembership[$membership->id] ?? collect(),
                            'returnTo' => 'customer',
                            'compact' => true,
                        ])

                        @if ($membership->isAwaitingEmailPayment() && $membership->paymentUrl())
                            <x-copyable-link
                                :url="$membership->paymentUrl()"
                                label="Walk-in payment link"
                                :hint="$membership->paymentLinkIsExpired()
                                    ? 'This link has expired. Open the membership and resend the payment email for a fresh link.'
                                    : ('Copy for WhatsApp. Expires '.optional($membership->payment_link_expires_at)->format('M j, Y g:i A').'.')"
                            />
                        @endif

                        <dl class="grid gap-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                            <div>
                                <dt class="text-xs text-slate-500">Primary member</dt>
                                <dd class="font-medium text-slate-900">
                                    {{ $primaryLabel ?: '—' }}
                                    @if ($pm?->email)
                                        <div class="text-xs font-normal text-slate-500">{{ $pm->email }}</div>
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Company</dt>
                                <dd class="font-medium text-slate-900">
                                    @if ($membership->company)
                                        <a href="{{ route('admin.companies.show', $membership->company) }}" class="text-hero-primary hover:underline">
                                            {{ $membership->company->name }}
                                        </a>
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Salesperson</dt>
                                <dd class="font-medium text-slate-900">{{ $membership->partner?->name ?? '—' }}</dd>
                            </div>
                        </dl>

                        <div class="overflow-x-auto rounded-xl border border-slate-100">
                            <table class="min-w-full divide-y divide-slate-100 text-sm">
                                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="px-4 py-2">Covered person</th>
                                        <th class="px-4 py-2">Role</th>
                                        <th class="px-4 py-2">DOB</th>
                                        <th class="px-4 py-2">Sex</th>
                                        <th class="px-4 py-2">Contact</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 bg-white">
                                    @forelse ($covered as $person)
                                        <tr>
                                            <td class="px-4 py-2 font-medium text-slate-900">{{ $person['name'] }}</td>
                                            <td class="px-4 py-2 text-slate-700">{{ $person['role'] }}</td>
                                            <td class="px-4 py-2 text-slate-700">
                                                {{ optional($person['dob'])->format('M j, Y') ?? '—' }}
                                            </td>
                                            <td class="px-4 py-2 capitalize text-slate-700">
                                                {{ $person['sex'] ? ucfirst((string) $person['sex']) : '—' }}
                                            </td>
                                            <td class="px-4 py-2 text-slate-600">{{ $person['contact'] !== '' ? $person['contact'] : '—' }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="px-4 py-4 text-center text-slate-500">
                                                No covered people listed yet.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    <div class="px-6 py-8 text-center text-sm text-slate-500">
                        No memberships linked to this customer account yet.
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Household packages --}}
        <div x-show="panel === 'household'" x-cloak class="space-y-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Household packages</h2>
                <p class="mt-1 text-xs text-slate-500">Plans and covered people selected when this customer was enrolled</p>
            </div>

            @forelse ($householdOrders as $order)
                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div class="hero-panel-header flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                        <div>
                            <div class="text-sm font-semibold text-slate-900">
                                Package {{ $order->reference }}
                            </div>
                            <div class="mt-1 text-xs text-slate-500">
                                Created {{ optional($order->created_at)->format('M j, Y g:i A') ?? '—' }}
                                @if ($order->createdBy)
                                    · by {{ $order->createdBy->name ?: $order->createdBy->email }}
                                @endif
                            </div>
                        </div>
                        <div class="flex flex-wrap items-start justify-end gap-2">
                            @if ($order->isStaffEditable())
                                <a
                                    href="{{ route('admin.household-enrollment.edit', $order) }}"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-hero-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-hero-primary-hover"
                                >
                                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                    Edit package
                                </a>
                            @endif
                            @if ($order->status !== \App\Models\HouseholdOrder::STATUS_CANCELLED)
                                <a
                                    href="{{ route('admin.household-enrollment.invoice', $order) }}"
                                    data-no-page-loader
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:border-hero-primary hover:text-hero-primary"
                                >
                                    <i class="fa-solid fa-file-pdf text-red-600" aria-hidden="true"></i>
                                    Invoice PDF
                                </a>
                            @endif
                            <div class="text-right text-sm">
                                <div class="font-semibold capitalize text-slate-900">{{ str_replace('_', ' ', (string) $order->status) }}</div>
                                <div class="text-xs text-slate-500">
                                    {{ $order->payment_method ? ucfirst((string) $order->payment_method) : 'Payment' }}
                                    · {{ $order->payment_status ? str_replace('_', ' ', (string) $order->payment_status) : '—' }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <dl class="grid gap-0 divide-y divide-slate-100 sm:grid-cols-2 sm:divide-y-0">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-6 py-3 sm:border-r">
                            <dt class="text-sm text-slate-500">Payer</dt>
                            <dd class="text-sm font-medium text-slate-900">{{ $order->payerFullName() ?: '—' }}</dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-6 py-3">
                            <dt class="text-sm text-slate-500">Payer email</dt>
                            <dd class="text-sm font-medium text-slate-900">{{ $order->payer_email ?: '—' }}</dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-6 py-3 sm:border-r">
                            <dt class="text-sm text-slate-500">Payer phone</dt>
                            <dd class="text-sm font-medium text-slate-900">{{ $order->payer_phone ?: '—' }}</dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-6 py-3">
                            <dt class="text-sm text-slate-500">Paid at</dt>
                            <dd class="text-sm font-medium text-slate-900">
                                {{ optional($order->paid_at)->format('M j, Y g:i A') ?? '—' }}
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-6 py-3 sm:border-r">
                            <dt class="text-sm text-slate-500">Subtotal / tax / total</dt>
                            <dd class="text-sm font-medium text-slate-900">
                                ${{ number_format((float) $order->subtotal, 2) }}
                                · ${{ number_format((float) $order->tax_amount, 2) }}
                                · ${{ number_format((float) $order->total_amount, 2) }}
                                @if ($order->tax_exempt)
                                    <span class="ml-1 text-xs font-semibold text-amber-700">(tax exempt)</span>
                                @endif
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                            <dt class="text-sm text-slate-500">Payment reference</dt>
                            <dd class="text-sm font-medium text-slate-900">{{ $order->payment_reference ?: '—' }}</dd>
                        </div>
                    </dl>

                    @if ($order->isAwaitingPayment() && $order->paymentUrl())
                        <div class="border-t border-slate-100 px-6 py-4 space-y-3">
                            <x-copyable-link
                                :url="$order->paymentUrl()"
                                label="Payment link"
                                :hint="$order->paymentLinkIsExpired()
                                    ? 'This link has expired. Resend email below to generate a fresh link, then copy again.'
                                    : ('Share via WhatsApp or copy for the client. Expires '.optional($order->payment_link_expires_at)->format('M j, Y g:i A').'.')"
                            />
                            @if ($order->payment_method === 'email_link')
                                <form method="POST" action="{{ route('admin.household-enrollment.resend-payment-link', $order) }}">
                                    @csrf
                                    <button
                                        type="submit"
                                        class="inline-flex items-center justify-center gap-2 rounded-lg bg-[color:var(--hero-primary)] px-3 py-2 text-xs font-semibold text-white hover:opacity-95"
                                    >
                                        <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                                        Resend payment email (new link)
                                    </button>
                                </form>
                            @endif
                        </div>
                    @elseif ($order->isAwaitingPayment() && $order->payment_method === 'email_link')
                        <div class="border-t border-slate-100 px-6 py-4 space-y-2">
                            <p class="text-sm text-slate-600">No payment link on file yet.</p>
                            <form method="POST" action="{{ route('admin.household-enrollment.resend-payment-link', $order) }}">
                                @csrf
                                <button
                                    type="submit"
                                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-[color:var(--hero-primary)] px-3 py-2 text-xs font-semibold text-white hover:opacity-95"
                                >
                                    <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                                    Generate &amp; email payment link
                                </button>
                            </form>
                        </div>
                    @endif

                    @if ($order->notes)
                        <div class="border-t border-slate-100 px-6 py-3 text-sm text-slate-700">
                            <span class="font-semibold text-slate-900">Notes:</span>
                            <span class="whitespace-pre-wrap">{{ $order->notes }}</span>
                        </div>
                    @endif

                    <div class="border-t border-slate-100">
                        <div class="px-6 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Selected plans</div>
                        <div class="divide-y divide-slate-100">
                            @forelse ($order->lines as $line)
                                @php
                                    $people = collect($line->covered_people ?? []);
                                @endphp
                                <div class="space-y-3 px-6 py-4">
                                    <div class="flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div class="text-sm font-semibold text-slate-900">
                                                {{ $line->plan?->name ?? 'Plan' }}
                                                @if ($line->plan?->code)
                                                    <span class="font-mono text-xs font-normal text-slate-500">({{ $line->plan->code }})</span>
                                                @endif
                                            </div>
                                            <div class="mt-1 text-xs text-slate-500">
                                                Billing {{ $line->billing_interval ?: '—' }}
                                                · Auto-renew {{ $line->auto_renew ? 'yes' : 'no' }}
                                                · ${{ number_format((float) $line->line_total, 2) }}
                                            </div>
                                        </div>
                                        @if ($line->membership)
                                            <a href="{{ route('portal.membership.show', $line->membership) }}" class="text-xs font-semibold text-hero-primary hover:underline">
                                                {{ $line->membership->membership_number }}
                                            </a>
                                        @endif
                                    </div>

                                    <div class="overflow-x-auto rounded-xl border border-slate-100">
                                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                                <tr>
                                                    <th class="px-4 py-2">Covered person</th>
                                                    <th class="px-4 py-2">Relationship</th>
                                                    <th class="px-4 py-2">DOB</th>
                                                    <th class="px-4 py-2">Sex</th>
                                                    <th class="px-4 py-2">Contact</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100 bg-white">
                                                @forelse ($people as $person)
                                                    @php
                                                        $relationship = trim((string) ($person['relationship'] ?? $person['role'] ?? ''));
                                                        if (($person['is_primary'] ?? false) || in_array(strtolower($relationship), ['primary', 'member', ''], true)) {
                                                            $relationship = 'Primary';
                                                        }
                                                        $dob = $person['date_of_birth'] ?? null;
                                                        try {
                                                            $dobLabel = $dob ? \Illuminate\Support\Carbon::parse($dob)->format('M j, Y') : '—';
                                                        } catch (\Throwable) {
                                                            $dobLabel = $dob ?: '—';
                                                        }
                                                        $contactBits = array_filter([
                                                            $person['email'] ?? null,
                                                            $person['phone'] ?? null,
                                                        ]);
                                                    @endphp
                                                    <tr>
                                                        <td class="px-4 py-2 font-medium text-slate-900">
                                                            {{ trim(($person['first_name'] ?? '').' '.($person['last_name'] ?? '')) ?: '—' }}
                                                        </td>
                                                        <td class="px-4 py-2 capitalize text-slate-700">{{ $relationship !== '' ? $relationship : '—' }}</td>
                                                        <td class="px-4 py-2 text-slate-700">{{ $dobLabel }}</td>
                                                        <td class="px-4 py-2 capitalize text-slate-700">{{ $person['gender'] ?? '—' }}</td>
                                                        <td class="px-4 py-2 text-slate-600">{{ $contactBits !== [] ? implode(' · ', $contactBits) : '—' }}</td>
                                                    </tr>
                                                @empty
                                                    <tr>
                                                        <td colspan="5" class="px-4 py-4 text-center text-slate-500">No covered people recorded on this line.</td>
                                                    </tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @empty
                                <div class="px-6 py-6 text-sm text-slate-500">No plan lines on this package.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            @empty
                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white px-6 py-10 text-center text-sm text-slate-500 shadow-sm">
                    No household packages for this customer.
                </div>
            @endforelse
        </div>

        {{-- Enrollment data --}}
        <div x-show="panel === 'enrollment'" x-cloak id="enrollment-data" class="space-y-3">
            @php
                $lifecycle = app(\App\Services\MembershipLifecycleService::class);
                $pendingEnrollmentMemberships = $memberships->filter(
                    fn ($m) => ! $m->enrollment_submitted_at && (
                        $m->status === \App\Models\Membership::STATUS_PENDING_ENROLLMENT
                        || (bool) $m->paid_at
                        || $m->coverageProfile
                    )
                );
                $pendingActivationMemberships = $memberships->filter(
                    fn ($m) => in_array($m->status, [
                        \App\Models\Membership::STATUS_PENDING_ACTIVATION,
                        \App\Models\Membership::STATUS_SCHEDULED,
                    ], true)
                )->values();
                $activationNotices = $pendingActivationMemberships->mapWithKeys(
                    fn ($m) => [$m->id => $lifecycle->adminActivationStatusNotice($m)]
                )->filter();
                $activeWithoutEnrollment = $memberships->filter(
                    fn ($m) => ! $m->enrollment_submitted_at
                        && ! $m->coverageProfile
                        && in_array($m->status, [
                            \App\Models\Membership::STATUS_ACTIVE,
                            \App\Models\Membership::STATUS_EXPIRED,
                            \App\Models\Membership::STATUS_CANCELLED,
                        ], true)
                )->values();
            @endphp

            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Enrollment data</h2>
                    <p class="mt-0.5 text-sm text-slate-500">
                        Payment and coverage-form status for each membership
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($pendingEnrollmentMemberships->isNotEmpty())
                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-900 ring-1 ring-amber-200">
                            {{ $pendingEnrollmentMemberships->count() }} awaiting coverage submit
                        </span>
                    @endif
                    @if ($pendingActivationMemberships->isNotEmpty())
                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-900 ring-1 ring-sky-200">
                            {{ $pendingActivationMemberships->count() }} awaiting activation
                        </span>
                    @endif
                    @if ($activeWithoutEnrollment->isNotEmpty())
                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-slate-200">
                            {{ $activeWithoutEnrollment->count() }} active without form
                        </span>
                    @endif
                </div>
            </div>

            @if ($pendingEnrollmentMemberships->isNotEmpty())
                <div class="rounded-xl border border-amber-200 bg-amber-50/80 px-3.5 py-3 text-sm text-amber-950">
                    <p class="font-semibold">Pending enrollment</p>
                    <p class="mt-0.5 leading-relaxed text-amber-900/90">
                        Payment is complete (or a draft form is saved), but the member has not submitted the coverage form.
                        The mandatory waiting period and activation only start after they finish &amp; submit in the customer portal.
                    </p>
                    <ul class="mt-2 space-y-0.5 font-mono text-sm font-semibold text-amber-950">
                        @foreach ($pendingEnrollmentMemberships as $pendingMembership)
                            <li>
                                <a href="#enrollment-form-{{ $pendingMembership->id }}" class="hover:underline">
                                    {{ $pendingMembership->membership_number }}
                                </a>
                                — form {{ $pendingMembership->coverageProfile ? 'draft' : 'not started' }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($activeWithoutEnrollment->isNotEmpty())
                <div class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-3 text-sm text-slate-800">
                    <p class="font-semibold">Active without a coverage form</p>
                    <p class="mt-0.5 leading-relaxed text-slate-600">
                        These memberships are marked Active (or ended) but never completed the portal coverage form.
                        That usually means they were activated through USA Payments checkout, import, or a manual status change — not the enrollment waiting-period flow.
                        There is no submitted enrollment data to show.
                    </p>
                    <ul class="mt-2 space-y-1 text-sm text-slate-800">
                        @foreach ($activeWithoutEnrollment as $legacyMembership)
                            <li>
                                <a href="{{ route('portal.membership.show', $legacyMembership) }}" class="font-mono font-semibold text-hero-primary hover:underline">
                                    {{ $legacyMembership->membership_number }}
                                </a>
                                — {{ $legacyMembership->plan?->name ?? 'Plan' }}
                                · {{ str_replace('_', ' ', (string) $legacyMembership->status) }}
                                @if ($legacyMembership->billing_provider)
                                    · {{ str_replace('_', ' ', (string) $legacyMembership->billing_provider) }}
                                @endif
                                @if ($legacyMembership->coverage_starts_on || $legacyMembership->coverage_ends_on)
                                    · coverage
                                    {{ optional($legacyMembership->coverage_starts_on)->format('M j, Y') ?? '—' }}
                                    –
                                    {{ optional($legacyMembership->coverage_ends_on)->format('M j, Y') ?? '—' }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @foreach ($pendingActivationMemberships as $activationMembership)
                @php $activationNotice = $activationNotices->get($activationMembership->id); @endphp
                @if ($activationNotice)
                    <div class="space-y-1.5">
                        <p class="font-mono text-sm font-semibold text-slate-700">
                            <a href="#enrollment-form-{{ $activationMembership->id }}" class="text-hero-primary hover:underline">
                                {{ $activationMembership->membership_number }}
                            </a>
                        </p>
                        @include('portal.partials.membership-activation-status-notice', [
                            'membership' => $activationMembership,
                            'notice' => $activationNotice,
                        ])
                    </div>
                @endif
            @endforeach

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50/90 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-3 py-2.5">Membership</th>
                                <th class="px-3 py-2.5">Plan</th>
                                <th class="px-3 py-2.5">Payment</th>
                                <th class="px-3 py-2.5">Coverage form</th>
                                <th class="px-3 py-2.5">Source</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse ($memberships as $membership)
                                @php
                                    $formStatus = $membership->enrollment_submitted_at
                                        ? 'Submitted'
                                        : ($membership->coverageProfile ? 'Draft' : 'Not started');
                                    $formTone = $membership->enrollment_submitted_at
                                        ? 'bg-emerald-50 text-emerald-800 ring-emerald-200'
                                        : ($membership->coverageProfile
                                            ? 'bg-amber-50 text-amber-900 ring-amber-200'
                                            : 'bg-slate-100 text-slate-600 ring-slate-200');
                                    $paymentPaid = (bool) $membership->paid_at;
                                    $paymentAwaiting = ! $paymentPaid && $membership->isAwaitingEmailPayment();
                                    $paymentLabel = $paymentPaid
                                        ? 'Paid'
                                        : ($paymentAwaiting ? 'Awaiting payment' : str_replace('_', ' ', (string) $membership->status));
                                    $paymentTone = $paymentPaid
                                        ? 'bg-emerald-50 text-emerald-800 ring-emerald-200'
                                        : ($paymentAwaiting
                                            ? 'bg-amber-50 text-amber-900 ring-amber-200'
                                            : 'bg-slate-100 text-slate-700 ring-slate-200');
                                    $source = $membership->household_order_id
                                        ? 'Household'
                                        : ($membership->company_id ? 'Company' : 'Walk-in / retail');
                                @endphp
                                @php
                                    $activationNotice = $activationNotices->get($membership->id);
                                @endphp
                                <tr class="align-top hover:bg-slate-50/70">
                                    <td class="px-3 py-3">
                                        <a href="{{ route('portal.membership.show', $membership) }}#enrollment-form" class="font-mono text-sm font-semibold text-hero-primary hover:underline">
                                            {{ $membership->membership_number }}
                                        </a>
                                        <div class="mt-1">@include('portal.partials.membership-status-badge', ['status' => $membership->status])</div>
                                        @if ($activationNotice)
                                            <div class="mt-1 text-sm font-medium text-sky-800">{{ $activationNotice['activates_label'] }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-sm font-medium text-slate-800">{{ $membership->plan?->name ?? '—' }}</td>
                                    <td class="px-3 py-3">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ring-1 {{ $paymentTone }}">
                                            {{ $paymentLabel }}
                                        </span>
                                        @if ($membership->payment_total_amount)
                                            <div class="mt-1 text-sm tabular-nums text-slate-500">${{ number_format((float) $membership->payment_total_amount, 2) }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        <a href="#enrollment-form-{{ $membership->id }}" class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 {{ $formTone }} hover:opacity-90">
                                            {{ $formStatus }}
                                        </a>
                                        @if ($membership->enrollment_submitted_at)
                                            <div class="mt-1 text-sm text-slate-500">{{ $membership->enrollment_submitted_at->format('M j, Y') }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        <span class="inline-flex rounded-md bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">{{ $source }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-3 py-6 text-center text-sm text-slate-500">No memberships on this customer yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @foreach ($memberships as $membership)
                @include('portal.partials.membership-coverage-form', [
                    'membership' => $membership,
                    'coverageProfile' => $membership->coverageProfile,
                    'anchorId' => 'enrollment-form-'.$membership->id,
                    'panelTitle' => 'Coverage form',
                    'compact' => true,
                ])
            @endforeach
        </div>

        {{-- Account --}}
        <div x-show="panel === 'account'" x-cloak class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="hero-panel-header flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Account</div>
                <button
                    type="button"
                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-800 shadow-sm hover:bg-slate-50"
                    @click="editingAccount = ! editingAccount"
                    x-text="editingAccount ? 'Cancel' : 'Edit account'"
                ></button>
            </div>

            <form
                method="POST"
                action="{{ route('portal.customers.update', $customer) }}"
                class="space-y-4 px-6 py-4"
                x-show="editingAccount"
                x-cloak
            >
                @csrf
                @method('PATCH')
                <input type="hidden" name="panel" value="account">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="block text-sm font-medium text-slate-700">Name</label>
                        <input type="text" name="name" required value="{{ old('name', $customer->name) }}"
                               class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Email</label>
                        <input type="email" name="email" required value="{{ old('email', $customer->email) }}"
                               class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Phone</label>
                        <input type="text" name="phone" value="{{ old('phone', $payerPhone) }}"
                               class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm">
                    </div>
                </div>
                <button type="submit" class="rounded-xl bg-hero-primary px-4 py-2 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                    Save account
                </button>
            </form>

            <dl class="divide-y divide-slate-100" x-show="! editingAccount">
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500">Name</dt>
                    <dd class="text-sm font-medium text-slate-900">{{ $customer->name ?: '—' }}</dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500">Email</dt>
                    <dd class="text-sm font-medium text-slate-900">{{ $customer->email }}</dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500">Phone</dt>
                    <dd class="text-sm font-medium text-slate-900">{{ $payerPhone ?: '—' }}</dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="text-sm text-slate-500">Email verified</dt>
                    <dd class="text-sm font-medium text-slate-900">
                        {{ $customer->email_verified_at ? $customer->email_verified_at->format('M j, Y g:i A') : 'Not verified' }}
                    </dd>
                </div>
            </dl>
        </div>
    </div>
</x-portal-layout>
