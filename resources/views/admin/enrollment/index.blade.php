<x-portal-layout>
    <div class="space-y-6">
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Dispatch · Walk-in member</div>
                    <h1 class="hero-dispatch-hero__title">Enroll walk-in member</h1>
                    <p class="hero-dispatch-hero__lead">Add members who visit the office. Collect card payment on this device, email a secure payment link, or activate for cash/check. TCA (10%) applies unless you mark the membership tax-exempt.</p>
                </div>
                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <a href="{{ route('admin.household-enrollment.index') }}"
                       class="rounded-xl border border-white/30 bg-white/10 px-3 py-2 text-sm font-semibold text-white hover:bg-white/20">
                        Household package →
                    </a>
                    <span class="hero-dispatch-hero__icon hidden sm:inline-flex" aria-hidden="true">
                        <i class="fa-solid fa-id-card" aria-hidden="true"></i>
                    </span>
                </div>
            </div>
        </div>

        @if (! empty($prefill))
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
                Adding a membership for this existing customer. Cancel any active membership first. Walk-in enrollment stays blocked while this customer still has an active membership.
                <a href="{{ route('portal.customers.show', $prefill['customer_id']) }}" class="font-semibold text-hero-primary hover:underline">Back to customer</a>
            </div>
        @endif

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($enrollmentResult)
            <div class="hero-portal-panel overflow-hidden">
                <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Payment recorded</div>
                </div>
                <div class="space-y-3 p-6 text-sm text-slate-700">
                    <p><strong>{{ $enrollmentResult['member_name'] }}</strong> — {{ $enrollmentResult['email'] }}</p>
                    <p>Membership #: <span class="font-mono">{{ $enrollmentResult['membership_number'] }}</span></p>
                    <p>Payment:
                        @if (($enrollmentResult['payment_method'] ?? '') === 'usa_payments')
                            USA Payments (card on device)
                        @elseif (($enrollmentResult['payment_method'] ?? '') === 'email_link')
                            Email payment link (awaiting member payment)
                        @else
                            Manual / cash / check
                        @endif
                    </p>
                    @if (!empty($enrollmentResult['amounts']))
                        @php $resultExempt = ! empty($enrollmentResult['tax_exempt']); @endphp
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm">
                            <div class="flex justify-between gap-3"><span>Subtotal</span><span class="font-semibold">${{ number_format((float) $enrollmentResult['amounts']['base'], 2) }}</span></div>
                            @if (((float) ($enrollmentResult['amounts']['discount'] ?? 0)) > 0)
                                <div class="flex justify-between gap-3 text-emerald-800">
                                    <span>Discount</span>
                                    <span class="font-semibold">-${{ number_format((float) $enrollmentResult['amounts']['discount'], 2) }}</span>
                                </div>
                            @endif
                            <div class="flex justify-between gap-3">
                                <span>{{ $resultExempt ? 'Tax exempt' : ('TCA ('.number_format(($taxRate ?? 0.10) * 100, 0).'%)') }}</span>
                                <span class="font-semibold">${{ number_format((float) $enrollmentResult['amounts']['tax'], 2) }}</span>
                            </div>
                            <div class="mt-2 flex justify-between gap-3 border-t border-slate-200 pt-2 font-bold"><span>Total</span><span>${{ number_format((float) $enrollmentResult['amounts']['total'], 2) }}</span></div>
                        </div>
                    @endif
                    @if (($enrollmentResult['payment_method'] ?? '') === 'email_link' && !empty($enrollmentResult['membership_id']))
                        <form method="POST" action="{{ route('admin.enrollment.resend-payment-link', $enrollmentResult['membership_id']) }}" class="pt-1">
                            @csrf
                            <button
                                type="submit"
                                class="inline-flex items-center justify-center gap-2 rounded-lg bg-[color:var(--hero-primary)] px-3 py-2 text-xs font-semibold text-white hover:opacity-95"
                            >
                                <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                                Resend payment email
                            </button>
                        </form>
                    @endif
                    @if (!empty($enrollmentResult['payment_url']))
                        <x-copyable-link
                            :url="$enrollmentResult['payment_url']"
                            label="Payment link"
                            hint="Copy and share via WhatsApp if the client asks for the link outside email."
                        />
                    @endif
                    <a href="{{ route('portal.membership.show', ['membership' => $enrollmentResult['membership_id']]) }}"
                       class="inline-flex items-center gap-2 text-sm font-semibold text-hero-primary hover:underline">
                        Open membership record →
                    </a>
                </div>
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($plans->isEmpty())
            <div class="hero-portal-panel p-6 text-sm text-amber-900">
                No active plans are available. Activate retail, small business, or corporate catalog plans before enrolling walk-in members.
            </div>
        @else
            @php
                $walkInPlanGroups = [
                    'retail' => 'Retail',
                    'business' => 'Small business',
                    'corporate' => 'Corporate',
                ];
                $walkInPlansByCategory = collect($walkInPlanGroups)
                    ->keys()
                    ->mapWithKeys(function (string $category) use ($plans) {
                        return [
                            $category => $plans->where('category', $category)->map(function ($plan) {
                                $option = $plan->toPortalSelectOption(true);

                                return [
                                    'id' => $option['id'],
                                    'label' => $option['label'],
                                    'search' => $option['search'],
                                ];
                            })->values(),
                        ];
                    })
                    ->filter(fn ($group) => $group->isNotEmpty());
                $oldPlanId = old('plan_id');
                $oldPlanCategory = $oldPlanId
                    ? $plans->firstWhere('id', (int) $oldPlanId)?->category
                    : null;
            @endphp
            <div class="hero-portal-panel overflow-hidden">
                <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Member details</div>
                </div>
                <form method="POST" action="{{ route('admin.enrollment.store') }}" class="grid grid-cols-1 gap-4 p-6 sm:grid-cols-2"
                      x-data="{
                          plansByCategory: @js($walkInPlansByCategory),
                          planPricing: @js($planPricing ?? []),
                          taxRate: {{ (float) ($taxRate ?? 0.10) }},
                          taxExempt: {{ old('tax_exempt') ? 'true' : 'false' }},
                          discountAmount: @js(old('discount_amount', '0')),
                          planType: @js(old('plan_category', $oldPlanCategory ?? '')),
                          planId: @js(old('plan_id') ? (string) old('plan_id') : ''),
                          interval: @js(old('interval', 'yearly')),
                          planQuery: '',
                          planMenuOpen: false,
                          get plansForType() {
                              return this.planType ? (this.plansByCategory[this.planType] ?? []) : [];
                          },
                          get filteredPlansForType() {
                              const plans = this.plansForType;
                              const q = (this.planQuery || '').trim().toLowerCase();
                              if (!q) return plans;
                              return plans.filter((plan) => (plan.search || plan.label || '').toLowerCase().includes(q));
                          },
                          get selectedPlanLabel() {
                              const match = this.plansForType.find((plan) => String(plan.id) === String(this.planId));
                              return match ? match.label : 'Select a plan';
                          },
                          syncPlanSelection() {
                              const plans = this.plansForType;
                              if (! plans.some((plan) => String(plan.id) === String(this.planId))) {
                                  this.planId = plans.length === 1 ? String(plans[0].id) : '';
                              }
                              this.planQuery = '';
                              this.planMenuOpen = false;
                          },
                          pickPlan(plan) {
                              this.planId = String(plan.id);
                              this.planMenuOpen = false;
                              this.planQuery = '';
                          },
                          amounts() {
                              if (! this.planId) return null;
                              const byInterval = this.planPricing[String(this.planId)] || {};
                              const priced = byInterval[this.interval] || null;
                              if (! priced) return null;
                              const base = Number(priced.base || 0);
                              let discount = Math.max(0, Number(this.discountAmount || 0));
                              if (discount > base) discount = base;
                              const taxable = Math.round((base - discount) * 100) / 100;
                              if (this.taxExempt) {
                                  return { base, discount, taxable, tax: 0, total: taxable, exempt: true };
                              }
                              const tax = Math.round(taxable * this.taxRate * 100) / 100;
                              return { base, discount, taxable, tax, total: Math.round((taxable + tax) * 100) / 100, exempt: false };
                          },
                          money(value) {
                              return Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                          },
                          taxPercent() {
                              return Math.round(this.taxRate * 100);
                          },
                          taxLineLabel() {
                              return this.taxExempt ? 'Tax exempt' : ('TCA (' + this.taxPercent() + '%)');
                          },
                      }"
                      x-init="syncPlanSelection()"
                >
                    @csrf

                    <div class="sm:col-span-2 grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="plan_category" class="block text-sm font-medium text-slate-700">Plan type</label>
                            <select
                                id="plan_category"
                                name="plan_category"
                                x-model="planType"
                                @change="syncPlanSelection()"
                                required
                                class="mt-2 w-full rounded-xl border border-slate-200 text-sm focus:border-hero-primary focus:ring-hero-primary"
                            >
                                <option value="">Select plan type</option>
                                @foreach ($walkInPlanGroups as $category => $groupLabel)
                                    @if ($walkInPlansByCategory->has($category))
                                        <option value="{{ $category }}" @selected(old('plan_category', $oldPlanCategory) === $category)>{{ $groupLabel }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div class="relative">
                            <label for="plan_id_trigger" class="block text-sm font-medium text-slate-700">Plan</label>
                            <input type="hidden" id="plan_id" name="plan_id" x-model="planId" required>
                            <button
                                type="button"
                                id="plan_id_trigger"
                                class="mt-2 flex w-full items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-left text-sm shadow-sm transition hover:border-slate-300 focus:border-hero-primary focus:outline-none focus:ring-2 focus:ring-hero-primary/20 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400"
                                :disabled="! planType"
                                @click="planType && (planMenuOpen = !planMenuOpen)"
                                :aria-expanded="planMenuOpen.toString()"
                                aria-haspopup="listbox"
                            >
                                <span class="min-w-0 flex-1 truncate" :class="planId ? 'font-medium text-slate-900' : 'text-slate-500'" x-text="selectedPlanLabel"></span>
                                <i class="fa-solid fa-chevron-down shrink-0 text-xs text-slate-500 transition-transform" :class="planMenuOpen && 'rotate-180'" aria-hidden="true"></i>
                            </button>
                            <div
                                x-show="planMenuOpen && planType"
                                x-cloak
                                x-transition
                                @click.outside="planMenuOpen = false"
                                class="absolute left-0 right-0 z-50 mt-1 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg ring-1 ring-slate-900/5"
                            >
                                <div class="border-b border-slate-100 p-2">
                                    <div class="relative">
                                        <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3.5 top-1/2 z-[1] -translate-y-1/2 text-sm text-slate-400" aria-hidden="true"></i>
                                        <input
                                            type="text"
                                            x-model="planQuery"
                                            placeholder="Search plans…"
                                            autocomplete="off"
                                            class="w-full rounded-lg border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-hero-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-hero-primary/20"
                                            @keydown.enter.prevent="filteredPlansForType[0] && pickPlan(filteredPlansForType[0])"
                                        >
                                    </div>
                                </div>
                                <div class="max-h-60 overflow-y-auto py-1">
                                    <p class="px-3 py-2 text-sm text-slate-500" x-show="filteredPlansForType.length === 0" x-cloak>No matching plans.</p>
                                    <template x-for="plan in filteredPlansForType" :key="plan.id">
                                        <button
                                            type="button"
                                            class="flex w-full px-3 py-2.5 text-left text-sm leading-snug text-slate-800 hover:bg-slate-50"
                                            :class="String(planId) === String(plan.id) ? 'bg-hero-primary-soft font-semibold text-hero-primary' : ''"
                                            @click="pickPlan(plan)"
                                        >
                                            <span x-text="plan.label"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                            <p class="mt-1 text-xs text-slate-500" x-show="! planType" x-cloak>Choose a plan type first to load matching plans.</p>
                        </div>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="interval" class="block text-sm font-medium text-slate-700">Billing interval</label>
                        <select id="interval" name="interval" x-model="interval"
                                class="mt-2 w-full rounded-xl border border-slate-200 text-sm focus:border-hero-primary focus:ring-hero-primary">
                            <option value="yearly">Annual</option>
                            <option value="monthly">Monthly</option>
                            <option value="onetime">One-time</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Used for pricing and USA Payments. Manual enrollments still record the same taxed total.</p>
                    </div>

                    <div class="sm:col-span-2" x-show="amounts()" x-cloak>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-4 text-sm text-slate-700 space-y-3">
                            <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount to capture</div>
                            <div>
                                <label for="discount_amount" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Discount (USD)</label>
                                <input id="discount_amount" name="discount_amount" type="number" min="0" step="0.01"
                                       x-model="discountAmount"
                                       class="mt-1.5 w-full max-w-xs rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary"
                                       placeholder="0.00">
                                <p class="mt-1 text-xs text-slate-500">Applied once to the order total before TCA.</p>
                            </div>
                            <div class="space-y-1.5 border-t border-slate-200 pt-3">
                                <div class="flex justify-between gap-3">
                                    <span>Subtotal</span>
                                    <span class="font-semibold tabular-nums text-slate-900" x-text="'$' + money(amounts()?.base)"></span>
                                </div>
                                <div class="flex justify-between gap-3 text-emerald-800" x-show="Number(amounts()?.discount || 0) > 0" x-cloak>
                                    <span>Discount</span>
                                    <span class="font-semibold tabular-nums" x-text="'-$' + money(amounts()?.discount)"></span>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <span x-text="taxLineLabel()"></span>
                                    <span class="font-semibold tabular-nums text-slate-900" x-text="'$' + money(amounts()?.tax)"></span>
                                </div>
                                <p class="text-xs font-semibold text-emerald-700" x-show="taxExempt" x-cloak>TCA waived — tax-exempt membership</p>
                                <div class="flex justify-between gap-3 border-t border-slate-200 pt-3 text-base font-bold text-slate-900">
                                    <span>Total</span>
                                    <span class="tabular-nums text-hero-primary" x-text="'$' + money(amounts()?.total)"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if (auth()->user()?->hasRole('admin'))
                        <div class="sm:col-span-2">
                            <label class="flex items-start gap-3 rounded-xl border border-slate-200 px-4 py-3">
                                <input type="checkbox" name="tax_exempt" value="1" x-model="taxExempt"
                                       class="mt-1 rounded border-slate-300 text-hero-primary focus:ring-hero-primary"
                                       @checked(old('tax_exempt'))>
                                <span>
                                    <span class="block text-sm font-semibold text-slate-900">Tax exempt (TCA) — rare exception</span>
                                    <span class="block text-xs text-slate-500">Admin only. Leave unchecked for normal 10% TCA (default). Skips TCA on this membership’s enrollment and renewals.</span>
                                </span>
                            </label>
                        </div>
                    @endif
                    <div class="sm:col-span-2" x-show="planId && ! amounts()" x-cloak>
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                            This plan does not have a price for the selected billing interval. Choose another interval or plan.
                        </div>
                    </div>

                    <div>
                        <label for="first_name" class="block text-sm font-medium text-slate-700">First name</label>
                        <input id="first_name" name="first_name" value="{{ old('first_name', $prefill['first_name'] ?? '') }}" required
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div>
                        <label for="last_name" class="block text-sm font-medium text-slate-700">Last name</label>
                        <input id="last_name" name="last_name" value="{{ old('last_name', $prefill['last_name'] ?? '') }}" required
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="email" class="block text-sm font-medium text-slate-700">Email (portal login)</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $prefill['email'] ?? '') }}" required
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        <p class="mt-1 text-xs text-slate-500">Used for payment and portal login. Invite is sent after payment (or immediately for cash/check).</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="phone" class="block text-sm font-medium text-slate-700">Phone (optional)</label>
                        <input id="phone" name="phone" value="{{ old('phone', $prefill['phone'] ?? '') }}"
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>

                    <div class="sm:col-span-2">
                        <fieldset>
                            <legend class="text-sm font-medium text-slate-700">Payment</legend>
                            <p class="mt-1 text-xs text-slate-500">Totals include {{ number_format(($taxRate ?? 0.10) * 100, 0) }}% TCA unless tax exempt is checked above.</p>
                            <div class="mt-3 space-y-2">
                                @if ($usaPaymentsEnabled)
                                    <label class="flex items-start gap-3 rounded-xl border border-slate-200 px-4 py-3">
                                        <input type="radio" name="payment_method" value="email_link" @checked(old('payment_method', 'email_link') === 'email_link')
                                               class="mt-1 text-hero-primary focus:ring-hero-primary">
                                        <span>
                                            <span class="block text-sm font-semibold text-slate-900">Email payment link</span>
                                            <span class="block text-xs text-slate-500">Member receives a secure link to pay online. Portal invite is sent only after payment succeeds.</span>
                                        </span>
                                    </label>
                                    <label class="flex items-start gap-3 rounded-xl border border-slate-200 px-4 py-3">
                                        <input type="radio" name="payment_method" value="usa_payments" @checked(old('payment_method') === 'usa_payments')
                                               class="mt-1 text-hero-primary focus:ring-hero-primary">
                                        <span>
                                            <span class="block text-sm font-semibold text-slate-900">Collect card payment on this device</span>
                                            <span class="block text-xs text-slate-500">Opens the secure card form here. Portal invite sends after payment.</span>
                                        </span>
                                    </label>
                                @endif
                                <label class="flex items-start gap-3 rounded-xl border border-slate-200 px-4 py-3">
                                    <input type="radio" name="payment_method" value="manual" @checked(old('payment_method') === 'manual' || ! $usaPaymentsEnabled)
                                           class="mt-1 text-hero-primary focus:ring-hero-primary">
                                    <span>
                                        <span class="block text-sm font-semibold text-slate-900">Manual / cash / check</span>
                                        <span class="block text-xs text-slate-500">Records payment now (tax still recorded). Coverage starts after the coverage form and waiting period. Portal invite is sent immediately.</span>
                                    </span>
                                </label>
                            </div>
                        </fieldset>
                        @unless ($usaPaymentsEnabled)
                            <p class="mt-2 text-xs text-amber-700">USA Payments keys are not configured — only manual enrollment is available.</p>
                        @endunless
                    </div>

                    <div class="sm:col-span-2 flex flex-wrap gap-3">
                        <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-5 py-2.5 text-sm font-semibold text-white shadow-hero-cta hover:bg-hero-primary-hover">
                            Continue
                        </button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</x-portal-layout>
