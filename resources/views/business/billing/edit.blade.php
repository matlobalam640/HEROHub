<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-sm font-medium text-hero-primary">Business / Corporate</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Company billing</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $company->name }}</p>
            </div>
            <a href="{{ route('business.portal') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary">← Portal</a>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Billing contact &amp; payment</h2>
                <p class="mt-1 text-xs text-slate-500">Save the company billing contact, address, and card on file. Card numbers are tokenized securely and never stored in full.</p>

                <form id="company-billing-form" method="POST" action="{{ route('business.billing.update') }}" class="mt-6 space-y-5">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="payment_token" id="payment_token" value="">
                    <input type="hidden" name="card_last4" id="card_last4" value="">
                    <input type="hidden" name="card_exp" id="card_exp" value="">
                    <input type="hidden" name="card_brand" id="card_brand" value="">

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="billing_contact_first_name" class="text-xs font-medium text-slate-600">First name</label>
                            <input id="billing_contact_first_name" name="billing_contact_first_name" type="text" required
                                   value="{{ old('billing_contact_first_name', $defaultFirstName) }}"
                                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        </div>
                        <div>
                            <label for="billing_contact_last_name" class="text-xs font-medium text-slate-600">Last name</label>
                            <input id="billing_contact_last_name" name="billing_contact_last_name" type="text" required
                                   value="{{ old('billing_contact_last_name', $defaultLastName) }}"
                                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="billing_email" class="text-xs font-medium text-slate-600">Billing email</label>
                            <input id="billing_email" name="billing_email" type="email" required
                                   value="{{ old('billing_email', $company->billing_email ?: ($owner->email ?? '')) }}"
                                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        </div>
                        <div>
                            <label for="billing_phone" class="text-xs font-medium text-slate-600">Billing phone</label>
                            <input id="billing_phone" name="billing_phone" type="text" required
                                   value="{{ old('billing_phone', $company->billing_phone ?: $company->phone) }}"
                                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="country" class="text-xs font-medium text-slate-600">Country</label>
                            <input id="country" name="country" type="text" required
                                   value="{{ old('country', $company->country ?: 'USA') }}"
                                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        </div>
                        <div>
                            <label for="billing_state" class="text-xs font-medium text-slate-600">State / Province</label>
                            <input id="billing_state" name="billing_state" type="text" required
                                   value="{{ old('billing_state', $company->billing_state) }}"
                                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="city" class="text-xs font-medium text-slate-600">City</label>
                            <input id="city" name="city" type="text" required
                                   value="{{ old('city', $company->city) }}"
                                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        </div>
                        <div>
                            <label for="postal_code" class="text-xs font-medium text-slate-600">ZIP / Postal code</label>
                            <input id="postal_code" name="postal_code" type="text" required
                                   value="{{ old('postal_code', $company->postal_code) }}"
                                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        </div>
                    </div>

                    <div>
                        <label for="address_line1" class="text-xs font-medium text-slate-600">Street address</label>
                        <input id="address_line1" name="address_line1" type="text" required
                               value="{{ old('address_line1', $company->address_line1) }}"
                               class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>

                    <div>
                        <label for="billing_per_employee_override" class="text-xs font-medium text-slate-600">Per active employee / month (override, USD)</label>
                        <input id="billing_per_employee_override" name="billing_per_employee_override" type="text" inputmode="decimal"
                               placeholder="Leave empty to use each employee’s plan"
                               value="{{ old('billing_per_employee_override', $company->billing_per_employee_override) }}"
                               class="mt-1 w-full max-w-md rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        <p class="mt-1 text-xs text-slate-500">When set, estimated monthly total = active employees × this amount.</p>
                    </div>

                    @if ($usaPaymentsEnabled)
                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm ring-1 ring-slate-100">
                            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 bg-slate-50/90 px-4 py-3">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 text-sm font-semibold text-slate-900">
                                        <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg bg-hero-primary/10 text-hero-primary" aria-hidden="true">
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                                        </span>
                                        Card on file
                                    </div>
                                    @if ($company->hasCardOnFile())
                                        <p class="mt-1 text-xs text-slate-600">
                                            {{ strtoupper($company->billing_card_brand ?: 'Card') }}
                                            ending in {{ $company->billing_card_last4 }}
                                            @if ($company->billing_card_exp)
                                                · exp {{ $company->billing_card_exp }}
                                            @endif
                                            @if ($company->billing_card_updated_at)
                                                · updated {{ $company->billing_card_updated_at->diffForHumans() }}
                                            @endif
                                        </p>
                                    @else
                                        <p class="mt-1 text-xs text-slate-600">Securely tokenize a card for company billing. Full card numbers are never stored here.</p>
                                    @endif
                                </div>
                                @if ($company->hasCardOnFile())
                                    <label class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 shadow-sm">
                                        <input type="checkbox" id="replace_card" class="rounded border-slate-300 text-hero-primary focus:ring-hero-primary">
                                        Replace card
                                    </label>
                                @endif
                            </div>

                            <div id="company-card-fields" class="relative min-h-[11.5rem] {{ $company->hasCardOnFile() ? 'hidden' : '' }}">
                                <div id="company-card-loader" class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-2 bg-white/95 px-4" aria-live="polite" aria-busy="true">
                                    <span class="inline-flex h-8 w-8 animate-spin rounded-full border-2 border-slate-200 border-t-hero-primary" role="status" aria-label="Loading card fields"></span>
                                    <span class="text-xs font-medium text-slate-600">Loading secure card fields…</span>
                                </div>

                                <div id="company-card-fields-body" class="space-y-3 px-4 py-4 opacity-40 pointer-events-none transition-opacity duration-200">
                                    <div>
                                        <label class="mb-1.5 block text-xs font-medium text-slate-600">Card number</label>
                                        <div id="usa-payments-ccnumber" class="collectjs-field collectjs-field--number"></div>
                                    </div>
                                    <div class="grid grid-cols-2 gap-3">
                                        <div>
                                            <label class="mb-1.5 block text-xs font-medium text-slate-600">Expiration</label>
                                            <div id="usa-payments-ccexp" class="collectjs-field collectjs-field--exp"></div>
                                        </div>
                                        <div>
                                            <label class="mb-1.5 block text-xs font-medium text-slate-600">CVV</label>
                                            <div id="usa-payments-cvv" class="collectjs-field collectjs-field--cvv"></div>
                                        </div>
                                    </div>
                                    <p class="text-[11px] leading-relaxed text-slate-500">Processed securely by USA Payments. HERO never sees or stores the full card number.</p>
                                    <p id="usa-payments-error" class="hidden text-sm text-red-600"></p>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                            Online card capture is not configured. Contact support to enable USA Payments for company billing.
                        </div>
                    @endif

                    <button type="submit" id="company-billing-submit"
                            class="rounded-lg bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                        Save billing information
                    </button>
                </form>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200/90 bg-hero-primary-soft p-6 shadow-sm ring-1 ring-slate-200/60">
                <h2 class="text-sm font-semibold text-hero-primary">Auto-calculated billing</h2>
                <p class="mt-1 text-xs text-slate-600">Based on <strong>active</strong> employee memberships only. Updates when you add/remove employees or change status.</p>
                <dl class="mt-4 space-y-3 text-sm">
                    <div>
                        <dt class="text-xs font-medium text-slate-600">Active employees</dt>
                        <dd class="text-2xl font-semibold text-hero-primary">{{ $company->billing_cached_active_employees }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium text-slate-600">Est. monthly total (USD)</dt>
                        <dd class="text-2xl font-semibold text-hero-primary">${{ number_format((float) $company->billing_cached_monthly_total, 2) }}</dd>
                    </div>
                    @if($company->billing_calculated_at)
                        <div class="text-xs text-slate-500">Last calculated {{ $company->billing_calculated_at->diffForHumans() }}</div>
                    @endif
                </dl>
                <a href="{{ route('business.employees.index') }}" class="mt-4 inline-flex text-xs font-semibold text-hero-primary underline">Manage employees →</a>
            </div>
        </div>
    </div>

    @if ($usaPaymentsEnabled)
        <style>
            .collectjs-field {
                min-height: 2.75rem;
                height: 2.75rem;
                overflow: hidden;
                border-radius: 0.5rem;
                border: 1px solid #cbd5e1;
                background: #fff;
                box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
                transition: border-color .15s ease, box-shadow .15s ease;
            }
            .collectjs-field:focus-within {
                border-color: var(--hero-primary, #1e3a5f);
                box-shadow: 0 0 0 3px color-mix(in srgb, var(--hero-primary, #1e3a5f) 18%, transparent);
            }
            .collectjs-field iframe {
                display: block !important;
                width: 100% !important;
                height: 2.75rem !important;
                border: 0 !important;
                background: transparent !important;
            }
            #company-card-fields.is-ready #company-card-loader {
                display: none;
            }
            #company-card-fields.is-ready #company-card-fields-body {
                opacity: 1;
                pointer-events: auto;
            }
            #company-card-fields.is-loading-failed #company-card-loader {
                display: none;
            }
            #company-card-fields.is-loading-failed #company-card-fields-body {
                opacity: 1;
                pointer-events: auto;
            }
        </style>
        <script src="{{ $collectJsUrl }}" data-tokenization-key="{{ $tokenizationKey }}"></script>
        <script>
            (function () {
                const form = document.getElementById('company-billing-form');
                const tokenInput = document.getElementById('payment_token');
                const last4Input = document.getElementById('card_last4');
                const expInput = document.getElementById('card_exp');
                const brandInput = document.getElementById('card_brand');
                const errorEl = document.getElementById('usa-payments-error');
                const submitBtn = document.getElementById('company-billing-submit');
                const cardFields = document.getElementById('company-card-fields');
                const cardLoader = document.getElementById('company-card-loader');
                const replaceCard = document.getElementById('replace_card');
                const hasCardOnFile = @json($company->hasCardOnFile());
                let collectConfigured = false;
                let fieldsReady = false;

                if (!form) return;

                function wantsCardCapture() {
                    if (!hasCardOnFile) return true;
                    return !!(replaceCard && replaceCard.checked);
                }

                function setCardSectionLoading(isLoading) {
                    if (!cardFields) return;
                    cardFields.classList.toggle('is-ready', !isLoading && fieldsReady);
                    if (cardLoader) {
                        cardLoader.setAttribute('aria-busy', isLoading ? 'true' : 'false');
                    }
                }

                function markFieldsReady() {
                    fieldsReady = true;
                    if (cardFields) {
                        cardFields.classList.add('is-ready');
                        cardFields.classList.remove('is-loading-failed');
                    }
                    if (cardLoader) cardLoader.setAttribute('aria-busy', 'false');
                }

                function markFieldsFailed(message) {
                    if (cardFields) {
                        cardFields.classList.add('is-loading-failed');
                        cardFields.classList.remove('is-ready');
                    }
                    if (errorEl) {
                        errorEl.textContent = message || 'Secure card fields could not load. Please refresh and try again.';
                        errorEl.classList.remove('hidden');
                    }
                    if (cardLoader) cardLoader.setAttribute('aria-busy', 'false');
                }

                function configureCollectJs() {
                    if (collectConfigured || typeof CollectJS === 'undefined') {
                        if (typeof CollectJS === 'undefined') {
                            markFieldsFailed('Payment form is unavailable right now.');
                        }
                        return;
                    }

                    collectConfigured = true;
                    fieldsReady = false;
                    setCardSectionLoading(true);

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
                        variant: 'inline',
                        styleSniffer: false,
                        googleFont: 'Inter:400',
                        customCss: Object.assign({
                            'background-color': 'transparent',
                            'height': '42px',
                            'line-height': '42px',
                            'padding': '0px 14px',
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
                            markFieldsReady();
                        },
                        timeoutDuration: 15000,
                        timeoutCallback: function () {
                            if (!fieldsReady) {
                                markFieldsFailed('Secure card fields timed out. Please refresh and try again.');
                            }
                        },
                        callback: function (response) {
                            if (!response || !response.token) {
                                if (errorEl) {
                                    errorEl.textContent = 'Could not tokenize the card. Please try again.';
                                    errorEl.classList.remove('hidden');
                                }
                                submitBtn.disabled = false;
                                return;
                            }

                            tokenInput.value = response.token;
                            const card = response.card || {};
                            const number = String(card.number || '');
                            const digits = number.replace(/\D+/g, '');
                            last4Input.value = digits.slice(-4);
                            expInput.value = card.exp || '';
                            brandInput.value = card.type || card.brand || '';
                            form.submit();
                        }
                    });
                }

                if (replaceCard && cardFields) {
                    replaceCard.addEventListener('change', function () {
                        const show = replaceCard.checked;
                        cardFields.classList.toggle('hidden', !show);
                        if (show) {
                            configureCollectJs();
                        }
                    });
                }

                if (!hasCardOnFile) {
                    configureCollectJs();
                }

                form.addEventListener('submit', function (e) {
                    if (tokenInput.value) return;
                    if (!wantsCardCapture()) return;

                    e.preventDefault();
                    if (!fieldsReady) {
                        if (errorEl) {
                            errorEl.textContent = 'Card fields are still loading. Please wait a moment.';
                            errorEl.classList.remove('hidden');
                        }
                        return;
                    }

                    submitBtn.disabled = true;
                    if (errorEl) errorEl.classList.add('hidden');

                    if (typeof CollectJS !== 'undefined' && typeof CollectJS.startPaymentRequest === 'function') {
                        CollectJS.startPaymentRequest();
                    } else {
                        if (errorEl) {
                            errorEl.textContent = 'Payment form is not ready. Please refresh and try again.';
                            errorEl.classList.remove('hidden');
                        }
                        submitBtn.disabled = false;
                    }
                });
            })();
        </script>
    @endif
</x-portal-layout>
