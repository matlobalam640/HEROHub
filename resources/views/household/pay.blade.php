<x-public-layout>
    <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-10 sm:px-6">
        <div>
            <div class="text-sm font-medium text-hero-primary">HERO Client Rescue</div>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Complete your household payment</h1>
            <p class="mt-1 text-sm text-slate-600">
                Package <span class="font-mono">{{ $order->reference }}</span> activates when payment succeeds.
                A portal invite email will follow so you can create your password and manage every membership in one login.
            </p>
            <a href="{{ route('household.pay.invoice', ['token' => $token]) }}"
               data-no-page-loader
               class="mt-3 inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:border-hero-primary hover:text-hero-primary">
                <i class="fa-solid fa-file-pdf text-red-600" aria-hidden="true"></i>
                Download invoice PDF
            </a>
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

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Payment details</div>
                </div>
                <div class="p-6">
                    <form id="usa-payments-form" method="POST" action="{{ route('household.pay.submit', ['token' => $token]) }}" class="space-y-4">
                        @csrf
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">First name</label>
                                <input type="text" name="first_name" required value="{{ old('first_name', $order->payer_first_name) }}"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Last name</label>
                                <input type="text" name="last_name" required value="{{ old('last_name', $order->payer_last_name) }}"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Email</label>
                            <input type="email" name="email" required value="{{ old('email', $prefillEmail) }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Phone</label>
                                <input type="text" name="phone" required value="{{ old('phone', $order->payer_phone) }}"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Company</label>
                                <input type="text" name="company" value="{{ old('company', 'Household') }}"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Industry</label>
                            <input type="text" name="industry" value="{{ old('industry', 'Membership') }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Country</label>
                                <input type="text" name="country" required value="{{ old('country') }}"
                                       placeholder="e.g. Haiti or US"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                                <p class="mt-1 text-xs text-slate-500">Use the card’s billing country (Haiti cards: Haiti / HT — not USA).</p>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">State</label>
                                <input type="text" name="state" required value="{{ old('state') }}"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">City</label>
                                <input type="text" name="city" required value="{{ old('city') }}"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Zip code</label>
                                <input type="text" name="zip_code" required value="{{ old('zip_code') }}"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Street address</label>
                            <input type="text" name="street" required value="{{ old('street') }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4">
                            <div class="mb-3 text-sm font-semibold text-slate-900">Card details</div>
                            <div id="ccnumber" class="mb-3"></div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div id="ccexp"></div>
                                <div id="cvv"></div>
                            </div>
                        </div>

                        <button type="button" id="paybtn"
                                class="rounded-lg bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                            Pay ${{ number_format($amounts['total'], 2) }}
                        </button>
                    </form>
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Package summary</div>
                </div>
                <div class="space-y-3 p-6 text-sm text-slate-700">
                    @foreach ($order->lines as $line)
                        <div>
                            <div class="flex justify-between gap-3">
                                <span>{{ $line->plan?->name ?? 'Plan' }}</span>
                                <span class="font-semibold">${{ number_format((float) $line->line_total, 2) }}</span>
                            </div>
                            @php
                                $names = collect($line->covered_people ?? [])->map(fn ($p) => trim(($p['first_name'] ?? '').' '.($p['last_name'] ?? '')))->filter()->implode(', ');
                            @endphp
                            @if ($names !== '')
                                <div class="mt-0.5 text-xs text-slate-500">{{ $names }}</div>
                            @endif
                        </div>
                    @endforeach
                    <div class="flex justify-between gap-3 border-t border-slate-100 pt-3">
                        <span>Subtotal</span>
                        <span class="font-semibold">${{ number_format($amounts['base'], 2) }}</span>
                    </div>
                    @if (((float) ($amounts['discount'] ?? 0)) > 0)
                        <div class="flex justify-between gap-3 text-emerald-800">
                            <span>Discount</span>
                            <span class="font-semibold">-${{ number_format((float) $amounts['discount'], 2) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between gap-3">
                        <span>{{ $taxLabel }}</span>
                        <span class="font-semibold">${{ number_format($amounts['tax'], 2) }}</span>
                    </div>
                    @if (! empty($taxExempt))
                        <p class="text-xs font-semibold text-emerald-700">TCA waived — tax-exempt package</p>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-slate-200 pt-4 text-base font-bold">
                        <span>Total</span><span>${{ number_format($amounts['total'], 2) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script
            src="{{ config('usa_payments.collect_js_url') }}"
            data-tokenization-key="{{ config('usa_payments.tokenization_key') }}"
            data-payment-selector="#paybtn"
            data-variant="inline"
            data-style-sniffer="false"
            data-field-cvv-display="required"
            data-field-ccnumber-selector="#ccnumber"
            data-field-ccnumber-title="Card number"
            data-field-ccnumber-placeholder="Card number"
            data-field-ccexp-selector="#ccexp"
            data-field-ccexp-title="Expiration"
            data-field-ccexp-placeholder="MM / YY"
            data-field-cvv-selector="#cvv"
            data-field-cvv-title="CVV"
            data-field-cvv-placeholder="CVV"
            data-currency="USD"
            data-country="US"
            data-custom-css='{"padding":"0.625rem 0.75rem","background-color":"#ffffff","color":"#0f172a","width":"100%","font-size":"0.875rem","border":"1px solid #e2e8f0","border-radius":"0.5rem","outline":"0"}'
            data-invalid-css='{"background-color":"#fef2f2","padding":"0.625rem 0.75rem","color":"#0f172a","width":"100%","font-size":"0.875rem","border":"1px solid #fecaca","border-radius":"0.5rem","outline":"0"}'
            data-valid-css='{"background-color":"#f0fdf4","padding":"0.625rem 0.75rem","color":"#0f172a","width":"100%","font-size":"0.875rem","border":"1px solid #bbf7d0","border-radius":"0.5rem","outline":"0"}'
        ></script>
    @endpush
</x-public-layout>
