<x-public-layout>
    <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-10 sm:px-6">
        <div>
            <div class="text-sm font-medium text-hero-primary">HERO Client Rescue</div>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Pay company invoice</h1>
            <p class="mt-1 text-sm text-slate-600">
                {{ $company->name }} — invoice <span class="font-mono">{{ $payment->invoice_number }}</span>.
                No portal login required for this secure payment link.
            </p>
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
                    <div class="text-sm font-semibold text-slate-900">Billing &amp; card</div>
                </div>
                <form id="usa-payments-form" method="POST" action="{{ route('company.pay.submit', ['token' => $token]) }}" class="space-y-4 p-6">
                    @csrf
                    <input type="hidden" name="payment_token" id="payment_token" value="">

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">First name</label>
                            <input type="text" name="first_name" required value="{{ old('first_name', $prefill['first_name'] ?? '') }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Last name</label>
                            <input type="text" name="last_name" required value="{{ old('last_name', $prefill['last_name'] ?? '') }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Email</label>
                        <input type="email" name="email" required value="{{ old('email', $prefill['email'] ?? '') }}"
                               class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Phone</label>
                            <input type="text" name="phone" required value="{{ old('phone', $prefill['phone'] ?? $company->phone) }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Country</label>
                            <input type="text" name="country" required value="{{ old('country', $company->country ?: 'USA') }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">State</label>
                            <input type="text" name="state" required value="{{ old('state', $company->billing_state) }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">City</label>
                            <input type="text" name="city" required value="{{ old('city', $company->city) }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Street</label>
                        <input type="text" name="street" required value="{{ old('street', $company->address_line1) }}"
                               class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">ZIP / Postal code</label>
                        <input type="text" name="zip_code" required value="{{ old('zip_code', $company->postal_code) }}"
                               class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                    </div>

                    <div class="space-y-3">
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Card number</label>
                            <div id="usa-payments-ccnumber" class="collectjs-field"></div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Expiration</label>
                                <div id="usa-payments-ccexp" class="collectjs-field"></div>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">CVV</label>
                                <div id="usa-payments-cvv" class="collectjs-field"></div>
                            </div>
                        </div>
                        <p class="text-[11px] leading-relaxed text-slate-500">Processed securely by USA Payments. HERO never sees or stores the full card number.</p>
                        <p id="usa-payments-error" class="hidden text-sm text-red-600"></p>
                    </div>

                    <button type="submit" id="usa-payments-submit"
                            class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-5 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                        Pay ${{ number_format((float) $payment->amount, 2) }}
                    </button>
                </form>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Invoice summary</div>
                </div>
                <div class="space-y-3 p-6 text-sm text-slate-700">
                    <div class="font-mono text-xs text-slate-500">{{ $payment->invoice_number }}</div>
                    <div class="font-semibold text-slate-900">{{ $payment->description ?: 'Company invoice' }}</div>
                    @if ($payment->employee_count)
                        <div class="text-xs text-slate-500">{{ $payment->employee_count }} seat(s) · {{ $payment->billing_interval ?: '—' }}</div>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-slate-100 pt-3">
                        <span>Subtotal</span><span class="font-semibold">${{ number_format((float) $payment->subtotal, 2) }}</span>
                    </div>
                    <div class="flex justify-between gap-3">
                        <span>{{ $taxLabel }}</span><span class="font-semibold">${{ number_format((float) $payment->tax, 2) }}</span>
                    </div>
                    <div class="flex justify-between gap-3 border-t border-slate-200 pt-4 text-base font-bold">
                        <span>Total due</span><span>${{ number_format((float) $payment->amount, 2) }}</span>
                    </div>
                    @if ($payment->due_at)
                        <p class="text-xs text-slate-500">Due {{ $payment->due_at->format('M j, Y') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <style>
        .collectjs-field {
            position: relative;
            display: block;
            box-sizing: border-box;
            min-height: 2.75rem;
            height: 2.75rem;
            overflow: hidden;
            border-radius: 0.5rem;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
        }
        .collectjs-field iframe {
            display: block !important;
            box-sizing: border-box !important;
            width: 100% !important;
            height: 2.625rem !important;
            margin: 0 !important;
            border: 0 !important;
            background: transparent !important;
        }
    </style>
    <script src="{{ $collectJsUrl }}" data-tokenization-key="{{ $tokenizationKey }}"></script>
    <script>
        (function () {
            const form = document.getElementById('usa-payments-form');
            const tokenInput = document.getElementById('payment_token');
            const errorEl = document.getElementById('usa-payments-error');
            const submitBtn = document.getElementById('usa-payments-submit');
            if (!form || typeof CollectJS === 'undefined') return;

            const noBorderCss = {
                'border-style': 'none',
                'border-width': '0px',
                'border-color': 'transparent',
                'border-radius': '0px',
                'outline-style': 'none',
                'outline-width': '0px',
                'outline-color': 'transparent',
                'box-shadow': 'none',
            };

            CollectJS.configure({
                paymentSelector: '#usa-payments-submit',
                variant: 'inline',
                styleSniffer: false,
                googleFont: 'Inter:400',
                customCss: Object.assign({
                    'background-color': 'transparent',
                    'color': '#0f172a',
                    'font-size': '14px',
                    'height': '44px',
                    'padding': '10px 12px',
                    'width': '100%',
                }, noBorderCss),
                invalidCss: Object.assign({
                    'background-color': 'transparent',
                    'color': '#0f172a',
                    'font-size': '14px',
                    'height': '44px',
                    'padding': '10px 12px',
                    'width': '100%',
                }, noBorderCss),
                fields: {
                    ccnumber: { selector: '#usa-payments-ccnumber', title: 'Card number', placeholder: 'Card number' },
                    ccexp: { selector: '#usa-payments-ccexp', title: 'Expiration', placeholder: 'MM / YY' },
                    cvv: { selector: '#usa-payments-cvv', title: 'CVV', placeholder: 'CVV' },
                },
                callback: function (response) {
                    if (!response || !response.token) {
                        if (errorEl) {
                            errorEl.textContent = 'Unable to tokenize the card. Please try again.';
                            errorEl.classList.remove('hidden');
                        }
                        return;
                    }
                    tokenInput.value = response.token;
                    if (submitBtn) submitBtn.disabled = true;
                    form.submit();
                },
            });
        })();
    </script>
</x-public-layout>
