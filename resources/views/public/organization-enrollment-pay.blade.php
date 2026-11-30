<x-public-layout>
    <div class="mx-auto w-full max-w-5xl space-y-6 px-4 py-10 sm:px-6">
        <div>
            <div class="text-sm font-medium text-hero-primary">Organization enrollment</div>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">Complete payment</h1>
            <p class="mt-1 text-sm text-slate-600">
                Reference <span class="font-mono">{{ $enrollment->reference }}</span> for
                <strong>{{ $enrollment->company_name }}</strong>. After payment succeeds, we create the company portal and email login instructions to {{ $enrollment->contact_email }}.
            </p>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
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

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Payment details</div>
                </div>
                <div class="p-6">
                    <form id="usa-payments-form" method="POST" action="{{ route('public.organization-enrollment.pay.submit', ['token' => $token]) }}" class="space-y-4">
                        @csrf
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">First name</label>
                                <input type="text" name="first_name" required value="{{ old('first_name', $prefill['first_name']) }}"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Last name</label>
                                <input type="text" name="last_name" required value="{{ old('last_name', $prefill['last_name']) }}"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Email</label>
                            <input type="email" name="email" required value="{{ old('email', $prefill['email']) }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Phone</label>
                            <input type="text" name="phone" required value="{{ old('phone', $prefill['phone']) }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm">
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Country</label>
                                <input type="text" name="country" required value="{{ old('country') }}" placeholder="Country"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm" autocomplete="country-name">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">State / Department</label>
                                <input type="text" name="state" required value="{{ old('state') }}" placeholder="State / Department"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm" autocomplete="address-level1">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">City</label>
                                <input type="text" name="city" required value="{{ old('city') }}" placeholder="City"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm" autocomplete="address-level2">
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Zip / Postal</label>
                                <input type="text" name="zip_code" required value="{{ old('zip_code') }}" placeholder="Zip / Postal"
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm" autocomplete="postal-code">
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Street address</label>
                            <input type="text" name="street" required value="{{ old('street', $enrollment->address) }}"
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm" autocomplete="street-address">
                        </div>

                        <div id="org-card-fields" class="relative min-h-[10.5rem] overflow-hidden rounded-xl border border-slate-200 bg-slate-50/80">
                            <div id="org-card-loader" class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-2 bg-white/95 px-4" aria-live="polite" aria-busy="true">
                                <span class="inline-flex h-8 w-8 animate-spin rounded-full border-2 border-slate-200 border-t-hero-primary" role="status" aria-label="Loading card fields"></span>
                                <span class="text-xs font-medium text-slate-600">Loading secure card fields…</span>
                            </div>

                            <div id="org-card-fields-body" class="space-y-3 p-4 opacity-40 pointer-events-none transition-opacity duration-200">
                                <div class="text-sm font-semibold text-slate-900">Card details</div>
                                <div id="ccnumber"></div>
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div id="ccexp"></div>
                                    <div id="cvv"></div>
                                </div>
                            </div>
                        </div>

                        <button type="button" id="paybtn"
                                class="rounded-lg bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover disabled:cursor-not-allowed disabled:opacity-60"
                                disabled>
                            Pay ${{ number_format((float) $enrollment->total_amount, 2) }}
                        </button>
                    </form>
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Order summary</div>
                </div>
                <div class="space-y-3 p-6 text-sm text-slate-700">
                    <div class="text-xs uppercase text-slate-500">{{ $enrollment->segmentLabel() }} · {{ ucfirst($enrollment->billing_cycle) }}</div>
                    @foreach (($enrollment->plan_quantities ?? []) as $line)
                        <div class="flex justify-between gap-3">
                            <span>{{ $line['code'] ?? '' }} × {{ $line['qty'] ?? 0 }}</span>
                            <span class="font-semibold">${{ number_format((float) ($line['line_total'] ?? 0), 2) }}</span>
                        </div>
                    @endforeach
                    <div class="flex justify-between gap-3 border-t border-slate-200 pt-3"><span>Subtotal</span><span>${{ number_format((float) $enrollment->subtotal, 2) }}</span></div>
                    <div class="flex justify-between gap-3"><span>{{ $taxLabel }}</span><span>${{ number_format((float) $enrollment->tax_amount, 2) }}</span></div>
                    <div class="flex justify-between gap-3 border-t border-slate-200 pt-4 text-base font-bold"><span>Total due</span><span>${{ number_format((float) $enrollment->total_amount, 2) }}</span></div>
                </div>
            </div>
        </div>
    </div>

    <style>
        #org-card-fields.is-ready #org-card-loader {
            display: none;
        }
        #org-card-fields.is-ready #org-card-fields-body {
            opacity: 1;
            pointer-events: auto;
        }
        #org-card-fields.is-loading-failed #org-card-loader {
            display: none;
        }
        #org-card-fields.is-loading-failed #org-card-fields-body {
            opacity: 1;
            pointer-events: auto;
        }
    </style>

    @push('scripts')
        <script>
            window.orgEnrollCardFieldsReady = function () {
                const wrap = document.getElementById('org-card-fields');
                const loader = document.getElementById('org-card-loader');
                const payBtn = document.getElementById('paybtn');
                if (wrap) {
                    wrap.classList.add('is-ready');
                    wrap.classList.remove('is-loading-failed');
                }
                if (loader) loader.setAttribute('aria-busy', 'false');
                if (payBtn) payBtn.disabled = false;
            };

            (function () {
                const wrap = document.getElementById('org-card-fields');
                const ccnumber = document.getElementById('ccnumber');
                const payBtn = document.getElementById('paybtn');
                if (!wrap || !ccnumber) return;

                const markReady = function () {
                    if (wrap.classList.contains('is-ready')) return;
                    window.orgEnrollCardFieldsReady();
                };

                const markFailed = function () {
                    if (wrap.classList.contains('is-ready')) return;
                    wrap.classList.add('is-loading-failed');
                    const loader = document.getElementById('org-card-loader');
                    if (loader) {
                        loader.setAttribute('aria-busy', 'false');
                        loader.innerHTML = '<p class="text-center text-xs font-medium text-amber-800">Card fields are taking longer than usual. You can still try to pay once they appear.</p>';
                    }
                    if (payBtn) payBtn.disabled = false;
                };

                const observer = new MutationObserver(function () {
                    if (ccnumber.querySelector('iframe')) {
                        markReady();
                        observer.disconnect();
                    }
                });
                observer.observe(ccnumber, { childList: true, subtree: true });

                if (ccnumber.querySelector('iframe')) {
                    markReady();
                    observer.disconnect();
                }

                window.setTimeout(function () {
                    if (!wrap.classList.contains('is-ready')) {
                        if (ccnumber.querySelector('iframe')) {
                            markReady();
                        } else {
                            markFailed();
                        }
                        observer.disconnect();
                    }
                }, 12000);
            })();
        </script>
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
            data-fields-available-callback="orgEnrollCardFieldsReady"
            data-currency="USD"
            data-country="US"
            data-custom-css='{"padding":"0.625rem 0.75rem","background-color":"#ffffff","color":"#0f172a","width":"100%","font-size":"0.875rem","border":"1px solid #e2e8f0","border-radius":"0.5rem","outline":"0"}'
            data-invalid-css='{"background-color":"#fef2f2","padding":"0.625rem 0.75rem","color":"#0f172a","width":"100%","font-size":"0.875rem","border":"1px solid #fecaca","border-radius":"0.5rem","outline":"0"}'
            data-valid-css='{"background-color":"#f0fdf4","padding":"0.625rem 0.75rem","color":"#0f172a","width":"100%","font-size":"0.875rem","border":"1px solid #bbf7d0","border-radius":"0.5rem","outline":"0"}'
        ></script>
    @endpush
</x-public-layout>
