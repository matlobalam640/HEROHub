<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-sm font-medium text-hero-primary">Business / Corporate</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Pay invoice</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $company->name }} — pay {{ $payment->invoice_number }} by card via USA Payments.</p>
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

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-md">
                <div class="border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Billing &amp; card</div>
                </div>
                <form id="usa-payments-form" method="POST" action="{{ route('business.payments.pay.store', ['invoiceNumber' => $payment->invoice_number]) }}" class="space-y-4 p-6">
                    @csrf
                    <input type="hidden" name="payment_token" id="payment_token" value="">

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">First name</label>
                            <input type="text" name="first_name" required value="{{ old('first_name', strtok($owner->name ?? '', ' ')) }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Last name</label>
                            <input type="text" name="last_name" required value="{{ old('last_name') }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Email</label>
                        <input type="email" name="email" required value="{{ old('email', $owner->email) }}"
                               class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Phone</label>
                            <input type="text" name="phone" required value="{{ old('phone', $company->phone) }}"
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

            <div class="space-y-4">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Invoice summary</div>
                    <div class="mt-3 font-mono text-xs text-slate-500">{{ $payment->invoice_number }}</div>
                    <div class="mt-1 text-sm font-semibold text-slate-900">{{ $payment->description ?: 'Company invoice' }}</div>
                    @if ($payment->employee_count)
                        <div class="mt-1 text-xs text-slate-500">{{ $payment->employee_count }} employee(s) · {{ $payment->billing_interval ?: '—' }}</div>
                    @endif
                    <div class="mt-3 space-y-1 border-t border-slate-100 pt-3 text-sm">
                        <div class="flex justify-between text-slate-600"><span>Subtotal</span><span>${{ number_format((float) $payment->subtotal, 2) }}</span></div>
                        <div class="flex justify-between text-slate-600"><span>Tax</span><span>${{ number_format((float) $payment->tax, 2) }}</span></div>
                        <div class="flex justify-between font-semibold text-slate-900"><span>Total due</span><span>${{ number_format((float) $payment->amount, 2) }}</span></div>
                        @if ($payment->due_at)
                            <p class="pt-2 text-xs text-slate-500">Due {{ $payment->due_at->format('M j, Y') }}</p>
                        @endif
                    </div>
                    <a href="{{ route('business.payments.mark-paid.show', ['invoiceNumber' => $payment->invoice_number]) }}"
                       class="mt-4 inline-flex text-xs font-semibold text-hero-primary hover:underline">
                        Prefer wire? Mark paid &amp; upload receipt →
                    </a>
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
                transition: border-color .15s ease, box-shadow .15s ease, background-color .15s ease;
            }
            .collectjs-field:focus-within {
                border-color: var(--hero-primary, #1e3a5f);
                background: #fff;
                box-shadow: 0 0 0 3px color-mix(in srgb, var(--hero-primary, #1e3a5f) 18%, transparent);
            }
            .collectjs-field.is-invalid {
                border-color: #ef4444;
            }
            .collectjs-field iframe {
                display: block !important;
                box-sizing: border-box !important;
                width: 100% !important;
                max-width: 100% !important;
                height: 2.625rem !important;
                margin: 0 !important;
                padding: 0 !important;
                border: 0 !important;
                outline: 0 !important;
                background: transparent !important;
                box-shadow: none !important;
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

                // Collect.js ignores shorthand border/outline — use explicit supported properties.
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
                        'height': '42px',
                        'line-height': '42px',
                        'padding': '0px 12px',
                        'margin-top': '0px',
                        'margin-bottom': '0px',
                        'font-size': '14px',
                        'font-family': 'Inter, ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif',
                        'font-weight': '400',
                        'color': '#0f172a',
                        'vertical-align': 'middle',
                    }, noBorderCss),
                    placeholderCss: {
                        'color': '#94a3b8',
                        'font-size': '14px',
                    },
                    focusCss: Object.assign({}, noBorderCss),
                    validCss: Object.assign({}, noBorderCss),
                    invalidCss: Object.assign({
                        'color': '#b91c1c',
                    }, noBorderCss),
                    fields: {
                        ccnumber: {
                            selector: '#usa-payments-ccnumber',
                            title: 'Card number',
                            placeholder: '•••• •••• •••• ••••',
                        },
                        ccexp: {
                            selector: '#usa-payments-ccexp',
                            title: 'Expiration',
                            placeholder: 'MM / YY',
                        },
                        cvv: {
                            selector: '#usa-payments-cvv',
                            title: 'CVV',
                            placeholder: 'CVV',
                        },
                    },
                    fieldsAvailableCallback: function () {
                        ['usa-payments-ccnumber', 'usa-payments-ccexp', 'usa-payments-cvv'].forEach(function (id) {
                            const host = document.getElementById(id);
                            const iframe = host && host.querySelector('iframe');
                            if (!iframe) return;
                            iframe.setAttribute('frameborder', '0');
                            iframe.setAttribute('scrolling', 'no');
                            iframe.style.border = '0';
                            iframe.style.outline = '0';
                        });
                    },
                    callback: function (response) {
                        if (!response || !response.token) {
                            errorEl.textContent = 'Could not tokenize the card. Please try again.';
                            errorEl.classList.remove('hidden');
                            submitBtn.disabled = false;
                            return;
                        }
                        tokenInput.value = response.token;
                        form.submit();
                    }
                });

                form.addEventListener('submit', function (e) {
                    if (!tokenInput.value) {
                        e.preventDefault();
                        submitBtn.disabled = true;
                        errorEl.classList.add('hidden');
                    }
                });
            })();
        </script>
    </div>
</x-portal-layout>
