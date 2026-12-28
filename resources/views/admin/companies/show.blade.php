<x-portal-layout>
    <style>
        .hero-gold-divider {
            display: block;
            width: 100%;
            height: 2px;
            margin: 0.85rem 0;
            border: 0;
            border-radius: 999px;
            background: linear-gradient(
                90deg,
                rgba(202, 6, 0, 0.12) 0%,
                #ca0600 18%,
                #0b2a8f 55%,
                #ca0600 82%,
                rgba(11, 42, 143, 0.12) 100%
            );
            box-shadow:
                0 1px 0 rgba(255, 255, 255, 0.9),
                0 2px 6px rgba(11, 42, 143, 0.08);
        }
    </style>
    @php
        $initialPanel = 'pending';
        if ($errors->any()) {
            if ($errors->hasAny(['tax_exempt', 'tax_exempt_note'])) {
                $initialPanel = 'tax';
            } elseif ($errors->has('file')) {
                $initialPanel = 'csv';
            } elseif (old('employees') !== null || $errors->has('employees') || $errors->has('billing_email') || $errors->has('payment_decision')) {
                $initialPanel = 'add';
            } elseif ($errors->hasAny(['invoice_reference', 'payment_source', 'receipt', 'payment_notes'])) {
                $initialPanel = 'markPaid';
            } elseif ($errors->has('plan_quantities') || $errors->has('billing_cycle') || $errors->has('plan_quantities.*')) {
                $initialPanel = 'enrollment';
            }
        } elseif (filled($employeeSearch ?? null)) {
            $initialPanel = 'pending';
        } elseif (request()->query('panel') === 'enrollment') {
            $initialPanel = 'enrollment';
        } elseif (request()->query('panel') === 'invoices') {
            $initialPanel = 'invoices';
        }
    @endphp
    <div class="space-y-6" x-data="adminEmployeeDraftTable(@js($initialPanel))" @keydown.escape.window="closePlanMenu()">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="text-sm font-medium text-hero-primary">Admin · Companies</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">{{ $company->name }}</h1>
                <p class="mt-1 text-sm text-slate-600">
                    <span class="font-semibold text-emerald-700">Active</span>
                    @if ($company->ownerUser)
                        · HR person: {{ $company->ownerUser->name }} ({{ $company->ownerUser->email }})
                    @endif
                    ·
                    @if ($company->tax_exempt)
                        <span class="font-semibold text-emerald-700">Tax exempt</span>
                    @else
                        <span class="text-slate-600">Taxed (TCA)</span>
                    @endif
                    @if ($cart['count'] > 0)
                        · Cart: <strong>{{ $cart['count'] }}</strong> pending · <strong>${{ number_format($cart['total'], 2) }}</strong>
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if (! empty($canEditCompanyEnrollment))
                    <a href="{{ route('admin.companies.show', ['company' => $company, 'panel' => 'enrollment']) }}" class="rounded-xl bg-[color:var(--hero-primary)] px-3 py-2 text-xs font-semibold text-white">Edit enrollment</a>
                @endif
                <a href="{{ route('admin.companies.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">← Companies</a>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{{ $errors->first() }}</div>
        @endif

        <div class="hero-portal-panel overflow-hidden">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 bg-white px-4 pt-3 sm:px-5">
                <nav class="-mb-px flex flex-wrap gap-1" aria-label="Company actions" role="tablist">
                    <button type="button"
                            role="tab"
                            @click="openPanel('pending')"
                            :aria-selected="panel === 'pending'"
                            class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                            :class="panel === 'pending'
                                ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                        <i class="fa-solid fa-list text-xs opacity-70" aria-hidden="true"></i>
                        Pending drafts
                        @if ($cart['count'] > 0)
                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">{{ $cart['count'] }}</span>
                        @endif
                    </button>
                    <button type="button"
                            role="tab"
                            @click="openPanel('invoices')"
                            :aria-selected="panel === 'invoices'"
                            class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                            :class="panel === 'invoices'
                                ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                        <i class="fa-solid fa-file-invoice text-xs opacity-70" aria-hidden="true"></i>
                        Invoices
                        @if ($duePayments->isNotEmpty())
                            <span class="rounded-md bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-900">{{ $duePayments->count() }}</span>
                        @endif
                    </button>
                    <button type="button"
                            role="tab"
                            @click="openPanel('payments')"
                            :aria-selected="panel === 'payments'"
                            class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                            :class="panel === 'payments'
                                ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                        <i class="fa-solid fa-file-invoice-dollar text-xs opacity-70" aria-hidden="true"></i>
                        Payments
                        @if ($historyPayments->isNotEmpty())
                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">{{ $historyPayments->count() }}</span>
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
                        @if (! empty($enrollmentProfile?->submitted_at) || ! empty($enrollmentProfile?->small_business_submitted_at) || ($orgLeads ?? collect())->isNotEmpty())
                            <span class="rounded-md bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800">On file</span>
                        @elseif (! empty($enrollmentProfile))
                            <span class="rounded-md bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-900">Draft</span>
                        @endif
                    </button>
                    @if (auth()->user()?->hasRole('admin'))
                        <button type="button"
                                role="tab"
                                @click="openPanel('tax')"
                                :aria-selected="panel === 'tax'"
                                class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                                :class="panel === 'tax'
                                    ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                    : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                            <i class="fa-solid fa-percent text-xs opacity-70" aria-hidden="true"></i>
                            Tax exemption
                        </button>
                    @endif
                    <button type="button"
                            role="tab"
                            @click="openPanel('add')"
                            :aria-selected="panel === 'add'"
                            class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                            :class="panel === 'add'
                                ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                        <i class="fa-solid fa-user-plus text-xs opacity-70" aria-hidden="true"></i>
                        Add employee
                    </button>
                    <button type="button"
                            role="tab"
                            @click="openPanel('csv')"
                            :aria-selected="panel === 'csv'"
                            class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                            :class="panel === 'csv'
                                ? 'border-[color:var(--hero-secondary)] text-[color:var(--hero-primary)]'
                                : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[color:var(--hero-primary)]'">
                        <i class="fa-solid fa-file-csv text-xs opacity-70" aria-hidden="true"></i>
                        Add via CSV
                    </button>
                    @if ($cart['count'] > 0)
                        <button type="button"
                                role="tab"
                                @click="openPanel('markPaid')"
                                :aria-selected="panel === 'markPaid'"
                                class="inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-semibold transition"
                                :class="panel === 'markPaid'
                                    ? 'border-amber-500 text-amber-900'
                                    : 'border-transparent text-amber-800/80 hover:border-amber-300 hover:text-amber-900'">
                            <i class="fa-solid fa-receipt text-xs opacity-70" aria-hidden="true"></i>
                            Mark pending as paid
                            <span class="rounded-md bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-900">{{ $cart['count'] }}</span>
                        </button>
                    @endif
                </nav>
                <div class="mb-2.5 flex flex-wrap items-center gap-2">
                    @if ($company->tax_exempt)
                        <a href="{{ route('admin.companies.tax-exempt-confirmation', $company) }}"
                           data-no-page-loader
                           data-swal-title="Download tax-exempt PDF?"
                           data-swal-confirm="Download the tax-exempt confirmation PDF for {{ $company->name }}?"
                           data-swal-confirm-text="Yes, download"
                           data-swal-cancel-text="Cancel"
                           class="inline-flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 hover:text-[color:var(--hero-primary)]">
                            <i class="fa-solid fa-file-pdf text-red-600" aria-hidden="true"></i>
                            Tax-exempt PDF
                        </a>
                    @endif
                    @if ($company->ownerUser)
                        <form method="POST"
                              action="{{ route('admin.companies.reset-password', $company) }}"
                              data-swal-confirm="A new temporary password will be generated and emailed to {{ $company->ownerUser->email }}."
                              data-swal-title="Reset password for {{ $company->ownerUser->name }}?"
                              data-swal-confirm-text="Yes, reset password"
                              data-swal-cancel-text="Cancel">
                            @csrf
                            <input type="hidden" name="password_mode" value="generate">
                            <button type="submit"
                                    class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 shadow-sm hover:border-red-300 hover:bg-red-50 hover:text-red-700">
                                <i class="fa-solid fa-key text-[10px] opacity-70" aria-hidden="true"></i>
                                Reset Password
                            </button>
                        </form>
                    @endif
                </div>
            </div>
            <p class="bg-slate-50/80 px-4 py-2.5 text-xs text-slate-500 sm:px-5">
                Business employees do not get portal logins — HR downloads membership cards. Only the selected tab’s content is shown below.
            </p>
        </div>

        {{-- Invoices (due / upcoming) --}}
        <div x-show="panel === 'invoices'" x-cloak class="space-y-6">
            @if ($duePayments->isNotEmpty())
                <div class="hero-portal-panel overflow-hidden">
                    <div class="hero-panel-header border-b border-amber-100 px-6 py-4">
                        <div class="text-sm font-semibold text-slate-900">Unpaid invoices</div>
                        <p class="mt-1 text-xs text-slate-500">Due company invoices visible to HR in the business portal. While an organization enrollment is unpaid, plans and employee counts can still be edited.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="w-12 px-4 py-3">#</th>
                                    <x-listing-sort-th label="Invoice" column="invoice" :sort="$paymentListingSort['sort'] ?? null" :direction="$paymentListingSort['direction'] ?? 'desc'" />
                                    <x-listing-sort-th label="Description" column="description" :sort="$paymentListingSort['sort'] ?? null" :direction="$paymentListingSort['direction'] ?? 'desc'" />
                                    <x-listing-sort-th label="Due" column="due" :sort="$paymentListingSort['sort'] ?? null" :direction="$paymentListingSort['direction'] ?? 'desc'" default-direction="desc" />
                                    <x-listing-sort-th label="Amount" column="amount" :sort="$paymentListingSort['sort'] ?? null" :direction="$paymentListingSort['direction'] ?? 'desc'" default-direction="desc" />
                                    <th class="px-4 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @php
                                    $orgLeadByInvoice = ($orgLeads ?? collect())->keyBy('invoice_number');
                                @endphp
                                @foreach ($duePayments as $payment)
                                    @php $dueOrgLead = $orgLeadByInvoice->get($payment->invoice_number); @endphp
                                    <tr>
                                        <td class="px-4 py-3 tabular-nums text-slate-500">{{ $loop->iteration }}</td>
                                        <td class="px-4 py-3 font-mono text-xs whitespace-nowrap">{{ $payment->invoice_number }}</td>
                                        <td class="px-4 py-3">
                                            <div class="text-slate-900">{{ $payment->description ?: 'Company invoice' }}</div>
                                            @if ($payment->employee_count)
                                                <div class="text-xs text-slate-500">{{ $payment->employee_count }} employee(s) · {{ $payment->billing_interval ?: '—' }}</div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">Due</span>
                                            <div class="mt-1 text-xs text-slate-500">{{ $payment->due_at?->format('M j, Y') ?? '—' }}</div>
                                        </td>
                                        <td class="px-4 py-3 font-semibold text-slate-900">${{ number_format((float) $payment->amount, 2) }}</td>
                                        <td class="px-4 py-3">
                                            <div class="flex flex-wrap gap-2">
                                                <a href="{{ route('admin.companies.payments.preview', [$company, $payment->invoice_number]) }}"
                                                   class="text-xs font-semibold text-hero-primary hover:underline">Open / send</a>
                                                @if ($dueOrgLead && ! $dueOrgLead->isPaid())
                                                    <a href="{{ route('admin.companies.show', ['company' => $company, 'panel' => 'enrollment']) }}"
                                                       class="text-xs font-semibold text-hero-primary hover:underline">Edit enrollment</a>
                                                @elseif ($payment->isCartInvoice())
                                                    <a href="{{ route('admin.companies.show', [$company, 'panel' => 'pending']) }}"
                                                       class="text-xs font-semibold text-hero-primary hover:underline">Edit plans</a>
                                                @endif
                                                <a href="{{ route('admin.companies.payments.invoice', [$company, $payment->invoice_number]) }}"
                                                   download="HERO-company-invoice-{{ $payment->invoice_number }}.pdf"
                                                   data-no-page-loader
                                                   class="text-xs font-semibold text-slate-600 hover:underline">PDF</a>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr class="bg-slate-50/70">
                                        <td colspan="6" class="px-4 py-3">
                                            @if ($payment->paymentUrl())
                                                <x-copyable-link
                                                    :url="$payment->paymentUrl()"
                                                    label="Pay link ({{ $payment->invoice_number }})"
                                                    :hint="$payment->paymentLinkIsExpired()
                                                        ? 'This link has expired. Refresh this page to generate a fresh guest payment link.'
                                                        : ('Share via WhatsApp — no portal login required. Expires '.optional($payment->payment_link_expires_at)->format('M j, Y').'.')"
                                                />
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @elseif ($upcomingInvoice)
                <div class="hero-portal-panel overflow-hidden">
                    <div class="hero-panel-header border-b border-sky-100 px-6 py-4">
                        <div class="text-sm font-semibold text-slate-900">Upcoming invoice</div>
                        <p class="mt-1 text-xs text-slate-500">Preview of the next recurring company invoice (not due yet).</p>
                    </div>
                    <div class="flex flex-wrap items-start justify-between gap-4 px-6 py-5">
                        <div>
                            <div class="font-mono text-xs text-slate-500">{{ $upcomingInvoice['invoice_number'] }}</div>
                            <div class="mt-1 text-sm font-semibold text-slate-900">
                                Recurring company invoice — {{ $upcomingInvoice['unit_label'] }} ({{ $upcomingInvoice['interval'] }})
                            </div>
                            <div class="mt-1 text-xs text-slate-500">
                                {{ $upcomingInvoice['employee_count'] }} employee(s)
                                · Due {{ $upcomingInvoice['due_at']->format('M j, Y') }}
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="text-xs text-slate-500">Estimated total</div>
                            <div class="text-xl font-semibold text-slate-900">${{ number_format((float) $upcomingInvoice['total'], 2) }}</div>
                            <div class="text-xs text-slate-500">
                                Subtotal ${{ number_format((float) $upcomingInvoice['subtotal'], 2) }}
                                · Tax ${{ number_format((float) $upcomingInvoice['tax'], 2) }}
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <div class="hero-portal-panel overflow-hidden">
                    <div class="px-6 py-10 text-center text-sm text-slate-500">
                        No unpaid or upcoming invoices for this company.
                        @if ($cart['count'] > 0)
                            <form method="POST" action="{{ route('admin.companies.cart-invoice', $company) }}" class="mt-4">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-hero-primary-hover">
                                    Issue invoice for {{ $cart['count'] }} pending employee(s) · ${{ number_format($cart['total'], 2) }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- Payment history --}}
        <div x-show="panel === 'payments'" x-cloak class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Payment records</div>
                <p class="mt-1 text-xs text-slate-500">Paid invoices from employee cart, company billing, wire settlements, and external payments.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="w-12 px-4 py-3">#</th>
                            <x-listing-sort-th label="Invoice" column="invoice" :sort="$paymentListingSort['sort'] ?? null" :direction="$paymentListingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Description" column="description" :sort="$paymentListingSort['sort'] ?? null" :direction="$paymentListingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Status" column="status" :sort="$paymentListingSort['sort'] ?? null" :direction="$paymentListingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Paid" column="paid_at" :sort="$paymentListingSort['sort'] ?? null" :direction="$paymentListingSort['direction'] ?? 'desc'" default-direction="desc" />
                            <x-listing-sort-th label="Amount" column="amount" :sort="$paymentListingSort['sort'] ?? null" :direction="$paymentListingSort['direction'] ?? 'desc'" default-direction="desc" />
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($historyPayments as $payment)
                            <tr>
                                <td class="px-4 py-3 tabular-nums text-slate-500">{{ $loop->iteration }}</td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $payment->invoice_number }}</td>
                                <td class="px-4 py-3">
                                    <div class="text-slate-900">{{ $payment->description ?: 'Company payment' }}</div>
                                    @if ($payment->employee_count)
                                        <div class="text-xs text-slate-500">{{ $payment->employee_count }} employee(s) · {{ $payment->billing_interval ?: '—' }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">{{ ucfirst((string) $payment->status) }}</span>
                                    @if ($payment->provider)
                                        <div class="mt-1 text-xs text-slate-500">{{ str_replace('_', ' ', (string) $payment->provider) }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-700">
                                    <div>{{ $payment->paid_at?->format('M j, Y g:i A') ?? '—' }}</div>
                                    @if ($payment->provider_reference)
                                        <div class="text-xs text-slate-500">Ref: {{ $payment->provider_reference }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-semibold text-slate-900">${{ number_format((float) $payment->amount, 2) }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-col gap-1">
                                        <a href="{{ route('admin.companies.payments.invoice', [$company, $payment->invoice_number]) }}"
                                           download="HERO-company-invoice-{{ $payment->invoice_number }}.pdf"
                                           data-no-page-loader
                                           class="text-xs font-semibold text-hero-primary hover:underline">Invoice PDF</a>
                                        @if ($payment->hasReceipt())
                                            <a href="{{ route('admin.companies.payments.receipt', [$company, $payment->invoice_number]) }}"
                                               data-no-page-loader
                                               class="text-xs font-semibold text-slate-600 hover:underline">View receipt</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-10 text-center text-slate-500">No payment records yet for this company.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Enrollment data (org lead + HR form) --}}
        <div x-show="panel === 'enrollment'" x-cloak>
            @include('admin.companies.partials.enrollment-form', [
                'enrollmentProfile' => $enrollmentProfile ?? $company->enrollmentProfile,
                'orgLeads' => $orgLeads ?? collect(),
                'company' => $company,
                'enrollmentLead' => $enrollmentLead ?? null,
                'enrollmentPlans' => $enrollmentPlans ?? collect(),
                'canEditCompanyEnrollment' => $canEditCompanyEnrollment ?? false,
                'unpaidEnrollmentInvoice' => $unpaidEnrollmentInvoice ?? null,
            ])
        </div>

        {{-- Tax exemption panel --}}
        @if (auth()->user()?->hasRole('admin'))
            <div x-show="panel === 'tax'" x-cloak class="rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div>
                        <div class="text-sm font-semibold text-slate-900">Tax exempt (TCA)</div>
                        <p class="mt-1 text-xs text-slate-500">Default is taxed (10% TCA). Exemption is rare and admin-only.</p>
                    </div>
                    <button type="button" @click="openPanel('pending')" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Close</button>
                </div>
                <div class="space-y-4 p-6">
                    <form
                        method="POST"
                        action="{{ route('admin.companies.tax-exempt', $company) }}"
                        class="space-y-3"
                        data-swal-title="Save tax exemption?"
                        data-swal-confirm="Save tax exemption settings for {{ $company->name }}?"
                        data-swal-confirm-text="Yes, save"
                        data-swal-cancel-text="Cancel"
                    >
                        @csrf
                        <label class="flex items-start gap-3">
                            <input type="checkbox" name="tax_exempt" value="1" @checked(old('tax_exempt', $company->tax_exempt))
                                   class="mt-1 rounded border-slate-300 text-hero-primary focus:ring-hero-primary">
                            <span class="text-sm text-slate-700">
                                <span class="font-semibold text-slate-900">Mark company tax-exempt</span>
                                <span class="mt-0.5 block text-xs text-slate-500">Applies to employee drafts, cart checkout, and invoices for this company.</span>
                            </span>
                        </label>
                        <div>
                            <label for="tax_exempt_note" class="block text-sm font-medium text-slate-700">Note (optional)</label>
                            <input id="tax_exempt_note" name="tax_exempt_note" value="{{ old('tax_exempt_note', $company->tax_exempt_note) }}"
                                   maxlength="255"
                                   class="mt-2 w-full max-w-xl rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary"
                                   placeholder="e.g. nonprofit acknowledgment on file">
                        </div>
                        @if ($company->tax_exempt_set_at)
                            <p class="text-xs text-slate-500">
                                Set {{ $company->tax_exempt_set_at->format('M j, Y g:i A') }}
                                @if ($company->taxExemptSetBy)
                                    by {{ $company->taxExemptSetBy->name }}
                                @endif
                            </p>
                        @endif
                        <button type="submit"
                                class="rounded-xl bg-hero-primary px-3 py-2 text-xs font-semibold text-white hover:bg-hero-primary-hover">
                            Save tax exemption
                        </button>
                    </form>
                </div>
            </div>
        @endif

        <div x-show="panel === 'pending'" x-cloak class="space-y-6">
        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Pending employee drafts (awaiting HR payment)</div>
                    <p class="mt-1 text-xs text-slate-500">Only drafts marked “needs to collect” appear here. Already-paid batches are activated immediately with an invoice reference. Plans can be changed until the cart invoice is paid; an open unpaid invoice updates automatically.</p>
                </div>
                @if ($cart['count'] > 0)
                    <form
                        method="POST"
                        action="{{ route('admin.companies.cart-invoice', $company) }}"
                        data-swal-title="Issue cart invoice?"
                        data-swal-confirm="Create a payable invoice for {{ $cart['count'] }} pending employee(s) totaling ${{ number_format($cart['total'], 2) }}?"
                        data-swal-confirm-text="Yes, issue invoice"
                        data-swal-cancel-text="Cancel"
                    >
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-3.5 py-2 text-xs font-semibold text-white hover:bg-hero-primary-hover">
                            <i class="fa-solid fa-file-invoice" aria-hidden="true"></i>
                            Issue invoice
                        </button>
                    </form>
                @endif
                @if ($cart['count'] > 0 && $company->ownerUser)
                    <form
                        method="POST"
                        action="{{ route('admin.companies.notify-hr', $company) }}"
                        data-swal-title="Email HR payment summary?"
                        data-swal-confirm="Email the payment summary for {{ $cart['count'] }} pending employee(s) (${{ number_format($cart['total'], 2) }}) to {{ $company->ownerUser->email }}?"
                        data-swal-confirm-text="Yes, email HR"
                        data-swal-cancel-text="Cancel"
                    >
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold shadow-sm hover:border-[color:var(--hero-primary)]"
                                style="color:#141d35">
                            <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                            Email HR payment summary
                        </button>
                    </form>
                @endif
            </div>
            @if ($cart['count'] > 0)
                <div class="border-b border-slate-100 px-6 py-4">
                    <x-copyable-link
                        :url="route('business.employees.create', [], true)"
                        label="HR portal link (pay pending employees)"
                        hint="Copy and share via WhatsApp. HR signs into the company portal, then this page is where they pay the pending cart."
                    />
                </div>
            @endif
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="w-12 px-4 py-3">#</th>
                            <th class="px-4 py-3">Name</th>
                            <th class="px-4 py-3">Email</th>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Arrival / start</th>
                            <th class="px-4 py-3">Interval</th>
                            <th class="px-4 py-3">Line (incl. tax)</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($cart['lines'] as $line)
                            @php $draft = $line['draft']; @endphp
                            <tr>
                                <td class="px-4 py-3 tabular-nums text-slate-500">{{ $loop->iteration }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $draft->fullName() }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $draft->email }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $draft->plan?->name ?? '—' }} <span class="font-mono text-xs text-slate-400">({{ $draft->plan?->code }})</span></td>
                                <td class="px-4 py-3 text-slate-600">{{ $draft->arrival_date?->format('Y-m-d') ?? '— (pay date)' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $draft->billing_interval }}</td>
                                <td class="px-4 py-3 font-mono text-xs">${{ number_format($line['total'], 2) }}</td>
                                <td class="px-4 py-3">
                                    <form method="POST"
                                          action="{{ route('admin.companies.drafts.plan', [$company, $draft]) }}"
                                          class="mb-2 flex flex-col gap-1">
                                        @csrf
                                        <select name="plan_id" class="rounded-lg border-slate-200 text-xs">
                                            @foreach ($plans as $planOption)
                                                <option value="{{ $planOption->id }}" @selected((int) $draft->plan_id === (int) $planOption->id)>{{ $planOption->code }} — {{ $planOption->name }}</option>
                                            @endforeach
                                        </select>
                                        <select name="billing_interval" class="rounded-lg border-slate-200 text-xs">
                                            @foreach (['yearly', 'monthly', 'onetime'] as $intervalOption)
                                                <option value="{{ $intervalOption }}" @selected($draft->billing_interval === $intervalOption)>{{ ucfirst($intervalOption) }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="text-left text-xs font-semibold text-hero-primary hover:underline">Update plan</button>
                                    </form>
                                    <form method="POST"
                                          action="{{ route('admin.companies.drafts.destroy', [$company, $draft]) }}"
                                          data-swal-confirm="Remove {{ $draft->fullName() }} from the pending employee drafts list? This cannot be undone."
                                          data-swal-title="Remove employee draft?"
                                          data-swal-confirm-text="Yes, remove"
                                          data-swal-cancel-text="Cancel">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-6 text-center text-slate-500">No pending drafts yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($cart['count'] > 0)
                <div class="border-t border-slate-100 px-6 py-4 text-sm text-slate-700">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 space-y-3">
                        <form method="POST" action="{{ route('admin.companies.cart-discount', $company) }}" class="space-y-2">
                            @csrf
                            <label for="cart_discount_amount" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Discount (USD)</label>
                            <div class="flex flex-wrap items-center gap-2">
                                <input id="cart_discount_amount" name="cart_discount_amount" type="number" min="0" step="0.01"
                                       value="{{ old('cart_discount_amount', $company->cart_discount_amount) }}"
                                       class="w-40 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm focus:border-hero-primary focus:ring-hero-primary"
                                       placeholder="0.00">
                                <button type="submit" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50">
                                    Apply discount
                                </button>
                            </div>
                            <p class="text-xs text-slate-500">Applied once to the cart total before TCA. Clears after payment.</p>
                        </form>
                        <div class="space-y-1.5 border-t border-slate-200 pt-3">
                            <div class="flex justify-between gap-3"><span>Subtotal</span><span class="font-semibold">${{ number_format($cart['base'], 2) }}</span></div>
                            @if (($cart['discount'] ?? 0) > 0)
                                <div class="flex justify-between gap-3 text-emerald-800"><span>Discount</span><span class="font-semibold">-${{ number_format($cart['discount'], 2) }}</span></div>
                            @endif
                            <div class="flex justify-between gap-3"><span>{{ $cart['tax_label'] ?? 'TCA' }}</span><span class="font-semibold">${{ number_format($cart['tax'], 2) }}</span></div>
                            <div class="mt-2 flex justify-between gap-3 border-t border-slate-200 pt-2 font-bold">
                                <span>Cart total</span>
                                <span>${{ number_format($cart['total'], 2) }}</span>
                            </div>
                            <div class="text-xs text-slate-500">{{ $cart['count'] }} employee(s) · {{ $cart['interval'] }}</div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
        </div>

        @if ($cart['count'] > 0)
            <div x-show="panel === 'markPaid'" x-cloak>
                <div class="rounded-2xl border border-slate-200/80 bg-white shadow-sm" x-data="{ receiptName: '' }">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                        <div>
                            <div class="text-sm font-semibold text-slate-900">Mark pending employees as already paid</div>
                            <p class="mt-1 text-xs text-slate-500">
                                Record external payment for all <strong>{{ $cart['count'] }}</strong> pending employee(s)
                                (total <strong>${{ number_format($cart['total'], 2) }}</strong>) and activate them now.
                            </p>
                        </div>
                        <button type="button" @click="openPanel('pending')" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Close</button>
                    </div>
                    <form
                        method="POST"
                        action="{{ route('admin.companies.drafts.activate-paid', $company) }}"
                        enctype="multipart/form-data"
                        class="space-y-5 p-6"
                        data-swal-title="Activate pending as paid?"
                        data-swal-confirm="Activate all {{ $cart['count'] }} pending employee(s) as already paid?"
                        data-swal-confirm-text="Yes, activate"
                        data-swal-cancel-text="Cancel"
                    >
                        @csrf
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                Invoice / wire reference *
                                <input type="text" name="invoice_reference" required maxlength="80" value="{{ old('invoice_reference') }}"
                                       placeholder="External invoice / receipt #"
                                       class="mt-1.5 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm normal-case tracking-normal text-slate-900 focus:border-hero-primary focus:bg-white focus:ring-hero-primary">
                            </label>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                Payment source *
                                <input type="text" name="payment_source" required maxlength="120" value="{{ old('payment_source') }}"
                                       placeholder="e.g. Wire transfer, bank deposit"
                                       class="mt-1.5 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm normal-case tracking-normal text-slate-900 focus:border-hero-primary focus:bg-white focus:ring-hero-primary">
                            </label>
                        </div>

                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Notes <span class="font-normal normal-case tracking-normal text-slate-400">(optional)</span>
                            <input type="text" name="payment_notes" maxlength="500" value="{{ old('payment_notes') }}"
                                   placeholder="Bank name, payment date, or other details"
                                   class="mt-1.5 w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm normal-case tracking-normal text-slate-900 focus:border-hero-primary focus:bg-white focus:ring-hero-primary">
                        </label>

                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Proof of payment / receipt *</div>
                            <div class="mt-1.5 flex flex-wrap items-center gap-3 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-3">
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-hero-primary px-3 py-2 text-xs font-semibold text-white hover:bg-hero-primary-hover">
                                    <i class="fa-solid fa-upload" aria-hidden="true"></i>
                                    Choose file
                                    <input type="file" name="receipt" required accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                                           class="sr-only"
                                           @change="receiptName = $event.target.files?.[0]?.name || ''">
                                </label>
                                <span class="min-w-0 flex-1 truncate text-sm text-slate-600" x-text="receiptName || 'No file chosen'"></span>
                            </div>
                            <p class="mt-1.5 text-[11px] text-slate-500">PDF or image, max 10 MB.</p>
                            @error('receipt')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                            <p class="text-xs text-slate-500">HR will be notified that payment was recorded and employees were activated.</p>
                            <button type="submit" class="rounded-xl bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                                Activate all pending as paid
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <div x-show="panel === 'csv'" x-cloak>
            <div
                class="rounded-2xl border border-slate-200/80 bg-white shadow-sm"
                x-data="{
                    paymentDecision: '{{ old('payment_decision', 'needs_collect') }}',
                    invoiceReference: @js(old('invoice_reference', '')),
                    paymentSource: @js(old('payment_source', '')),
                    fileName: '',
                    clearFile() {
                        this.fileName = '';
                        if (this.$refs.csvFile) {
                            this.$refs.csvFile.value = '';
                        }
                    },
                }"
            >
            <div class="border-b border-slate-100 px-6 py-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Add employees via CSV</div>
                    <p class="mt-1 text-xs text-slate-500">
                        Required: <span class="font-mono">first_name, last_name, plan_code, billing_interval</span>.
                        Optional: <span class="font-mono">email, date_of_birth, arrival_date, phone, position, duty_station</span>.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <a
                        href="{{ route('admin.companies.drafts.csv-template', $company) }}"
                        data-no-page-loader
                        class="inline-flex shrink-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                    >
                        Download blank template
                    </a>
                    <button type="button" @click="openPanel('pending')" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Close</button>
                </div>
            </div>
            <div class="px-6 pt-4">
                @include('companies.partials.plan-employee-csvs', [
                    'planEmployeeCsvs' => $planEmployeeCsvs ?? [],
                    'downloadZipRoute' => route('admin.companies.drafts.plan-csvs.zip', $company),
                    'downloadRoute' => fn (string $key) => route('admin.companies.drafts.plan-csvs.show', [$company, $key]),
                ])
            </div>
            <form
                method="POST"
                action="{{ route('admin.companies.drafts.csv', $company) }}"
                enctype="multipart/form-data"
                class="space-y-4 p-6"
                data-swal-title="Upload employee CSV?"
                data-swal-confirm-text="Yes, upload"
                data-swal-cancel-text="Cancel"
                x-bind:data-swal-confirm="paymentDecision === 'already_paid' ? 'Upload CSV and activate these employees as already paid?' : 'Upload CSV and notify HR about pending payment?'"
            >
                @csrf
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">CSV file *</div>
                    <div class="mt-1 flex items-center gap-2">
                        <input
                            type="file"
                            name="file"
                            x-ref="csvFile"
                            accept=".csv,text/csv,text/plain"
                            required
                            x-on:change="fileName = ($event.target.files && $event.target.files[0]) ? $event.target.files[0].name : ''"
                            class="block min-w-0 flex-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-normal normal-case tracking-normal text-slate-800 file:mr-3 file:rounded-lg file:border-0 file:bg-hero-primary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-hero-primary-hover"
                        >
                        <button
                            type="button"
                            x-show="fileName"
                            x-cloak
                            x-on:click="clearFile()"
                            title="Remove selected file"
                            aria-label="Remove selected file"
                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 hover:border-red-200 hover:bg-red-50 hover:text-red-600"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                            </svg>
                        </button>
                    </div>
                    <p x-show="fileName" x-cloak class="mt-1 truncate text-xs text-slate-500" x-text="'Selected: ' + fileName"></p>
                </div>
                @error('file')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment decision *</div>
                    <p class="mt-1 text-xs text-slate-500">Same rules as manual entry — HR pays in portal, or activate now if already paid outside.</p>
                    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white px-3 py-3 text-sm shadow-sm"
                               :class="paymentDecision === 'needs_collect' ? 'border-hero-primary ring-2 ring-hero-primary/20' : 'border-slate-200'">
                            <input type="radio" name="payment_decision" value="needs_collect" class="mt-1 border-slate-300 text-hero-primary focus:ring-hero-primary" x-model="paymentDecision" required>
                            <span>
                                <span class="block font-semibold text-slate-900">Needs to collect</span>
                                <span class="mt-0.5 block text-xs text-slate-500">HR will pay this cart from the company portal.</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white px-3 py-3 text-sm shadow-sm"
                               :class="paymentDecision === 'already_paid' ? 'border-hero-primary ring-2 ring-hero-primary/20' : 'border-slate-200'">
                            <input type="radio" name="payment_decision" value="already_paid" class="mt-1 border-slate-300 text-hero-primary focus:ring-hero-primary" x-model="paymentDecision" required>
                            <span>
                                <span class="block font-semibold text-slate-900">Already paid</span>
                                <span class="mt-0.5 block text-xs text-slate-500">Paid outside the portal as advance — activate now with invoice details.</span>
                            </span>
                        </label>
                    </div>

                    <div x-show="paymentDecision === 'already_paid'" x-cloak class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Invoice reference *
                            <input
                                type="text"
                                name="invoice_reference"
                                x-model="invoiceReference"
                                :required="paymentDecision === 'already_paid'"
                                maxlength="80"
                                placeholder="External invoice / receipt #"
                                class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                            >
                        </label>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Payment source *
                            <input
                                type="text"
                                name="payment_source"
                                x-model="paymentSource"
                                :required="paymentDecision === 'already_paid'"
                                maxlength="120"
                                placeholder="e.g. Wire transfer, bank deposit, check"
                                class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                            >
                        </label>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500 sm:col-span-2">
                            Notes (optional)
                            <input type="text" name="payment_notes" maxlength="500" value="{{ old('payment_notes') }}"
                                   placeholder="Bank name, payment date, or other details"
                                   class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal">
                        </label>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500 sm:col-span-2">
                            Proof of payment / receipt *
                            <input
                                type="file"
                                name="receipt"
                                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                                :required="paymentDecision === 'already_paid'"
                                class="mt-1 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-hero-primary file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-hero-primary-hover"
                            >
                            <span class="mt-1 block text-[11px] font-normal normal-case tracking-normal text-slate-500">PDF or image of the wire / bank receipt (max 10 MB).</span>
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button
                        type="submit"
                        class="rounded-xl bg-hero-primary px-4 py-2 text-sm font-semibold text-white hover:bg-hero-primary-hover"
                        x-text="paymentDecision === 'already_paid' ? 'Upload CSV & activate' : 'Upload CSV & notify HR'"
                    ></button>
                </div>
            </form>
            </div>
        </div>

        <div x-show="panel === 'add'" x-cloak class="rounded-2xl border border-slate-200/80 bg-white shadow-sm" style="overflow: visible;">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Add employee</div>
                    <p class="mt-1 text-xs text-slate-500">Plan is required on every row. Email is optional. Choose whether payment still needs collecting or is already paid.</p>
                </div>
                <button type="button" @click="openPanel('pending')" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Close</button>
            </div>
            <form
                method="POST"
                action="{{ route('admin.companies.drafts.bulk', $company) }}"
                enctype="multipart/form-data"
                class="space-y-4 p-6"
                style="overflow: visible;"
                data-swal-title="Save employee batch?"
                data-swal-confirm-text="Yes, save"
                data-swal-cancel-text="Cancel"
                x-bind:data-swal-confirm="paymentDecision === 'already_paid' ? 'Save these employees and activate them as already paid?' : 'Save these employee drafts and notify HR about pending payment?'"
            >
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                        Billing email
                        <input
                            type="email"
                            name="billing_email"
                            value="{{ old('billing_email', $company->billing_email) }}"
                            placeholder="Company billing email"
                            class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                        >
                        <span class="mt-1 block text-[11px] font-normal text-slate-500">
                            Used for receipts/invoice communications tied to this batch.
                        </span>
                    </label>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Company</div>
                        <div class="mt-1 text-sm text-slate-900 font-medium">{{ $company->name }}</div>
                        <div class="text-[11px] text-slate-500">
                            Current: {{ $company->billing_email ?: '—' }}
                        </div>
                    </div>
                </div>
                <div class="space-y-0">
                    <template x-for="(row, index) in rows" :key="row.key">
                        <div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3">
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    First
                                    <input type="text" :name="`employees[${index}][first_name]`" x-model="row.first_name" required class="mt-1 w-full rounded-lg border-slate-200 text-sm">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Last
                                    <input type="text" :name="`employees[${index}][last_name]`" x-model="row.last_name" required class="mt-1 w-full rounded-lg border-slate-200 text-sm">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Email
                                    <input type="email" :name="`employees[${index}][email]`" x-model="row.email" class="mt-1 w-full rounded-lg border-slate-200 text-sm" placeholder="Optional">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    DOB
                                    <input
                                        type="text"
                                        class="hero-date-input mt-1 w-full rounded-lg border-slate-200 text-sm"
                                        :name="`employees[${index}][date_of_birth]`"
                                        x-model="row.date_of_birth"
                                        data-alpine-date="1"
                                        data-max-date="{{ now()->toDateString() }}"
                                        placeholder="YYYY-MM-DD"
                                        x-init="$nextTick(() => window.bindHeroDateInput && window.bindHeroDateInput($el))"
                                    >
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Phone
                                    <input type="text" :name="`employees[${index}][phone]`" x-model="row.phone" class="mt-1 w-full rounded-lg border-slate-200 text-sm">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Position
                                    <input type="text" :name="`employees[${index}][position]`" x-model="row.position" class="mt-1 w-full rounded-lg border-slate-200 text-sm" placeholder="Optional">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Duty station
                                    <input type="text" :name="`employees[${index}][duty_station]`" x-model="row.duty_station" class="mt-1 w-full rounded-lg border-slate-200 text-sm" placeholder="Optional">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Arrival date
                                    <input
                                        type="text"
                                        class="hero-date-input mt-1 w-full rounded-lg border-slate-200 text-sm"
                                        :name="`employees[${index}][arrival_date]`"
                                        x-model="row.arrival_date"
                                        data-alpine-date="1"
                                        placeholder="YYYY-MM-DD"
                                        x-init="$nextTick(() => window.bindHeroDateInput && window.bindHeroDateInput($el))"
                                    >
                                    <span class="mt-1 block text-[11px] font-normal normal-case tracking-normal text-slate-500">Plan start if set; leave blank to start on pay date.</span>
                                </label>
                            </div>

                            <div class="mt-3 grid grid-cols-1 gap-3 md:grid-cols-3">
                                <div
                                    class="md:col-span-2"
                                    data-plan-picker
                                    @click.outside="planMenuKey === row.key && closePlanMenu()"
                                >
                                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Plan *</div>
                                    <input type="hidden" :name="`employees[${index}][plan_id]`" x-model="row.plan_id" required>
                                    <button
                                        type="button"
                                        class="mt-1 flex w-full items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-left text-sm shadow-sm hover:border-slate-300 focus:border-hero-primary focus:outline-none focus:ring-2 focus:ring-hero-primary/20"
                                        @click.stop="togglePlanMenu(row.key)"
                                        :aria-expanded="(planMenuKey === row.key).toString()"
                                    >
                                        <span
                                            class="min-w-0 flex-1 truncate normal-case tracking-normal"
                                            :class="row.plan_id ? 'font-medium text-slate-900' : 'text-slate-500'"
                                            x-text="planLabel(row.plan_id)"
                                        ></span>
                                        <i class="fa-solid fa-chevron-down shrink-0 text-[10px] text-slate-500 transition-transform" :class="planMenuKey === row.key && 'rotate-180'" aria-hidden="true"></i>
                                    </button>

                                    <div
                                        x-show="planMenuKey === row.key"
                                        x-cloak
                                        class="mt-2 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg ring-1 ring-slate-900/5"
                                    >
                                        <div class="border-b border-slate-100 p-2">
                                            <div class="relative">
                                                <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400" aria-hidden="true"></i>
                                                <input
                                                    type="text"
                                                    x-model="planQuery"
                                                    :data-plan-search="row.key"
                                                    placeholder="Search plans…"
                                                    autocomplete="off"
                                                    class="w-full rounded-lg border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-hero-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-hero-primary/20"
                                                    @keydown.enter.prevent="filteredPlans[0] && pickPlan(row, filteredPlans[0])"
                                                >
                                            </div>
                                        </div>
                                        <div class="max-h-56 overflow-y-auto py-1">
                                            <p class="px-3 py-2 text-sm text-slate-500" x-show="filteredPlans.length === 0" x-cloak>No matching plans.</p>
                                            <template x-for="plan in filteredPlans" :key="plan.id">
                                                <button
                                                    type="button"
                                                    class="flex w-full px-3 py-2.5 text-left text-sm leading-snug text-slate-800 hover:bg-slate-50"
                                                    :class="String(row.plan_id) === String(plan.id) ? 'bg-hero-primary-soft font-semibold text-hero-primary' : ''"
                                                    @click="pickPlan(row, plan)"
                                                >
                                                    <span class="whitespace-normal break-words" x-text="plan.label"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                </div>

                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Interval *
                                    <select :name="`employees[${index}][billing_interval]`" x-model="row.billing_interval" required class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal">
                                        <option value="yearly">Yearly</option>
                                        <option value="monthly">Monthly</option>
                                        <option value="onetime">One-time</option>
                                    </select>
                                </label>
                            </div>

                            <div
                                x-show="lineAmounts(row)"
                                x-cloak
                                class="mt-3 rounded-xl border border-slate-200 bg-white px-3 py-3 shadow-sm"
                            >
                                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Employee summary</div>
                                <dl class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                                        <dt class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Plan price</dt>
                                        <dd class="mt-0.5 text-sm font-semibold text-slate-900" x-text="money(lineAmounts(row)?.base)"></dd>
                                    </div>
                                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                                        <dt class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Tax (<span x-text="taxPercentLabel"></span>)</dt>
                                        <dd class="mt-0.5 text-sm font-semibold text-slate-900" x-text="money(lineAmounts(row)?.tax)"></dd>
                                    </div>
                                    <div class="rounded-lg bg-hero-primary-soft px-3 py-2">
                                        <dt class="text-[11px] font-medium uppercase tracking-wide text-hero-primary">Total</dt>
                                        <dd class="mt-0.5 text-sm font-bold text-hero-primary" x-text="money(lineAmounts(row)?.total)"></dd>
                                    </div>
                                </dl>
                                <p class="mt-2 text-[11px] text-slate-500" x-show="!lineAmounts(row)?.base" x-cloak>This plan has no price for the selected interval.</p>
                            </div>

                            <div class="mt-2 flex justify-end" x-show="rows.length > 1">
                                <button type="button" class="text-xs font-semibold text-red-600 hover:underline" x-on:click="removeRow(index)">Remove row</button>
                            </div>
                        </div>
                        <div class="hero-gold-divider" x-show="index < rows.length - 1" x-cloak aria-hidden="true"></div>
                        </div>
                    </template>
                </div>
                <div class="hero-gold-divider my-4" aria-hidden="true"></div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment decision *</div>
                    <p class="mt-1 text-xs text-slate-500">Businesses sometimes pay outside the portal in advance. Choose how this batch should be handled.</p>
                    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white px-3 py-3 text-sm shadow-sm"
                               :class="paymentDecision === 'needs_collect' ? 'border-hero-primary ring-2 ring-hero-primary/20' : 'border-slate-200'">
                            <input type="radio" name="payment_decision" value="needs_collect" class="mt-1 border-slate-300 text-hero-primary focus:ring-hero-primary" x-model="paymentDecision" required>
                            <span>
                                <span class="block font-semibold text-slate-900">Needs to collect</span>
                                <span class="mt-0.5 block text-xs text-slate-500">HR will pay this cart from the company portal.</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white px-3 py-3 text-sm shadow-sm"
                               :class="paymentDecision === 'already_paid' ? 'border-hero-primary ring-2 ring-hero-primary/20' : 'border-slate-200'">
                            <input type="radio" name="payment_decision" value="already_paid" class="mt-1 border-slate-300 text-hero-primary focus:ring-hero-primary" x-model="paymentDecision" required>
                            <span>
                                <span class="block font-semibold text-slate-900">Already paid</span>
                                <span class="mt-0.5 block text-xs text-slate-500">Paid outside the portal as advance — activate now with invoice details.</span>
                            </span>
                        </label>
                    </div>

                    <div x-show="paymentDecision === 'already_paid'" x-cloak class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Invoice reference *
                            <input
                                type="text"
                                name="invoice_reference"
                                x-model="invoiceReference"
                                :required="paymentDecision === 'already_paid'"
                                maxlength="80"
                                placeholder="External invoice / receipt #"
                                class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                            >
                        </label>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Payment source *
                            <input
                                type="text"
                                name="payment_source"
                                x-model="paymentSource"
                                :required="paymentDecision === 'already_paid'"
                                maxlength="120"
                                placeholder="e.g. Wire transfer, bank deposit, check"
                                class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                            >
                        </label>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500 sm:col-span-2">
                            Notes (optional)
                            <input type="text" name="payment_notes" maxlength="500" value="{{ old('payment_notes') }}"
                                   placeholder="Bank name, payment date, or other details"
                                   class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal">
                        </label>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500 sm:col-span-2">
                            Proof of payment / receipt *
                            <input
                                type="file"
                                name="receipt"
                                accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                                :required="paymentDecision === 'already_paid'"
                                class="mt-1 block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-hero-primary file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-hero-primary-hover"
                            >
                            <span class="mt-1 block text-[11px] font-normal normal-case tracking-normal text-slate-500">PDF or image of the wire / bank receipt (max 10 MB). Activates these rows plus any existing pending cart employees.</span>
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button type="button" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50" x-on:click="addRow()">Add row</button>
                    <div class="text-sm text-slate-700" x-show="cartTotals.count > 0" x-cloak>
                        Batch: <span class="font-semibold text-slate-900" x-text="cartTotals.count"></span>
                        · Total <span class="font-bold text-hero-primary" x-text="money(cartTotals.total)"></span>
                        <span class="text-xs text-slate-500">(incl. tax)</span>
                    </div>
                    <button
                        type="submit"
                        class="rounded-xl bg-hero-primary px-4 py-2 text-sm font-semibold text-white hover:bg-hero-primary-hover"
                        x-text="paymentDecision === 'already_paid' ? 'Save & activate (already paid)' : 'Save drafts & notify HR'"
                    ></button>
                </div>
                <p class="text-xs text-slate-500">
                    Saving always notifies the company HR person.
                    <span x-show="paymentDecision === 'needs_collect'" x-cloak>They will receive the cart invoice to pay in the portal.</span>
                    <span x-show="paymentDecision === 'already_paid'" x-cloak>They will receive confirmation that payment was already recorded and employees were activated.</span>
                </p>
            </form>
        </div>

        <div x-show="panel === 'pending'" x-cloak class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Active / existing memberships</div>
                <x-listing-search
                    :action="route('admin.companies.show', $company)"
                    :value="$employeeSearch ?? ''"
                    placeholder="Search member, membership #, plan…"
                />
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="w-12 px-4 py-3">#</th>
                            <th class="px-4 py-3">Member</th>
                            <x-listing-sort-th label="Membership #" column="membership_number" :sort="$employeeListingSort['sort'] ?? null" :direction="$employeeListingSort['direction'] ?? 'desc'" />
                            <th class="px-4 py-3">Plan</th>
                            <x-listing-sort-th label="Status" column="status" :sort="$employeeListingSort['sort'] ?? null" :direction="$employeeListingSort['direction'] ?? 'desc'" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($employees as $membership)
                            @php $mem = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first(); @endphp
                            <tr>
                                <td class="px-4 py-3 tabular-nums text-slate-500">{{ $loop->iteration }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $mem ? trim($mem->first_name.' '.$mem->last_name) : '—' }}</div>
                                    <div class="text-xs text-slate-500">{{ $mem?->email ?? '—' }}</div>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $membership->membership_number }}</td>
                                <td class="px-4 py-3">{{ $membership->plan?->name ?? '—' }}</td>
                                <td class="px-4 py-3">{{ $membership->status }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-slate-500">No paid memberships yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @php
        $taxRate = $company->tax_exempt ? 0.0 : \App\Support\TcaTax::configuredRate();
        $planSelectOptions = collect($plans)->map(function ($plan) {
            $option = is_array($plan) ? $plan : $plan->toPortalSelectOption(false);

            return [
                'id' => (string) ($option['id'] ?? ''),
                'label' => (string) ($option['label'] ?? ''),
                'search' => (string) ($option['search'] ?? mb_strtolower((string) ($option['label'] ?? ''))),
                'price' => (float) (is_array($plan) ? ($plan['price'] ?? 0) : ($plan->price ?? 0)),
                'price_monthly' => (float) (is_array($plan) ? ($plan['price_monthly'] ?? 0) : ($plan->price_monthly ?? 0)),
            ];
        })->values()->all();
    @endphp

    <script>
        function adminEmployeeDraftTable(initialPanel = 'pending') {
            const defaultInterval = @js($cart['interval'] ?? 'yearly');
            const planOptions = @js($planSelectOptions);
            const taxRate = @js($taxRate);
            const makeRow = (interval = 'yearly') => ({
                key: Math.random().toString(36).slice(2),
                first_name: '',
                last_name: '',
                email: '',
                date_of_birth: '',
                arrival_date: '',
                phone: '',
                position: '',
                duty_station: '',
                plan_id: '',
                billing_interval: interval || 'yearly',
            });

            return {
                panel: initialPanel || 'pending',
                openPanel(name) {
                    this.panel = name || 'pending';
                },
                rows: [makeRow(defaultInterval)],
                plans: planOptions,
                taxRate,
                paymentDecision: 'needs_collect',
                invoiceReference: '',
                paymentSource: '',
                planMenuKey: null,
                planQuery: '',
                init() {
                    if (window.location.hash === '#enrollment-form') {
                        this.panel = 'enrollment';
                    }
                    this._onDocPointer = (e) => {
                        if (!this.planMenuKey) return;
                        const picker = e.target?.closest?.('[data-plan-picker]');
                        if (picker) return;
                        this.closePlanMenu();
                    };
                    document.addEventListener('mousedown', this._onDocPointer, true);
                    document.addEventListener('touchstart', this._onDocPointer, true);
                    return () => {
                        document.removeEventListener('mousedown', this._onDocPointer, true);
                        document.removeEventListener('touchstart', this._onDocPointer, true);
                    };
                },
                get taxPercentLabel() {
                    return Math.round(this.taxRate * 1000) / 10 + '%';
                },
                get filteredPlans() {
                    const q = (this.planQuery || '').trim().toLowerCase();
                    if (!q) return this.plans;
                    return this.plans.filter((plan) => String(plan.search || plan.label || '').toLowerCase().includes(q));
                },
                get cartTotals() {
                    let base = 0;
                    let tax = 0;
                    let count = 0;
                    this.rows.forEach((row) => {
                        const amounts = this.lineAmounts(row);
                        if (!amounts) return;
                        base += amounts.base;
                        tax += amounts.tax;
                        count += 1;
                    });
                    return {
                        count,
                        base: Math.round(base * 100) / 100,
                        tax: Math.round(tax * 100) / 100,
                        total: Math.round((base + tax) * 100) / 100,
                    };
                },
                planLabel(id) {
                    if (!id) return 'Select plan';
                    const match = this.plans.find((plan) => String(plan.id) === String(id));
                    return match ? match.label : 'Select plan';
                },
                lineAmounts(row) {
                    if (!row?.plan_id) return null;
                    const plan = this.plans.find((item) => String(item.id) === String(row.plan_id));
                    if (!plan) return null;

                    const interval = String(row.billing_interval || 'yearly').toLowerCase();
                    let unit = 0;
                    if (interval === 'onetime') {
                        unit = Number(plan.price) || 0;
                    } else if (interval === 'monthly') {
                        unit = Number(plan.price_monthly) || Number(plan.price) || 0;
                    } else {
                        unit = Number(plan.price) || 0;
                        if (unit <= 0 && Number(plan.price_monthly) > 0) {
                            unit = Math.round(Number(plan.price_monthly) * 12 * 100) / 100;
                        }
                    }

                    if (unit <= 0) {
                        return { base: 0, tax: 0, total: 0 };
                    }

                    const base = Math.round(unit * 100) / 100;
                    const tax = Math.round(base * this.taxRate * 100) / 100;
                    return {
                        base,
                        tax,
                        total: Math.round((base + tax) * 100) / 100,
                    };
                },
                money(value) {
                    const amount = Number(value);
                    if (!Number.isFinite(amount)) return '—';
                    return '$' + amount.toFixed(2);
                },
                togglePlanMenu(key) {
                    if (this.planMenuKey === key) {
                        this.closePlanMenu();
                        return;
                    }
                    this.planMenuKey = key;
                    this.planQuery = '';
                    this.$nextTick(() => {
                        document.querySelector(`[data-plan-search="${key}"]`)?.focus();
                    });
                },
                closePlanMenu() {
                    this.planMenuKey = null;
                    this.planQuery = '';
                },
                pickPlan(row, plan) {
                    row.plan_id = String(plan.id);
                    this.closePlanMenu();
                },
                addRow() {
                    const interval = this.rows[0]?.billing_interval || defaultInterval || 'yearly';
                    this.rows.push(makeRow(interval));
                    this.$nextTick(() => window.initHeroDatePickers && window.initHeroDatePickers());
                },
                async removeRow(index) {
                    if (this.rows.length <= 1) {
                        return;
                    }
                    const row = this.rows[index] || {};
                    const label = [row.first_name, row.last_name].filter(Boolean).join(' ').trim() || `row ${index + 1}`;
                    const ok = window.heroConfirm
                        ? await window.heroConfirm({
                            title: 'Remove this employee row?',
                            text: `Remove ${label} from the form before saving?`,
                            confirmText: 'Yes, remove',
                            cancelText: 'Cancel',
                        })
                        : false;
                    if (!ok) {
                        return;
                    }
                    this.rows.splice(index, 1);
                },
            };
        }
    </script>
</x-portal-layout>
