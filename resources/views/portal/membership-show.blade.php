<x-portal-layout>
    <style>
        /* Force readable contrast even if OS dark mode flips Tailwind dark: utilities. */
        .membership-show-panel {
            background: #ffffff !important;
            color: #0f172a !important;
            border-color: #e2e8f0 !important;
        }
        .membership-show-panel .membership-show-label {
            color: #64748b !important;
        }
        .membership-show-panel .membership-show-value {
            color: #0f172a !important;
        }
        .membership-show-panel .membership-show-muted {
            color: #64748b !important;
        }
        .membership-show-panel thead th {
            color: #64748b !important;
            background: #f8fafc !important;
        }
    </style>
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
                'href' => $membership->accountUser
                    ? route('portal.customers.show', $membership->accountUser)
                    : route('portal.coming-soon', ['page' => 'customers']),
                'label' => $membership->accountUser ? 'Back to customer' : 'Back to customers',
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

        @include('portal.partials.membership-activation-status-notice', ['membership' => $membership])

        @if($membership->accountUser || $membership->status === 'active' || $membership->canCancelSubscription() || $membership->canCancelMembership())
            <div class="flex flex-wrap items-center justify-between gap-3">
                @if($membership->accountUser)
                    <p class="text-sm text-slate-700">
                        Account holder:
                        <span class="font-semibold text-[color:var(--hero-primary)]">{{ $membership->accountUser->name }}</span>
                        <span class="text-slate-500"> · </span>
                        <span class="font-medium text-slate-800">{{ $membership->accountUser->email }}</span>
                    </p>
                @else
                    <p class="text-sm text-slate-700">Membership actions</p>
                @endif
                <div class="flex flex-wrap items-center gap-2">
                    @if ($membership->status === 'inactive' && ! $membership->company_id)
                        <form
                            method="POST"
                            action="{{ route('portal.membership.activate-manual', $membership) }}"
                            data-swal-title="Mark paid and activate?"
                            data-swal-confirm="Mark this walk-in as paid by cash/check? This activates coverage and emails portal credentials."
                            data-swal-confirm-text="Yes, mark paid"
                            data-swal-cancel-text="Cancel"
                        >
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-hero-primary-hover">
                                <i class="fa-solid fa-money-check-dollar" aria-hidden="true"></i>
                                Mark paid (cash/check) &amp; activate
                            </button>
                        </form>
                    @endif
                    @if ($membership->accountUser)
                        <form method="POST" action="{{ route('portal.membership.resend-invite', $membership) }}">
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-sm hover:bg-slate-50">
                                <i class="fa-solid fa-paper-plane text-hero-primary" aria-hidden="true"></i>
                                Resend portal invite
                            </button>
                        </form>
                    @endif
                    @if ($membership->status === 'active')
                        <form method="POST" action="{{ route('portal.membership.resend-activation', $membership) }}">
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-sm hover:bg-slate-50">
                                <i class="fa-solid fa-envelope text-hero-primary" aria-hidden="true"></i>
                                Send activation email
                            </button>
                        </form>
                    @endif
                    @if ($membership->canCancelMembership())
                        <form
                            method="POST"
                            action="{{ route('portal.membership.cancel', $membership) }}"
                            data-swal-title="Cancel this membership?"
                            data-swal-confirm="This ends coverage now and stops recurring billing. It does not refund past payments. After it is cancelled, add a new membership for this customer."
                            data-swal-confirm-text="Cancel membership"
                            data-swal-cancel-text="Keep membership"
                        >
                            @csrf
                            <input type="hidden" name="return_to" value="membership">
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-red-200 bg-white px-3 py-2 text-sm font-semibold text-red-700 shadow-sm hover:bg-red-50">
                                Cancel membership
                            </button>
                        </form>
                    @endif
                    @if ($membership->canCancelSubscription())
                        <form
                            method="POST"
                            action="{{ route('portal.membership.cancel-subscription', $membership) }}"
                            data-swal-title="Cancel subscription?"
                            data-swal-confirm="This stops auto-renew and cancels the recurring payment. Coverage stays active until the current end date."
                            data-swal-confirm-text="Yes, cancel subscription"
                            data-swal-cancel-text="Keep subscription"
                        >
                            @csrf
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-red-200 bg-white px-3 py-2 text-sm font-semibold text-red-700 shadow-sm hover:bg-red-50">
                                Cancel subscription
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @endif

        <div class="membership-show-panel overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Details</div>
            </div>
            <dl class="divide-y divide-slate-100">
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="membership-show-label text-sm">Status</dt>
                    <dd class="membership-show-value text-sm font-medium">
                        @include('portal.partials.membership-status-badge', ['status' => $membership->status])
                    </dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="membership-show-label text-sm">Enrollment form</dt>
                    <dd class="membership-show-value text-sm font-medium">
                        @include('portal.partials.enrollment-form-status-badge', ['membership' => $membership])
                        @if ($membership->enrollment_submitted_at)
                            <span class="membership-show-muted ml-2 text-xs">{{ $membership->enrollment_submitted_at->format('M j, Y') }}</span>
                        @endif
                    </dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="membership-show-label text-sm">Plan</dt>
                    <dd class="membership-show-value text-sm font-medium">{{ $membership->plan?->name ?? '—' }}</dd>
                </div>
                <div class="px-6 py-4" id="change-plan">
                    @include('portal.partials.staff-membership-plan-form', [
                        'membership' => $membership,
                        'planChoices' => $planChoices ?? collect(),
                        'returnTo' => 'membership',
                        'showCancel' => false,
                    ])
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="membership-show-label text-sm">Company</dt>
                    <dd class="membership-show-value text-sm font-medium">{{ $membership->company?->name ?? '—' }}</dd>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                    <dt class="membership-show-label text-sm">Coverage</dt>
                    <dd class="membership-show-value text-sm font-medium">
                        {{ optional($membership->coverage_starts_on)->toFormattedDateString() ?? '—' }}
                        –
                        {{ optional($membership->coverage_ends_on)->toFormattedDateString() ?? '—' }}
                    </dd>
                </div>
                @if ($membership->enrollment_payment_method)
                    <div class="flex flex-wrap items-center justify-between gap-2 px-6 py-3">
                        <dt class="membership-show-label text-sm">Enrollment payment</dt>
                        <dd class="membership-show-value text-sm font-medium capitalize">
                            {{ str_replace('_', ' ', (string) $membership->enrollment_payment_method) }}
                            @if (! $membership->paid_at)
                                · awaiting payment
                            @endif
                        </dd>
                    </div>
                @endif
            </dl>
        </div>

        @if ($membership->isAwaitingEmailPayment() && $membership->paymentUrl())
            <div class="membership-show-panel space-y-3 overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Payment link</div>
                    <p class="membership-show-muted mt-1 text-xs">Copy and share via WhatsApp when the client asks for the email payment link.</p>
                </div>
                <x-copyable-link
                    :url="$membership->paymentUrl()"
                    label="Walk-in payment link"
                    :hint="$membership->paymentLinkIsExpired()
                        ? 'This link has expired. Resend the payment email to generate a fresh link, then copy again.'
                        : ('Expires '.optional($membership->payment_link_expires_at)->format('M j, Y g:i A').'.')"
                />
                <form method="POST" action="{{ route('admin.enrollment.resend-payment-link', $membership) }}">
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center gap-2 rounded-lg bg-[color:var(--hero-primary)] px-3 py-2 text-xs font-semibold text-white hover:opacity-95"
                    >
                        <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                        Resend payment email (new link)
                    </button>
                </form>
            </div>
        @elseif ($membership->enrollment_payment_method === 'email_link' && ! $membership->paid_at)
            <div class="membership-show-panel space-y-2 overflow-hidden rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <p class="text-sm text-slate-700">No payment link on file yet for this walk-in.</p>
                <form method="POST" action="{{ route('admin.enrollment.resend-payment-link', $membership) }}">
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

        <div class="membership-show-panel overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Payment history &amp; invoices</div>
                <div class="membership-show-muted mt-1 text-xs">Enrollment and recorded payments for this membership</div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">#</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">Invoice</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">Description</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">Paid</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($paymentHistory as $payment)
                            <tr>
                                <td class="membership-show-muted px-6 py-3 tabular-nums">{{ $loop->iteration }}</td>
                                <td class="membership-show-value px-6 py-3 font-mono text-xs">{{ $payment['invoice'] }}</td>
                                <td class="px-6 py-3">
                                    <div class="membership-show-value font-medium">{{ $payment['description'] }}</div>
                                    @if (!empty($payment['interval']))
                                        <div class="membership-show-muted text-xs">{{ $payment['interval'] }}</div>
                                    @endif
                                    @if (!empty($payment['provider_reference']))
                                        <div class="membership-show-muted text-xs">Ref: {{ $payment['provider_reference'] }}</div>
                                    @endif
                                </td>
                                <td class="px-6 py-3">
                                    <span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                        {{ ucfirst($payment['status']) }}
                                    </span>
                                    @if (!empty($payment['method']))
                                        <div class="membership-show-muted mt-1 text-xs">{{ $payment['method'] }}</div>
                                    @endif
                                </td>
                                <td class="membership-show-value px-6 py-3">{{ $payment['paid_at_label'] }}</td>
                                <td class="membership-show-value px-6 py-3 font-semibold">${{ $payment['amount_label'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="membership-show-muted px-6 py-8 text-center">
                                    No payment recorded yet for this membership.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($membership->paid_at)
                <div class="border-t border-slate-100 px-6 py-3 text-xs">
                    <span class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1 font-semibold text-emerald-800 ring-1 ring-emerald-200">
                        Paid with HERO
                    </span>
                    <span class="membership-show-muted ml-2">
                        Total ${{ number_format((float) $membership->payment_total_amount, 2) }}
                        on {{ $membership->paid_at->format('M j, Y g:i A') }}
                        @if ($membership->billing_subscription_id)
                            · gateway ref {{ $membership->billing_subscription_id }}
                        @endif
                    </span>
                </div>
            @endif
            @if ($membership->company_id)
                <div class="membership-show-muted border-t border-slate-100 px-6 py-3 text-xs">
                    Company-billed employee — see
                    <a href="{{ route('admin.companies.show', $membership->company_id) }}" class="font-semibold text-hero-primary hover:underline">company invoices &amp; payments</a>
                    for cart / recurring billing history.
                </div>
            @endif
        </div>

        <div class="membership-show-panel overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Members</div>
                <div class="membership-show-muted mt-1 text-xs">People covered on this membership</div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead>
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">Member name</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">DOB</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">Sex</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide">Role</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($coveredPeople as $person)
                            <tr>
                                <td class="membership-show-value px-6 py-3 font-medium">{{ $person['name'] }}</td>
                                <td class="membership-show-value px-6 py-3">
                                    {{ optional($person['dob'])->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="membership-show-value px-6 py-3">
                                    {{ $person['sex'] ? ucfirst((string) $person['sex']) : '—' }}
                                </td>
                                <td class="membership-show-value px-6 py-3">{{ $person['role'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="membership-show-muted px-6 py-8 text-center">
                                    No members listed yet. DOB/sex appear after coverage details are completed.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @include('portal.partials.membership-coverage-form', [
            'membership' => $membership,
            'coverageProfile' => $coverageProfile ?? $membership->coverageProfile,
        ])
    </div>
</x-portal-layout>
