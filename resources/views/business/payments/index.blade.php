<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-sm font-medium text-hero-primary">Business / Corporate</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Payment history &amp; invoices</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $company->name }} — recurring invoices use plan pricing × active employees. Due and paid invoices are listed below.</p>
                @if ($company->tax_exempt)
                    <p class="mt-2">
                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">Tax exempt (TCA waived)</span>
                    </p>
                @endif
            </div>
            <a href="{{ route('business.portal') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary">← Portal</a>
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-md shadow-slate-200/50 ring-1 ring-slate-100">
            <div class="border-b border-slate-100 bg-gradient-to-r from-slate-50 to-[color:var(--dashboard-gold-soft)] px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Invoices</div>
                <div class="text-xs text-slate-500">Employee cart and company billing charges</div>
            </div>
            <div class="p-6">
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">Invoice</th>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">Description</th>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">Status</th>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">Due / paid</th>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">Amount</th>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($payments as $payment)
                                <tr>
                                    <td class="px-3 py-2 font-mono text-xs">{{ $payment->invoice_number }}</td>
                                    <td class="px-3 py-2">
                                        <div>{{ $payment->description ?: 'Company payment' }}</div>
                                        @if($payment->employee_count)
                                            <div class="text-xs text-slate-500">{{ $payment->employee_count }} employee(s) · {{ $payment->billing_interval ?: '—' }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2">
                                        @if ($payment->status === 'due')
                                            <span class="inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">Due</span>
                                        @else
                                            <span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">{{ ucfirst((string) $payment->status) }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-sm text-slate-700">
                                        @if ($payment->due_at)
                                            <div>Due {{ $payment->due_at->format('M j, Y') }}</div>
                                        @endif
                                        <div class="text-xs text-slate-500">{{ $payment->paid_at?->format('M j, Y g:i A') ?? ($payment->status === 'due' ? 'Unpaid' : '—') }}</div>
                                    </td>
                                    <td class="px-3 py-2 font-semibold">${{ number_format((float) $payment->amount, 2) }}</td>
                                    <td class="px-3 py-2">
                                        <a href="{{ route('business.payments.invoice', ['invoiceNumber' => $payment->invoice_number]) }}"
                                           download="HERO-company-invoice-{{ $payment->invoice_number }}.pdf"
                                           data-no-page-loader
                                           class="text-xs font-semibold text-hero-primary hover:underline">
                                            Download invoice
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-3 py-8 text-center text-slate-500">
                                        No payment history yet. Recurring invoices (plan pricing × employees) and cart payments will appear here.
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
