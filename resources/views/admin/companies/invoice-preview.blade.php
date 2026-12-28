<x-portal-layout>
    <div class="w-full max-w-4xl space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <a href="{{ route('admin.companies.show', [$company, 'panel' => 'invoices']) }}" class="text-sm font-semibold text-[color:var(--hero-primary)] hover:underline">← Back to company</a>
                <h1 class="mt-2 text-2xl font-semibold text-slate-900">Invoice {{ $payment->invoice_number }}</h1>
                <p class="text-sm text-slate-600">{{ $company->name }} · review before sending</p>
            </div>
            <div class="text-right text-sm">
                <div class="font-semibold capitalize text-slate-900">{{ $payment->status }}</div>
                <div class="text-slate-500">Due {{ optional($payment->due_at)->format('M j, Y') ?? '—' }}</div>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="hero-portal-panel space-y-4 p-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Bill to</div>
                    <div class="mt-1 text-sm font-medium text-slate-900">{{ $company->name }}</div>
                    <div class="text-sm text-slate-600">{{ $company->billing_email ?: ($company->ownerUser?->email ?? '—') }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount due</div>
                    <div class="mt-1 text-2xl font-semibold text-slate-900">${{ number_format((float) $payment->amount, 2) }}</div>
                    <div class="text-xs text-slate-500">
                        Subtotal ${{ number_format((float) $payment->subtotal, 2) }}
                        · Tax ${{ number_format((float) $payment->tax, 2) }}
                    </div>
                </div>
            </div>

            <div>
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Description</div>
                <div class="mt-1 text-sm text-slate-800">{{ $payment->description ?: 'Company invoice' }}</div>
                <div class="mt-1 text-xs text-slate-500">
                    {{ $payment->employee_count }} seat{{ (int) $payment->employee_count === 1 ? '' : 's' }}
                    · {{ ucfirst((string) ($payment->billing_interval ?: 'yearly')) }} billing
                </div>
            </div>

            @if ($enrollment && is_array($enrollment->plan_quantities) && count($enrollment->plan_quantities))
                <div>
                    <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Plans on this invoice</div>
                    <div class="overflow-x-auto rounded-xl border border-slate-100">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-2">Plan</th>
                                    <th class="px-4 py-2">Employees</th>
                                    <th class="px-4 py-2">Unit</th>
                                    <th class="px-4 py-2">Line</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                @foreach ($enrollment->plan_quantities as $line)
                                    <tr>
                                        <td class="px-4 py-2 font-medium text-slate-900">
                                            {{ $line['code'] ?? 'Plan' }}
                                            @if (! empty($line['name']))
                                                <span class="font-normal text-slate-500">— {{ $line['name'] }}</span>
                                            @endif
                                        </td>
                                        <td class="px-4 py-2 text-slate-700">{{ $line['qty'] ?? 0 }}</td>
                                        <td class="px-4 py-2 text-slate-700">${{ number_format((float) ($line['unit_price'] ?? 0), 2) }}</td>
                                        <td class="px-4 py-2 font-medium text-slate-900">${{ number_format((float) ($line['line_total'] ?? 0), 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if (! empty($canEditEnrollmentInvoice) && $enrollment)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    This enrollment is unpaid, so plans and employee counts can still be changed.
                    <a href="{{ route('admin.companies.show', ['company' => $company, 'panel' => 'enrollment']) }}" class="font-semibold text-[color:var(--hero-primary)] hover:underline">Edit enrollment</a>
                </div>
            @elseif (! empty($canEditCartInvoice))
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    This cart invoice is unpaid. Change employee plans on the pending drafts list and this invoice updates automatically.
                    <a href="{{ route('admin.companies.show', [$company, 'panel' => 'pending']) }}" class="font-semibold text-[color:var(--hero-primary)] hover:underline">Edit employee plans</a>
                </div>
            @endif
        </div>

        <div class="hero-portal-panel space-y-4 p-6">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Send or download</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Review the invoice above, then email it to the company or download the PDF.
                    @if ($recipientEmail)
                        Recipient: <span class="font-medium text-slate-900">{{ $recipientEmail }}</span>
                    @else
                        <span class="font-medium text-rose-700">No billing/HR email on file.</span>
                    @endif
                </p>
            </div>

            @if ($payment->isDue() && $payment->paymentUrl())
                <x-copyable-link
                    :url="$payment->paymentUrl()"
                    label="Invoice payment link"
                    :hint="$payment->paymentLinkIsExpired()
                        ? 'This link has expired. Refresh this page to generate a fresh guest payment link.'
                        : ('Share via WhatsApp — no portal login required. Expires '.optional($payment->payment_link_expires_at)->format('M j, Y').'.')"
                />
            @endif

            <div class="flex flex-wrap gap-3">
                <a
                    href="{{ route('admin.companies.payments.invoice', [$company, $payment->invoice_number]) }}"
                    data-no-page-loader
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 shadow-sm hover:bg-slate-50"
                >
                    <i class="fa-solid fa-file-pdf text-red-600" aria-hidden="true"></i>
                    Download PDF
                </a>

                @if ($recipientEmail)
                    <form
                        method="POST"
                        action="{{ route('admin.companies.payments.send', [$company, $payment->invoice_number]) }}"
                        data-swal-title="Send invoice email?"
                        data-swal-confirm="Email invoice {{ $payment->invoice_number }} (PDF attached) to {{ $recipientEmail }}?"
                        data-swal-confirm-text="Yes, send invoice"
                        data-swal-cancel-text="Cancel"
                    >
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white">
                            <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                            Send invoice
                        </button>
                    </form>
                @endif

                <a
                    href="{{ route('admin.companies.show', [$company, 'panel' => 'invoices']) }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >
                    Open company invoices
                </a>
            </div>
        </div>
    </div>
</x-portal-layout>
