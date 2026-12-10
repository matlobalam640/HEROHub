<x-portal-layout>
    <div class="w-full max-w-3xl space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-sm font-medium text-hero-primary">Business / Corporate</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Mark invoice as paid</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $company->name }} — upload wire / bank transfer proof for {{ $payment->invoice_number }}.</p>
            </div>
            <a href="{{ route('business.payments.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary">← Invoices</a>
        </div>

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-md">
            <div class="border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Invoice details</div>
            </div>
            <div class="space-y-1 px-6 py-4 text-sm">
                <div class="font-mono text-xs text-slate-500">{{ $payment->invoice_number }}</div>
                <div class="font-semibold text-slate-900">{{ $payment->description ?: 'Company invoice' }}</div>
                <div class="text-slate-600">
                    Amount due: <span class="font-semibold text-slate-900">${{ number_format((float) $payment->amount, 2) }}</span>
                    @if ($payment->due_at)
                        · Due {{ $payment->due_at->format('M j, Y') }}
                    @endif
                </div>
            </div>

            <form method="POST" action="{{ route('business.payments.mark-paid.store', ['invoiceNumber' => $payment->invoice_number]) }}" enctype="multipart/form-data" class="space-y-4 border-t border-slate-100 px-6 py-5">
                @csrf

                <div>
                    <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Wire / bank reference (optional)</label>
                    <input type="text" name="provider_reference" value="{{ old('provider_reference') }}" maxlength="120"
                           placeholder="e.g. wire confirmation # or bank txn id"
                           class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Notes (optional)</label>
                    <textarea name="payment_notes" rows="3" maxlength="500" placeholder="Payment date, bank name, or other details"
                              class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">{{ old('payment_notes') }}</textarea>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Proof of payment (required)</label>
                    <input type="file" name="receipt" required accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                           class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-hero-primary file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-hero-primary-hover">
                    <p class="mt-1 text-xs text-slate-500">PDF or image of the wire receipt / bank confirmation (max 10 MB).</p>
                </div>

                <div class="flex flex-wrap gap-3 pt-2">
                    <button type="submit" class="inline-flex items-center rounded-xl bg-hero-primary px-5 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                        Mark as paid &amp; upload receipt
                    </button>
                    @if (\App\Services\UsaPaymentsMembershipCheckoutService::isEnabled())
                        <a href="{{ route('business.payments.pay.show', ['invoiceNumber' => $payment->invoice_number]) }}"
                           class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:border-hero-primary">
                            Pay with card instead
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>
</x-portal-layout>
