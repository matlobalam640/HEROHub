<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-sm font-medium text-hero-primary">Business / Corporate</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Payment history &amp; invoices</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $company->name }} — recurring invoices use plan pricing × active employees. Pay due invoices by card or mark as paid with a wire receipt.</p>
                @if ($company->tax_exempt)
                    <p class="mt-2">
                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">Tax exempt (TCA waived)</span>
                    </p>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <x-listing-search
                    :action="route('business.payments.index')"
                    :value="$search ?? ''"
                    placeholder="Search invoice #, description, ref…"
                    class="sm:justify-end"
                />
                <a href="{{ route('business.portal') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary">← Portal</a>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        @if ($duePayments->isNotEmpty())
            <div class="overflow-hidden rounded-2xl border border-amber-200/80 bg-white shadow-md shadow-amber-100/40 ring-1 ring-amber-100">
                <div class="border-b border-amber-100 bg-gradient-to-r from-amber-50 to-orange-50 px-6 py-4">
                    <div class="text-sm font-semibold text-amber-950">Unpaid invoices</div>
                    <div class="text-xs text-amber-800">Pay by card (USA Payments) or mark as paid and upload a wire / bank receipt.</div>
                </div>
                <div class="p-6">
                    <div class="overflow-x-auto rounded-xl border border-amber-100">
                        <table class="min-w-full divide-y divide-amber-100 text-sm">
                            <thead class="bg-amber-50/60 text-slate-600">
                                <tr>
                                    <x-listing-sort-th class="px-3 py-2 text-left" label="Invoice" column="invoice" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                                    <x-listing-sort-th class="px-3 py-2 text-left" label="Description" column="description" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                                    <x-listing-sort-th class="px-3 py-2 text-left" label="Due" column="due" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                                    <x-listing-sort-th class="px-3 py-2 text-left" label="Amount" column="amount" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                                    <th class="px-3 py-2 text-left font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-amber-50 bg-white">
                                @foreach ($duePayments as $payment)
                                    <tr>
                                        <td class="px-3 py-3 font-mono text-xs">{{ $payment->invoice_number }}</td>
                                        <td class="px-3 py-3">
                                            <div>{{ $payment->description ?: 'Company invoice' }}</div>
                                            @if ($payment->employee_count)
                                                <div class="text-xs text-slate-500">{{ $payment->employee_count }} employee(s) · {{ $payment->billing_interval ?: '—' }}</div>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 text-slate-700">
                                            <span class="inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">Due</span>
                                            <div class="mt-1 text-xs text-slate-500">{{ $payment->due_at?->format('M j, Y') ?? '—' }}</div>
                                        </td>
                                        <td class="px-3 py-3 font-semibold">${{ number_format((float) $payment->amount, 2) }}</td>
                                        <td class="px-3 py-3">
                                            <div class="flex flex-wrap gap-2">
                                                @if ($usaPaymentsEnabled)
                                                    <a href="{{ route('business.payments.pay.show', ['invoiceNumber' => $payment->invoice_number]) }}"
                                                       class="inline-flex items-center rounded-lg bg-hero-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-hero-primary-hover">
                                                        Pay with card
                                                    </a>
                                                @endif
                                                <a href="{{ route('business.payments.mark-paid.show', ['invoiceNumber' => $payment->invoice_number]) }}"
                                                   class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:border-hero-primary">
                                                    Mark paid (wire)
                                                </a>
                                                <a href="{{ route('business.payments.invoice', ['invoiceNumber' => $payment->invoice_number]) }}"
                                                   download="HERO-company-invoice-{{ $payment->invoice_number }}.pdf"
                                                   data-no-page-loader
                                                   class="inline-flex items-center text-xs font-semibold text-hero-primary hover:underline">
                                                    Download PDF
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @elseif ($upcoming)
            <div class="overflow-hidden rounded-2xl border border-sky-200/80 bg-white shadow-md shadow-sky-100/40 ring-1 ring-sky-100">
                <div class="border-b border-sky-100 bg-gradient-to-r from-sky-50 to-slate-50 px-6 py-4">
                    <div class="text-sm font-semibold text-sky-950">Upcoming invoice</div>
                    <div class="text-xs text-sky-800">You can pay early by card, or mark as paid and upload a wire / bank receipt.</div>
                </div>
                <div class="p-6">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div class="font-mono text-xs text-slate-500">{{ $upcoming['invoice_number'] }}</div>
                            <div class="mt-1 text-sm font-semibold text-slate-900">
                                Recurring company invoice — {{ $upcoming['unit_label'] }} ({{ $upcoming['interval'] }})
                            </div>
                            <div class="mt-1 text-xs text-slate-500">
                                {{ $upcoming['employee_count'] }} employee(s)
                                · Due {{ $upcoming['due_at']->format('M j, Y') }}
                            </div>
                            <div class="mt-4 flex flex-wrap gap-2">
                                @if ($usaPaymentsEnabled)
                                    <form method="POST" action="{{ route('business.payments.upcoming.pay') }}">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center rounded-lg bg-hero-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-hero-primary-hover">
                                            Pay with card
                                        </button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('business.payments.upcoming.mark-paid') }}">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:border-hero-primary">
                                        Mark paid (wire)
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="text-xs text-slate-500">Estimated total</div>
                            <div class="text-xl font-semibold text-slate-900">${{ number_format((float) $upcoming['total'], 2) }}</div>
                            <div class="text-xs text-slate-500">
                                Subtotal ${{ number_format((float) $upcoming['subtotal'], 2) }}
                                · Tax ${{ number_format((float) $upcoming['tax'], 2) }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-md shadow-slate-200/50 ring-1 ring-slate-100">
            <div class="border-b border-slate-100 bg-gradient-to-r from-slate-50 to-[color:var(--dashboard-gold-soft)] px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Payment history</div>
                <div class="text-xs text-slate-500">Paid invoices from employee cart, company billing, and wire settlements</div>
            </div>
            <div class="p-6">
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-slate-600">
                            <tr>
                                <x-listing-sort-th class="px-3 py-2 text-left" label="Invoice" column="invoice" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                                <x-listing-sort-th class="px-3 py-2 text-left" label="Description" column="description" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                                <x-listing-sort-th class="px-3 py-2 text-left" label="Status" column="status" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                                <x-listing-sort-th class="px-3 py-2 text-left" label="Paid" column="paid_at" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                                <x-listing-sort-th class="px-3 py-2 text-left" label="Amount" column="amount" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                                <th class="px-3 py-2 text-left font-semibold">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($historyPayments as $payment)
                                <tr>
                                    <td class="px-3 py-2 font-mono text-xs">{{ $payment->invoice_number }}</td>
                                    <td class="px-3 py-2">
                                        <div>{{ $payment->description ?: 'Company payment' }}</div>
                                        @if($payment->employee_count)
                                            <div class="text-xs text-slate-500">{{ $payment->employee_count }} employee(s) · {{ $payment->billing_interval ?: '—' }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        <span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">{{ ucfirst((string) $payment->status) }}</span>
                                        @if ($payment->provider === 'wire')
                                            <div class="mt-1 text-xs text-slate-500">Wire / bank transfer</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-sm text-slate-700">
                                        <div>{{ $payment->paid_at?->format('M j, Y g:i A') ?? '—' }}</div>
                                        @if ($payment->provider_reference)
                                            <div class="text-xs text-slate-500">Ref: {{ $payment->provider_reference }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 font-semibold">${{ number_format((float) $payment->amount, 2) }}</td>
                                    <td class="px-3 py-2">
                                        <div class="flex flex-col gap-1">
                                            <a href="{{ route('business.payments.invoice', ['invoiceNumber' => $payment->invoice_number]) }}"
                                               download="HERO-company-invoice-{{ $payment->invoice_number }}.pdf"
                                               data-no-page-loader
                                               class="text-xs font-semibold text-hero-primary hover:underline">
                                                Download invoice
                                            </a>
                                            @if ($payment->hasReceipt())
                                                <a href="{{ route('business.payments.receipt', ['invoiceNumber' => $payment->invoice_number]) }}"
                                                   data-no-page-loader
                                                   class="text-xs font-semibold text-slate-600 hover:underline">
                                                    View receipt
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-3 py-8 text-center text-slate-500">
                                        No paid invoices yet. Recurring invoices and cart payments will appear here after payment.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-5 flex flex-wrap gap-3">
                    <a href="{{ route('business.employees.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:border-hero-primary hover:text-hero-primary">
                        Manage employees
                    </a>
                    <a href="{{ route('business.billing.edit') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:border-hero-primary hover:text-hero-primary">
                        Company billing
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-portal-layout>
