@php
    $form = $initialForm ?? null;
    $editing = $editingOrder ?? null;
@endphp
<x-portal-layout>
    <div class="space-y-6">
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Dispatch · Household package</div>
                    <h1 class="hero-dispatch-hero__title">Household multi-membership</h1>
                    <p class="hero-dispatch-hero__lead">
                        Build a mixed retail package for one payer (e.g. Family up to 4 + Individual VIP for adult children).
                        One portal login, one combined invoice. Each family plan has one primary member, one spouse, and children under {{ $maxChildAge }}.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('admin.enrollment.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:border-hero-primary hover:text-hero-primary">
                        Single walk-in →
                    </a>
                </div>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($enrollmentResult)
            <div class="hero-portal-panel overflow-hidden">
                <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Household package submitted</div>
                </div>
                <div class="space-y-3 p-6 text-sm text-slate-700">
                    <p><strong>{{ $enrollmentResult['payer_name'] }}</strong> — {{ $enrollmentResult['email'] }}</p>
                    <p>Reference: <span class="font-mono">{{ $enrollmentResult['reference'] }}</span>
                        · {{ (int) ($enrollmentResult['line_count'] ?? 0) }} plan line(s)</p>
                    <p>Payment:
                        @if (($enrollmentResult['payment_method'] ?? '') === 'usa_payments')
                            USA Payments (card on device)
                        @elseif (($enrollmentResult['payment_method'] ?? '') === 'email_link')
                            Email payment link (awaiting payer payment)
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
                    @if (!empty($enrollmentResult['order_id']))
                        <a href="{{ route('admin.household-enrollment.invoice', $enrollmentResult['order_id']) }}"
                           data-no-page-loader
                           class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:border-hero-primary hover:text-hero-primary">
                            <i class="fa-solid fa-file-pdf text-red-600" aria-hidden="true"></i>
                            Download invoice PDF
                        </a>
                    @endif
                    @if (($enrollmentResult['payment_method'] ?? '') === 'email_link' && !empty($enrollmentResult['order_id']))
                        <form method="POST" action="{{ route('admin.household-enrollment.resend-payment-link', $enrollmentResult['order_id']) }}" class="pt-1">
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

        @if (($drafts ?? collect())->isNotEmpty())
            <div class="hero-portal-panel overflow-hidden">
                <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Saved drafts</div>
                    <div class="text-xs text-slate-500">Not sent to the client yet — open to edit, then submit when ready.</div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50/80 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <x-listing-sort-th class="px-4 py-3 sm:px-6" label="Payer" column="payer" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                                <x-listing-sort-th label="Reference" column="reference" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                                <th class="px-4 py-3">Lines</th>
                                <x-listing-sort-th label="Total" column="total" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                                <x-listing-sort-th label="Updated" column="updated_at" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                                <th class="px-4 py-3 sm:px-6"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($drafts as $draft)
                                <tr @class(['bg-sky-50/50' => isset($editingOrder) && $editingOrder->id === $draft->id])>
                                    <td class="px-4 py-3 sm:px-6">
                                        <div class="font-semibold text-slate-900">{{ $draft->payerFullName() }}</div>
                                        @if ($draft->isCompanyPayer() && $draft->payer_company_name)
                                            <div class="text-xs text-slate-600">{{ $draft->payer_company_name }}</div>
                                        @endif
                                        <div class="text-xs text-slate-500">{{ $draft->payer_email }}</div>
                                    </td>
                                    <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ $draft->reference }}</td>
                                    <td class="px-4 py-3 tabular-nums">{{ $draft->lines->count() }}</td>
                                    <td class="px-4 py-3 tabular-nums">${{ number_format((float) $draft->total_amount, 2) }}</td>
                                    <td class="px-4 py-3 text-slate-500 whitespace-nowrap">
                                        {{ optional($draft->updated_at)->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                                    </td>
                                    <td class="px-4 py-3 sm:px-6">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <a href="{{ route('admin.household-enrollment.invoice', $draft) }}"
                                               data-no-page-loader
                                               class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:border-hero-primary hover:text-hero-primary">
                                                Invoice PDF
                                            </a>
                                            <a href="{{ route('admin.household-enrollment.edit', $draft) }}"
                                               class="rounded-lg bg-[color:var(--hero-primary)] px-3 py-1.5 text-xs font-semibold text-white hover:opacity-95">
                                                Edit
                                            </a>
                                            <form method="POST" action="{{ route('admin.household-enrollment.draft.destroy', $draft) }}"
                                                  onsubmit="return confirm('Delete this draft?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded-lg px-2 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($plans->isEmpty())
            <div class="hero-portal-panel p-6 text-sm text-amber-900">
                No active plans are available. Activate retail catalog plans before building a household package.
            </div>
        @else
            <form method="POST" action="{{ route('admin.household-enrollment.store') }}"
                  class="space-y-6"
                  x-data="householdBuilder({
                      planMeta: @js($planMeta),
                      planPricing: @js($planPricing),
                      taxRate: {{ (float) ($taxRate ?? 0.10) }},
                      maxChildAge: {{ (int) $maxChildAge }},
                      taxExempt: {{ old('tax_exempt', $form['tax_exempt'] ?? false) ? 'true' : 'false' }},
                      discountAmount: @js(old('discount_amount', $form['discount_amount'] ?? '0')),
                      usaPaymentsEnabled: {{ $usaPaymentsEnabled ? 'true' : 'false' }},
                      initialLines: @js(
                          old('lines')
                              ? collect(old('lines'))->map(function ($line) {
                                  return [
                                      'plan_id' => (string) ($line['plan_id'] ?? ''),
                                      'billing_interval' => (string) ($line['billing_interval'] ?? 'yearly'),
                                      'auto_renew' => ! empty($line['auto_renew']),
                                      'people' => $line['covered_people'] ?? $line['people'] ?? [],
                                  ];
                              })->values()->all()
                              : ($form['lines'] ?? null)
                      ),
                  })">
                @csrf
                @if ($editing)
                    <input type="hidden" name="draft_id" value="{{ $editing->id }}">
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                        @if ($editing->isAwaitingPayment())
                            Editing unpaid package <span class="font-mono font-semibold">{{ $editing->reference }}</span>
                            for {{ $editing->payerFullName() }}.
                            <strong>Save changes</strong> updates plans/people without emailing;
                            <strong>Submit</strong> refreshes payment according to the method (clears the old link).
                        @else
                            Editing draft <span class="font-mono font-semibold">{{ $editing->reference }}</span>
                            for {{ $editing->payerFullName() }}.
                            <strong>Save draft</strong> keeps it unpublished;
                            <strong>Submit</strong> sends/charges according to the payment method.
                        @endif
                        <a href="{{ route('admin.household-enrollment.index') }}" class="ml-1 font-semibold underline">Start new instead</a>
                        @if ($editing->account_user_id)
                            ·
                            <a href="{{ route('portal.customers.show', $editing->account_user_id) }}" class="font-semibold underline">Back to customer</a>
                        @endif
                    </div>
                @endif

                <div
                    class="hero-portal-panel overflow-hidden"
                    x-data="{ payerType: @js(old('payer_type', $form['payer_type'] ?? 'individual')) }"
                >
                    <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                        <div class="text-sm font-semibold text-slate-900">Payer (portal login)</div>
                        <div class="text-xs text-slate-500">Owns every membership in this package under one email</div>
                    </div>
                    <div class="grid grid-cols-1 gap-4 p-6 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <span class="block text-sm font-medium text-slate-700">Is this for a company or an individual?</span>
                            <div class="mt-2 flex flex-wrap gap-4 text-sm text-slate-700">
                                <label class="inline-flex items-center gap-2">
                                    <input type="radio" name="payer_type" value="individual" x-model="payerType"
                                           class="border-slate-300 text-hero-primary focus:ring-hero-primary">
                                    Individual
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input type="radio" name="payer_type" value="company" x-model="payerType"
                                           class="border-slate-300 text-hero-primary focus:ring-hero-primary">
                                    Company
                                </label>
                            </div>
                        </div>
                        <div class="sm:col-span-2" x-show="payerType === 'company'" x-cloak>
                            <label for="payer_company_name" class="block text-sm font-medium text-slate-700">Company name</label>
                            <input id="payer_company_name" type="text" name="payer_company_name"
                                   value="{{ old('payer_company_name', $form['payer_company_name'] ?? '') }}"
                                   :required="payerType === 'company'"
                                   class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm"
                                   placeholder="Legal or trading name">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">First name</label>
                            <input type="text" name="payer_first_name" required value="{{ old('payer_first_name', $form['payer_first_name'] ?? '') }}"
                                   class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Last name</label>
                            <input type="text" name="payer_last_name" required value="{{ old('payer_last_name', $form['payer_last_name'] ?? '') }}"
                                   class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Portal email</label>
                            <input type="email" name="payer_email" required value="{{ old('payer_email', $form['payer_email'] ?? '') }}"
                                   class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-slate-700">Phone</label>
                            <input type="text" name="payer_phone" value="{{ old('payer_phone', $form['payer_phone'] ?? '') }}"
                                   class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium text-slate-700">Notes (optional)</label>
                            <textarea name="notes" rows="2" class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm">{{ old('notes', $form['notes'] ?? '') }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="hero-portal-panel overflow-hidden">
                    <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                        <div class="text-sm font-semibold text-slate-900">Package lines</div>
                        <div class="text-xs text-slate-500">Add one line per plan. Adult children ({{ $maxChildAge }}+) get Individual lines, not family dependents.</div>
                    </div>

                    <div class="space-y-6 p-6">
                        <template x-for="(line, lineIndex) in lines" :key="line.key">
                            <div class="rounded-2xl border border-slate-200 bg-slate-50/60 p-4" data-household-line>
                                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                                    <div class="text-sm font-semibold text-slate-900">
                                        Line <span x-text="lineIndex + 1"></span>
                                        <span class="ml-2 font-normal text-slate-500" x-text="linePlanLabel(line)"></span>
                                    </div>
                                    <button type="button" class="text-sm font-semibold text-red-700 hover:underline"
                                            @click="removeLine(lineIndex)" x-show="lines.length > 1">Remove</button>
                                </div>

                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div class="sm:col-span-2">
                                        <label class="block text-xs font-medium uppercase tracking-wide text-slate-500">Plan</label>
                                        {{-- Options are Blade-rendered (not Alpine x-for). Alpine x-for inside
                                             <select> fails to keep the selected plan visible after hydrate/save. --}}
                                        <select :name="'lines['+lineIndex+'][plan_id]'" x-model="line.plan_id" required
                                                @change="onPlanChange(line)"
                                                class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
                                            <option value="">Select plan</option>
                                            @foreach ($planMeta as $planId => $plan)
                                                <option value="{{ $planId }}">{{ $plan['label'] ?? $plan['name'] ?? ('Plan #'.$planId) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium uppercase tracking-wide text-slate-500">Billing</label>
                                        <select :name="'lines['+lineIndex+'][billing_interval]'" x-model="line.billing_interval"
                                                class="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
                                            <option value="yearly">Annual</option>
                                            <option value="monthly">Monthly</option>
                                            <option value="onetime">One-time</option>
                                        </select>
                                    </div>
                                </div>

                                <label class="mt-3 inline-flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" :name="'lines['+lineIndex+'][auto_renew]'" value="1"
                                           x-model="line.auto_renew"
                                           class="rounded border-slate-300 text-hero-primary focus:ring-hero-primary">
                                    Auto-renew this line
                                </label>

                                <div class="mt-4 space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Covered people</div>
                                        <button type="button" class="text-xs font-semibold text-hero-primary hover:underline"
                                                x-show="canAddPerson(line)"
                                                @click="addPerson(line)">Add person</button>
                                    </div>

                                    <template x-for="(person, personIndex) in line.people" :key="person.key">
                                        <div class="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 bg-white p-3 sm:grid-cols-6">
                                            <div class="sm:col-span-2">
                                                <label class="block text-xs text-slate-500">First name</label>
                                                <input type="text" required
                                                       :name="'lines['+lineIndex+'][covered_people]['+personIndex+'][first_name]'"
                                                       x-model="person.first_name"
                                                       class="mt-1 w-full rounded-lg border border-slate-200 px-2 py-2 text-sm">
                                            </div>
                                            <div class="sm:col-span-2">
                                                <label class="block text-xs text-slate-500">Last name</label>
                                                <input type="text" required
                                                       :name="'lines['+lineIndex+'][covered_people]['+personIndex+'][last_name]'"
                                                       x-model="person.last_name"
                                                       class="mt-1 w-full rounded-lg border border-slate-200 px-2 py-2 text-sm">
                                            </div>
                                            <div>
                                                <label class="block text-xs text-slate-500">DOB <span class="text-red-600">*</span></label>
                                                <div class="relative mt-1">
                                                    <input type="text"
                                                           required
                                                           class="hero-date-input w-full rounded-lg border border-slate-200 py-2 pl-2 pr-9 text-sm"
                                                           :name="'lines['+lineIndex+'][covered_people]['+personIndex+'][date_of_birth]'"
                                                           x-model="person.date_of_birth"
                                                           data-max-date="today"
                                                           data-alpine-date="1"
                                                           autocomplete="off"
                                                           placeholder="e.g. 30/09/1968"
                                                           x-init="$nextTick(() => { window.bindHeroDateInput?.($el); })"
                                                           @click.prevent="$el._flatpickr ? $el._flatpickr.open() : window.bindHeroDateInput?.($el)?.open()"
                                                           @change="person.dobTouched = true; validatePersonAge(line, person)"
                                                           @blur="person.dobTouched = true; validatePersonAge(line, person)"
                                                           @input="validatePersonAge(line, person)">
                                                    <button type="button"
                                                            class="absolute inset-y-0 right-0 flex w-8 items-center justify-center text-slate-500 hover:text-hero-primary"
                                                            tabindex="-1"
                                                            @click.prevent="
                                                                const input = $el.previousElementSibling;
                                                                if (!input) return;
                                                                const fp = input._flatpickr || window.bindHeroDateInput?.(input);
                                                                fp?.open();
                                                            "
                                                            aria-label="Open calendar">
                                                        <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                                                    </button>
                                                </div>
                                            </div>
                                            <div>
                                                <label class="block text-xs text-slate-500">Role</label>
                                                <select :name="'lines['+lineIndex+'][covered_people]['+personIndex+'][relationship]'"
                                                        x-model="person.relationship"
                                                        @change="onRoleChange(line, person, personIndex)"
                                                        class="mt-1 w-full rounded-lg border border-slate-200 px-2 py-2 text-sm">
                                                    <option value="primary" :disabled="personIndex !== 0">Primary</option>
                                                    <option value="spouse" :disabled="personIndex === 0 || spouseTaken(line, personIndex)">Spouse / partner</option>
                                                    <option value="child" :disabled="personIndex === 0">Child</option>
                                                    <option value="step_child" :disabled="personIndex === 0">Step child</option>
                                                    <option value="foster_child" :disabled="personIndex === 0">Foster child</option>
                                                </select>
                                                <input type="hidden" :name="'lines['+lineIndex+'][covered_people]['+personIndex+'][role]'" :value="person.relationship">
                                                <input type="hidden" :name="'lines['+lineIndex+'][covered_people]['+personIndex+'][is_primary]'" :value="person.relationship === 'primary' ? 1 : 0">
                                            </div>
                                            <div class="sm:col-span-6" x-show="person.ageError" x-cloak>
                                                <p class="text-sm font-semibold text-red-700" x-text="person.ageError"></p>
                                            </div>
                                            <div class="sm:col-span-6 flex justify-end" x-show="line.people.length > 1 && person.relationship !== 'primary'">
                                                <button type="button" class="text-xs font-semibold text-red-700 hover:underline"
                                                        @click="removePerson(line, personIndex)">Remove person</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>

                                <p class="mt-3 text-sm text-slate-600">
                                    Line total:
                                    <span class="font-semibold text-slate-900" x-text="'$' + money(lineBase(line))"></span>
                                </p>
                            </div>
                        </template>

                        <div class="flex justify-end pt-1">
                            <button type="button" @click="addLine()"
                                    class="hero-btn-primary !px-3 !py-2 text-sm">
                                Add plan line
                            </button>
                        </div>
                    </div>
                </div>

                <div class="hero-portal-panel overflow-hidden">
                    <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                        <div class="text-sm font-semibold text-slate-900">Payment &amp; totals</div>
                    </div>
                    <div class="grid grid-cols-1 gap-6 p-6 lg:grid-cols-2">
                        <div class="space-y-3">
                            <label class="block text-sm font-medium text-slate-700">Payment method</label>
                            <div class="space-y-2 text-sm">
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="payment_method" value="email_link" x-model="paymentMethod"
                                           :disabled="! usaPaymentsEnabled" @checked(old('payment_method', 'email_link') === 'email_link')>
                                    Email secure payment link
                                </label>
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="payment_method" value="usa_payments" x-model="paymentMethod"
                                           :disabled="! usaPaymentsEnabled" @checked(old('payment_method') === 'usa_payments')>
                                    Card on this device
                                </label>
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="payment_method" value="manual" x-model="paymentMethod"
                                           @checked(old('payment_method') === 'manual')>
                                    Cash / check (activate now)
                                </label>
                            </div>
                            @if(auth()->user()->hasRole('admin'))
                                <label class="mt-4 inline-flex items-center gap-2 text-sm text-slate-700">
                                    <input type="checkbox" name="tax_exempt" value="1" x-model="taxExempt"
                                           class="rounded border-slate-300 text-hero-primary focus:ring-hero-primary">
                                    Tax exempt (waive TCA)
                                </label>
                            @endif
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm space-y-3">
                            <div>
                                <label for="discount_amount" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Discount (USD)</label>
                                <input id="discount_amount" name="discount_amount" type="number" min="0" step="0.01"
                                       x-model="discountAmount"
                                       class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary"
                                       placeholder="0.00">
                                <p class="mt-1 text-xs text-slate-500">Applied once to the package total before TCA.</p>
                            </div>
                            <div class="space-y-1.5 border-t border-slate-200 pt-3">
                                <div class="flex justify-between gap-3"><span>Subtotal</span><span class="font-semibold" x-text="'$' + money(subtotal())"></span></div>
                                <div class="flex justify-between gap-3 text-emerald-800" x-show="discountValue() > 0" x-cloak>
                                    <span>Discount</span>
                                    <span class="font-semibold" x-text="'-$' + money(discountValue())"></span>
                                </div>
                                <div class="flex justify-between gap-3">
                                    <span x-text="taxExempt ? 'Tax exempt' : ('TCA (' + Math.round(taxRate * 100) + '%)')"></span>
                                    <span class="font-semibold" x-text="'$' + money(taxAmount())"></span>
                                </div>
                                <div class="mt-2 flex justify-between gap-3 border-t border-slate-200 pt-2 text-base font-bold">
                                    <span>Total</span><span x-text="'$' + money(total())"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="border-t border-slate-100 px-6 py-4 flex flex-wrap items-center gap-3">
                        <button type="submit"
                                formaction="{{ route('admin.household-enrollment.draft.store') }}"
                                class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 hover:bg-slate-50"
                                @click="showDobErrors = true"
                                :disabled="! canSubmitHousehold()"
                                :class="! canSubmitHousehold() && 'opacity-50 cursor-not-allowed'">
                            {{ isset($editing) && $editing && $editing->isAwaitingPayment()
                                ? 'Save changes'
                                : (isset($editing) && $editing ? 'Update draft' : 'Save as Draft') }}
                        </button>
                        <button type="submit"
                                class="rounded-xl bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover"
                                @click="showDobErrors = true"
                                :disabled="! canSubmitHousehold()"
                                :class="! canSubmitHousehold() && 'opacity-50 cursor-not-allowed'">
                            {{ isset($editing) && $editing && $editing->isAwaitingPayment()
                                ? 'Update & send payment'
                                : 'Submit household package' }}
                        </button>
                        <p class="w-full text-xs text-slate-500">
                            {{ isset($editing) && $editing && $editing->isAwaitingPayment()
                                ? 'Save changes updates this unpaid package without emailing. Submit regenerates the payment flow.'
                                : 'Save as Draft stores the package without emailing or charging the client.' }}
                        </p>
                        <p class="w-full text-xs text-red-700" x-show="showDobErrors && ! canSubmitHousehold()" x-cloak>
                            Fix errors before submitting — DOB is required for every person, and children {{ $maxChildAge }}+ need Individual plans.
                        </p>
                    </div>
                </div>
            </form>
        @endif
    </div>

    @push('scripts')
        <script>
            function householdBuilder(config) {
                const uid = () => Math.random().toString(36).slice(2, 10);
                const blankPerson = (relationship = 'primary') => ({
                    key: uid(),
                    first_name: '',
                    last_name: '',
                    date_of_birth: '',
                    relationship,
                    role: relationship,
                    ageError: '',
                    dobTouched: false,
                });
                const blankLine = () => ({
                    key: uid(),
                    plan_id: '',
                    billing_interval: 'yearly',
                    auto_renew: true,
                    people: [blankPerson('primary')],
                });
                const hydrateLines = (rawLines) => {
                    if (! Array.isArray(rawLines) || rawLines.length === 0) {
                        return [blankLine()];
                    }
                    return rawLines.map((line) => {
                        const peopleSource = Array.isArray(line.people) && line.people.length
                            ? line.people
                            : (Array.isArray(line.covered_people) && line.covered_people.length
                                ? line.covered_people
                                : [{ first_name: '', last_name: '', date_of_birth: '', relationship: 'primary', role: 'primary' }]);

                        return {
                            key: uid(),
                            plan_id: String(line.plan_id || ''),
                            billing_interval: line.billing_interval || 'yearly',
                            auto_renew: line.auto_renew !== false && line.auto_renew !== '0' && line.auto_renew !== 0,
                            people: peopleSource.map((person) => ({
                                key: uid(),
                                first_name: person.first_name || '',
                                last_name: person.last_name || '',
                                date_of_birth: person.date_of_birth || '',
                                relationship: person.relationship || person.role || 'primary',
                                role: person.role || person.relationship || 'primary',
                                ageError: '',
                                dobTouched: false,
                            })),
                        };
                    });
                };

                return {
                    ...config,
                    showDobErrors: false,
                    paymentMethod: @js(old('payment_method', $form['payment_method'] ?? ($usaPaymentsEnabled ? 'email_link' : 'manual'))),
                    lines: hydrateLines(config.initialLines),
                    destroyDatePickers(root) {
                        root?.querySelectorAll?.('input.hero-date-input').forEach((input) => {
                            input._flatpickr?.destroy();
                        });
                    },
                    addLine() { this.lines.push(blankLine()); },
                    removeLine(index) {
                        if (this.lines.length <= 1) return;
                        const lineEls = this.$el?.querySelectorAll?.('[data-household-line]');
                        this.destroyDatePickers(lineEls?.[index]);
                        this.lines.splice(index, 1);
                    },
                    onPlanChange(line) {
                        const meta = this.planMeta[String(line.plan_id)] || null;
                        if (meta && meta.billing_interval === 'one_time') {
                            line.billing_interval = 'onetime';
                            line.auto_renew = false;
                        }
                        if (meta && ! meta.is_family && line.people.length > 1) {
                            line.people = [line.people[0]];
                            line.people[0].relationship = 'primary';
                        }
                        line.people.forEach((p) => this.validatePersonAge(line, p));
                    },
                    linePlanLabel(line) {
                        const meta = this.planMeta[String(line.plan_id)];
                        return meta ? meta.name : '';
                    },
                    canAddPerson(line) {
                        const meta = this.planMeta[String(line.plan_id)];
                        if (! meta || ! meta.is_family) return false;
                        return line.people.length < (meta.capacity || 4);
                    },
                    spouseTaken(line, personIndex) {
                        return line.people.some((person, index) => index !== personIndex && person.relationship === 'spouse');
                    },
                    onRoleChange(line, person, personIndex) {
                        if (personIndex === 0) {
                            person.relationship = 'primary';
                        } else if (person.relationship === 'primary') {
                            person.relationship = this.spouseTaken(line, personIndex) ? 'child' : 'spouse';
                        } else if (person.relationship === 'spouse' && this.spouseTaken(line, personIndex)) {
                            person.relationship = 'child';
                        }
                        person.role = person.relationship;
                        this.validatePersonAge(line, person);
                    },
                    addPerson(line) {
                        if (! this.canAddPerson(line)) return;
                        const hasSpouse = line.people.some((person) => person.relationship === 'spouse');
                        line.people.push(blankPerson(line.people.length === 0 ? 'primary' : (hasSpouse ? 'child' : 'spouse')));
                    },
                    removePerson(line, index) {
                        if (line.people.length <= 1) return;
                        line.people.splice(index, 1);
                    },
                    ageOn(dob) {
                        if (! dob) return null;
                        const raw = String(dob).trim();
                        let birth = null;
                        if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
                            birth = new Date(raw + 'T00:00:00');
                        } else {
                            const m = raw.match(/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/);
                            if (m) {
                                const d = Number(m[1]);
                                const mo = Number(m[2]);
                                const y = Number(m[3]);
                                // Prefer DD/MM/YYYY (portal Flatpickr display), fall back if invalid month.
                                birth = mo > 12
                                    ? new Date(y, d - 1, mo)
                                    : new Date(y, mo - 1, d);
                            }
                        }
                        if (! birth || Number.isNaN(birth.getTime())) return null;
                        const today = new Date();
                        let age = today.getFullYear() - birth.getFullYear();
                        const monthDiff = today.getMonth() - birth.getMonth();
                        if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) age--;
                        return age;
                    },
                    validatePersonAge(line, person) {
                        person.ageError = '';
                        const age = this.ageOn(person.date_of_birth);
                        if (age === null) {
                            // Only show the required message after the field was touched or submit was attempted.
                            if (person.dobTouched || this.showDobErrors) {
                                person.ageError = 'Date of birth is required.';
                            }
                            return;
                        }
                        const rel = String(person.relationship || '').toLowerCase();
                        const childRels = ['child', 'son', 'daughter', 'step_child', 'stepchild', 'foster_child', 'fosterchild'];
                        if (childRels.includes(rel) && age >= this.maxChildAge) {
                            person.ageError = 'Needs an Individual plan (age ' + age + ' is not under ' + this.maxChildAge + ').';
                        }
                    },
                    personHasBlockingAgeIssue(person) {
                        const age = this.ageOn(person.date_of_birth);
                        if (age === null) {
                            return true;
                        }
                        const rel = String(person.relationship || '').toLowerCase();
                        const childRels = ['child', 'son', 'daughter', 'step_child', 'stepchild', 'foster_child', 'fosterchild'];
                        return childRels.includes(rel) && age >= this.maxChildAge;
                    },
                    canSubmitHousehold() {
                        if (this.lines.length === 0) {
                            return false;
                        }
                        return ! this.lines.some((line) => line.people.some((p) => this.personHasBlockingAgeIssue(p)));
                    },
                    hasAgeErrors() {
                        return this.lines.some((line) => line.people.some((p) => {
                            this.validatePersonAge(line, p);
                            return !!p.ageError;
                        }));
                    },
                    lineBase(line) {
                        if (! line.plan_id) return 0;
                        const byInterval = this.planPricing[String(line.plan_id)] || {};
                        const priced = byInterval[line.billing_interval] || null;
                        return Number(priced?.base || 0);
                    },
                    subtotal() {
                        return this.lines.reduce((sum, line) => sum + this.lineBase(line), 0);
                    },
                    discountValue() {
                        let discount = Math.max(0, Number(this.discountAmount || 0));
                        const base = this.subtotal();
                        if (discount > base) discount = base;
                        return Math.round(discount * 100) / 100;
                    },
                    taxable() {
                        return Math.round((this.subtotal() - this.discountValue()) * 100) / 100;
                    },
                    taxAmount() {
                        if (this.taxExempt) return 0;
                        return Math.round(this.taxable() * this.taxRate * 100) / 100;
                    },
                    total() {
                        return Math.round((this.taxable() + this.taxAmount()) * 100) / 100;
                    },
                    money(value) {
                        return Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    },
                };
            }
        </script>
    @endpush
</x-portal-layout>
