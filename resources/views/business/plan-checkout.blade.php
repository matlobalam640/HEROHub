<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div>
            <div class="text-sm font-medium text-hero-primary">Business portal</div>
            <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Pay employee cart</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $company->name }} — pay the total of staged employee plans. Accounts and invites are created after payment.</p>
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
                <form id="usa-payments-form" method="POST" action="{{ route('business.plan-checkout.store') }}" class="space-y-4 p-6">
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
                            <input type="text" name="state" required value="{{ old('state') }}"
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

                    <div>
                        <label class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Card</label>
                        <div id="usa-payments-ccnumber" class="rounded-lg border border-slate-200 bg-white px-3 py-3"></div>
                        <div class="mt-2 grid grid-cols-2 gap-3">
                            <div id="usa-payments-ccexp" class="rounded-lg border border-slate-200 bg-white px-3 py-3"></div>
                            <div id="usa-payments-cvv" class="rounded-lg border border-slate-200 bg-white px-3 py-3"></div>
                        </div>
                        <p id="usa-payments-error" class="mt-2 hidden text-sm text-red-600"></p>
                    </div>

                    <button type="submit" id="usa-payments-submit"
                            class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-5 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                        Pay ${{ number_format($cart['total'], 2) }} &amp; activate
                    </button>
                </form>
            </div>

            <div class="space-y-4">
                <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Order summary</div>
                    <ul class="mt-3 space-y-2 text-sm text-slate-700">
                        @foreach ($cart['lines'] as $line)
                            <li class="flex justify-between gap-2">
                                <span>{{ $line['draft']->fullName() }} · {{ $line['draft']->plan?->name }}</span>
                                <span class="shrink-0 font-mono text-xs">${{ number_format($line['total'], 2) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-3 space-y-1 border-t border-slate-100 pt-3 text-sm">
                        <div class="flex justify-between text-slate-600"><span>Subtotal</span><span>${{ number_format($cart['base'], 2) }}</span></div>
                        <div class="flex justify-between text-slate-600">
                            <span>{{ $cart['tax_label'] ?? 'Tax' }}</span>
                            <span>${{ number_format($cart['tax'], 2) }}</span>
                        </div>
                        @if(! empty($cart['exempt']))
                            <p class="text-xs font-semibold text-emerald-700">TCA waived — tax-exempt organization</p>
                        @endif
                        <div class="flex justify-between font-semibold text-slate-900"><span>Total</span><span>${{ number_format($cart['total'], 2) }}</span></div>
                        <p class="pt-2 text-xs text-slate-500">Interval: {{ $cart['interval'] }} · {{ $cart['count'] }} seat(s) after activation</p>
                    </div>
                    <a href="{{ route('business.employees.create') }}" class="mt-4 inline-flex text-xs font-semibold text-hero-primary hover:underline">← Edit employee drafts</a>
                </div>
            </div>
        </div>

        <script src="{{ $collectJsUrl }}" data-tokenization-key="{{ $tokenizationKey }}"></script>
        <script>
            (function () {
                const form = document.getElementById('usa-payments-form');
                const tokenInput = document.getElementById('payment_token');
                const errorEl = document.getElementById('usa-payments-error');
                const submitBtn = document.getElementById('usa-payments-submit');
                if (!form || typeof CollectJS === 'undefined') return;

                CollectJS.configure({
                    paymentSelector: '#usa-payments-submit',
                    variant: 'inline',
                    fields: {
                        ccnumber: { selector: '#usa-payments-ccnumber', title: 'Card number', placeholder: 'Card number' },
                        ccexp: { selector: '#usa-payments-ccexp', title: 'Exp', placeholder: 'MM / YY' },
                        cvv: { selector: '#usa-payments-cvv', title: 'CVV', placeholder: 'CVV' },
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
