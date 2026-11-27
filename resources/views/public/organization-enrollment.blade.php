<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Organization Enrollment | HERO Client Rescue</title>
    @include('layouts.partials.favicon')
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=montserrat:500,600,700,800|open-sans:400,500,600,700&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: "Open Sans", ui-sans-serif, system-ui, sans-serif; }
        .font-display { font-family: Montserrat, ui-sans-serif, system-ui, sans-serif; }
        .enroll-canvas {
            background:
                radial-gradient(ellipse 80% 50% at 100% 0%, rgba(22, 58, 110, 0.08), transparent 55%),
                linear-gradient(180deg, #f7f8fb 0%, #eef1f6 100%);
            min-height: 100vh;
        }
        .step-pill { transition: background .15s, color .15s, box-shadow .15s; }
        .plan-card input[type=number]::-webkit-outer-spin-button,
        .plan-card input[type=number]::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    </style>
</head>
<body class="enroll-canvas text-slate-900 antialiased">
@include('layouts.partials.hero-site-brand-bar', [
    'portalLabel' => 'Organization Enrollment',
    'homeUrl' => 'https://www.heroclientrescue.com/',
])

@php
    $sbPlans = $smallBusinessPlans->map(fn ($p) => [
        'id' => $p->id,
        'code' => $p->code,
        'name' => $p->name,
        'tier' => $p->tier,
        'price' => (float) ($p->price ?? 0),
        'price_monthly' => (float) ($p->price_monthly ?? 0),
        'features' => is_array($p->features) ? array_values($p->features) : [],
        'min_members' => (int) ($p->min_members ?? 0),
    ])->values();
    $corpPlans = $corporatePlans->map(fn ($p) => [
        'id' => $p->id,
        'code' => $p->code,
        'name' => $p->name,
        'tier' => $p->tier,
        'price' => (float) ($p->price ?? 0),
        'price_monthly' => (float) ($p->price_monthly ?? 0),
        'features' => is_array($p->features) ? array_values($p->features) : [],
        'min_members' => (int) ($p->min_members ?? 0),
    ])->values();
    $taxRate = \App\Support\TcaTax::configuredRate();
@endphp

<div
    class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:py-12"
    x-data="orgEnroll({
        segment: @js($initialSegment),
        sbPlans: @js($sbPlans),
        corpPlans: @js($corpPlans),
        taxRate: {{ $taxRate }},
        industries: @js($industries),
    })"
>
    <div class="mb-8 max-w-3xl">
        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[color:var(--hero-primary)]">Organization enrollment</p>
        <h1 class="font-display mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">Enroll Your Business in HERO Coverage</h1>
        <p class="mt-3 text-base text-slate-600">Companies, embassies, NGOs, and organizations can enroll staff online with minimal back-and-forth.</p>
    </div>

    {{-- Stepper --}}
    <ol class="mb-8 grid grid-cols-2 gap-2 sm:grid-cols-4">
        <template x-for="(label, idx) in ['Company Size','Company Details','Select Plan','Review & Submit']" :key="idx">
            <li class="step-pill flex items-center gap-2 rounded-xl border px-3 py-2 text-sm"
                :class="step === idx + 1 ? 'border-[color:var(--hero-primary)] bg-[color:var(--hero-primary)] text-white shadow-sm' : (step > idx + 1 ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white text-slate-500')">
                <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold"
                      :class="step === idx + 1 ? 'bg-white/20' : (step > idx + 1 ? 'bg-emerald-200 text-emerald-900' : 'bg-slate-100')"
                      x-text="idx + 1"></span>
                <span class="truncate font-semibold" x-text="label"></span>
            </li>
        </template>
    </ol>

    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('public.organization-enrollment.store') }}" @submit="prepareSubmit">
        @csrf
        <input type="hidden" name="segment" :value="segment">
        <input type="hidden" name="billing_cycle" :value="billingCycle">
        <input type="hidden" name="authorized" value="1" x-ref="authorizedInput" disabled>
        <template x-for="(row, i) in selectedPlanPayload()" :key="row.plan_id">
            <div>
                <input type="hidden" :name="'plan_quantities['+i+'][plan_id]'" :value="row.plan_id">
                <input type="hidden" :name="'plan_quantities['+i+'][qty]'" :value="row.qty">
            </div>
        </template>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[1fr_320px]">
            <div class="space-y-6">
                {{-- Step 1 --}}
                <div x-show="step === 1" x-cloak class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                    <h2 class="font-display text-xl font-bold text-slate-900">Select Your Company Size</h2>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        <button type="button" @click="segment = 'small_business'"
                                class="rounded-2xl border-2 p-5 text-left transition"
                                :class="segment === 'small_business' ? 'border-[color:var(--hero-primary)] bg-slate-50' : 'border-slate-200 hover:border-slate-300'">
                            <div class="flex items-center justify-between">
                                <span class="font-display text-lg font-bold">Small Business</span>
                                <span class="h-4 w-4 rounded-full border-2" :class="segment === 'small_business' ? 'border-[color:var(--hero-primary)] bg-[color:var(--hero-primary)]' : 'border-slate-300'"></span>
                            </div>
                            <p class="mt-2 text-sm text-slate-600">(25–400 employees)</p>
                        </button>
                        <button type="button" @click="segment = 'corporate'"
                                class="rounded-2xl border-2 p-5 text-left transition"
                                :class="segment === 'corporate' ? 'border-[color:var(--hero-primary)] bg-slate-50' : 'border-slate-200 hover:border-slate-300'">
                            <div class="flex items-center justify-between">
                                <span class="font-display text-lg font-bold">Corporate</span>
                                <span class="h-4 w-4 rounded-full border-2" :class="segment === 'corporate' ? 'border-[color:var(--hero-primary)] bg-[color:var(--hero-primary)]' : 'border-slate-300'"></span>
                            </div>
                            <p class="mt-2 text-sm text-slate-600">(400+ employees)</p>
                        </button>
                    </div>
                    <label class="mt-6 block text-sm font-semibold text-slate-700">Number of Employees</label>
                    <input type="number" name="employee_count" min="1" x-model.number="employeeCount"
                           class="mt-2 w-full max-w-xs rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20"
                           value="{{ old('employee_count', 25) }}">
                    <div class="mt-8 flex justify-end">
                        <button type="button" @click="step = 2" class="rounded-xl bg-[color:var(--hero-primary)] px-5 py-3 text-sm font-semibold text-white hover:opacity-95">Continue to Enrollment →</button>
                    </div>
                </div>

                {{-- Step 2 --}}
                <div x-show="step === 2" x-cloak class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                    <h2 class="font-display text-xl font-bold text-slate-900">Tell Us About Your Company</h2>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-semibold text-slate-700">Company / Organization Name <span class="text-red-500">*</span></label>
                            <input name="company_name" required x-model="companyName" value="{{ old('company_name') }}" placeholder="e.g., Global Logistics S.A."
                                   class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700">Industry / Organization Type <span class="text-red-500">*</span></label>
                            <select name="industry" required x-model="industry" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20">
                                <option value="">Select…</option>
                                <template x-for="ind in industries" :key="ind">
                                    <option :value="ind" x-text="ind" :selected="industry === ind"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700">Point of Contact Full Name <span class="text-red-500">*</span></label>
                            <input name="contact_name" required x-model="contactName" value="{{ old('contact_name') }}" placeholder="e.g., Marie Dupont"
                                   class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700">Position / Title <span class="text-red-500">*</span></label>
                            <input name="contact_position" required x-model="contactPosition" value="{{ old('contact_position') }}" placeholder="e.g., HR Manager"
                                   class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700">Email Address for Portal Setup <span class="text-red-500">*</span></label>
                            <input type="email" name="contact_email" required x-model="contactEmail" value="{{ old('contact_email') }}"
                                   class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20">
                            <p class="mt-1 text-xs text-slate-500">This email will be used to create the company portal.</p>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700">Phone / WhatsApp Number <span class="text-red-500">*</span></label>
                            <input name="contact_phone" required x-model="contactPhone" value="{{ old('contact_phone') }}" placeholder="e.g., +509 37 12 3456"
                                   class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-semibold text-slate-700">Company Address / Location <span class="text-red-500">*</span></label>
                            <input name="address" required x-model="address" value="{{ old('address') }}" placeholder="e.g., 12 Rue des Miracles, Port-au-Prince"
                                   class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20">
                        </div>
                        <div class="sm:col-span-2">
                            <span class="block text-sm font-semibold text-slate-700">Preferred Billing Cycle</span>
                            <div class="mt-2 inline-flex rounded-xl border border-slate-200 bg-slate-50 p-1">
                                <button type="button" @click="billingCycle = 'monthly'" class="rounded-lg px-4 py-2 text-sm font-semibold" :class="billingCycle === 'monthly' ? 'bg-white text-slate-900 shadow' : 'text-slate-500'">Monthly</button>
                                <button type="button" @click="billingCycle = 'yearly'" class="rounded-lg px-4 py-2 text-sm font-semibold" :class="billingCycle === 'yearly' ? 'bg-white text-slate-900 shadow' : 'text-slate-500'">Yearly</button>
                            </div>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-semibold text-slate-700">Notes / Special Requirements</label>
                            <textarea name="notes" rows="3" x-model="notes" class="mt-2 w-full rounded-xl border border-slate-300 px-4 py-3 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20">{{ old('notes') }}</textarea>
                        </div>
                    </div>
                    <div class="mt-8 flex justify-between gap-3">
                        <button type="button" @click="step = 1" class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">Back</button>
                        <button type="button" @click="if (validateStep2()) step = 3" class="rounded-xl bg-[color:var(--hero-primary)] px-5 py-3 text-sm font-semibold text-white hover:opacity-95">Continue to Plan Selection</button>
                    </div>
                </div>

                {{-- Step 3 --}}
                <div x-show="step === 3" x-cloak class="space-y-4">
                    <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                        <h2 class="font-display text-xl font-bold text-slate-900">Select Coverage Plans & Enter Quantities</h2>
                        <p class="mt-2 text-sm text-slate-600">Choose one or more plans and enter headcount for each.</p>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <template x-for="plan in activePlans()" :key="plan.id">
                            <div class="plan-card rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <div class="text-xs font-bold uppercase tracking-wide text-[color:var(--hero-primary)]" x-text="plan.code"></div>
                                        <div class="font-display mt-1 text-lg font-bold text-slate-900" x-text="plan.name"></div>
                                    </div>
                                    <div class="text-right">
                                        <div class="font-display text-lg font-bold text-slate-900">
                                            $<span x-text="unitPrice(plan).toFixed(2)"></span>
                                        </div>
                                        <div class="text-xs text-slate-500" x-text="billingCycle === 'yearly' ? 'Yearly' : 'Monthly'"></div>
                                    </div>
                                </div>
                                <ul class="mt-3 space-y-1 text-sm text-slate-600">
                                    <template x-for="(f, fi) in (plan.features || []).slice(0, 3)" :key="fi">
                                        <li class="flex gap-2"><span class="text-emerald-600">•</span><span x-text="f"></span></li>
                                    </template>
                                </ul>
                                <label class="mt-4 block text-xs font-semibold uppercase tracking-wide text-slate-500">Quantity</label>
                                <input type="number" min="0" x-model.number="qtys[plan.id]"
                                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-[color:var(--hero-primary)] focus:outline-none focus:ring-2 focus:ring-[color:var(--hero-primary)]/20">
                                <p class="mt-1 text-xs text-slate-400" x-show="plan.min_members > 0" x-text="'Minimum ' + plan.min_members + ' when selected'"></p>
                            </div>
                        </template>
                    </div>
                    <p class="text-xs text-slate-500">All prices in USD and subject to {{ (int) round($taxRate * 100) }}% TCA tax.</p>
                    <div class="flex justify-between gap-3">
                        <button type="button" @click="step = 2" class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">Back</button>
                        <button type="button" @click="if (validateStep3()) step = 4" class="rounded-xl bg-[color:var(--hero-primary)] px-5 py-3 text-sm font-semibold text-white hover:opacity-95">Review Enrollment →</button>
                    </div>
                </div>

                {{-- Step 4 --}}
                <div x-show="step === 4" x-cloak class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                    <h2 class="font-display text-xl font-bold text-slate-900">Review Your Enrollment Request</h2>
                    <p class="mt-2 text-sm text-slate-600">Once submitted, HERO will review and set up your company portal.</p>

                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        <div class="rounded-xl border border-slate-100 bg-slate-50 p-4 text-sm">
                            <div class="font-semibold text-slate-900">Company Summary</div>
                            <dl class="mt-3 space-y-2 text-slate-700">
                                <div><dt class="text-xs uppercase text-slate-500">Company</dt><dd x-text="companyName"></dd></div>
                                <div><dt class="text-xs uppercase text-slate-500">Size</dt><dd><span x-text="employeeCount"></span> employees · <span x-text="segment === 'corporate' ? 'Corporate' : 'Small Business'"></span></dd></div>
                                <div><dt class="text-xs uppercase text-slate-500">Location</dt><dd x-text="address"></dd></div>
                                <div><dt class="text-xs uppercase text-slate-500">Industry</dt><dd x-text="industry"></dd></div>
                            </dl>
                        </div>
                        <div class="rounded-xl border border-slate-100 bg-slate-50 p-4 text-sm">
                            <div class="font-semibold text-slate-900">Pricing Summary</div>
                            <dl class="mt-3 space-y-2 text-slate-700">
                                <div class="flex justify-between"><span>Subtotal</span><span>$<span x-text="subtotal().toFixed(2)"></span></span></div>
                                <div class="flex justify-between"><span>TCA Tax ({{ (int) round($taxRate * 100) }}%)</span><span>$<span x-text="tax().toFixed(2)"></span></span></div>
                                <div class="flex justify-between border-t border-slate-200 pt-2 font-bold text-slate-900"><span>Estimated Total</span><span>$<span x-text="total().toFixed(2)"></span></span></div>
                            </dl>
                        </div>
                    </div>

                    <div class="mt-4 overflow-hidden rounded-xl border border-slate-200">
                        <table class="min-w-full text-left text-sm">
                            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr><th class="px-4 py-3">Plan</th><th class="px-4 py-3">Qty</th><th class="px-4 py-3">Unit</th><th class="px-4 py-3">Line</th></tr>
                            </thead>
                            <tbody>
                            <template x-for="line in reviewLines()" :key="line.id">
                                <tr class="border-t border-slate-100">
                                    <td class="px-4 py-3"><span x-text="line.code"></span> — <span x-text="line.name"></span></td>
                                    <td class="px-4 py-3" x-text="line.qty"></td>
                                    <td class="px-4 py-3">$<span x-text="line.unit.toFixed(2)"></span></td>
                                    <td class="px-4 py-3">$<span x-text="line.line.toFixed(2)"></span></td>
                                </tr>
                            </template>
                            </tbody>
                        </table>
                    </div>

                    <label class="mt-6 flex items-start gap-3 text-sm text-slate-700">
                        <input type="checkbox" x-model="authorized" class="mt-1 rounded border-slate-300 text-[color:var(--hero-primary)] focus:ring-[color:var(--hero-primary)]">
                        <span>I authorize HERO Client Rescue S.A. to contact <strong x-text="companyName || 'this organization'"></strong> regarding this enrollment request and to create a company portal using the provided email.</span>
                    </label>

                    <div class="mt-8 flex justify-between gap-3">
                        <button type="button" @click="step = 3" class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">Back to Plans</button>
                        <button type="submit" :disabled="!authorized || submitting" class="rounded-xl bg-[color:var(--hero-primary)] px-5 py-3 text-sm font-semibold text-white hover:opacity-95 disabled:opacity-50">
                            Submit Enrollment Request
                        </button>
                    </div>
                </div>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-6 lg:self-start">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 class="font-display text-base font-bold text-slate-900">What Happens Next</h3>
                    <ol class="mt-4 space-y-3 text-sm text-slate-600">
                        <li><strong class="text-slate-900">Portal created</strong> — secure company portal with the email you provide.</li>
                        <li><strong class="text-slate-900">Plans reviewed</strong> — HERO confirms coverage quantities with your team.</li>
                        <li><strong class="text-slate-900">Invoice issued</strong> — clear enrollment-based invoice for activation.</li>
                    </ol>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm text-slate-600 shadow-sm">
                    Website button link for this form:<br>
                    <code class="mt-2 block break-all rounded-lg bg-slate-50 px-2 py-2 text-xs text-slate-800">{{ url('/enroll/organization') }}</code>
                    <p class="mt-2 text-xs">Corporate deep-link: <code class="break-all">?type=corporate</code></p>
                </div>
            </aside>
        </div>
    </form>
</div>

<script>
function orgEnroll(cfg) {
    const qtys = {};
    [...cfg.sbPlans, ...cfg.corpPlans].forEach(p => { qtys[p.id] = 0; });
    return {
        step: 1,
        segment: cfg.segment || 'small_business',
        sbPlans: cfg.sbPlans,
        corpPlans: cfg.corpPlans,
        taxRate: cfg.taxRate || 0.1,
        industries: cfg.industries || [],
        employeeCount: {{ (int) old('employee_count', 25) }},
        companyName: @js(old('company_name', '')),
        industry: @js(old('industry', '')),
        contactName: @js(old('contact_name', '')),
        contactEmail: @js(old('contact_email', '')),
        contactPhone: @js(old('contact_phone', '')),
        address: @js(old('address', '')),
        notes: @js(old('notes', '')),
        billingCycle: 'yearly',
        qtys,
        authorized: false,
        submitting: false,
        activePlans() { return this.segment === 'corporate' ? this.corpPlans : this.sbPlans; },
        unitPrice(plan) {
            if (this.billingCycle === 'monthly') return Number(plan.price_monthly || plan.price || 0);
            return Number(plan.price || ((plan.price_monthly || 0) * 12) || 0);
        },
        selectedPlanPayload() {
            return this.activePlans()
                .filter(p => Number(this.qtys[p.id] || 0) > 0)
                .map(p => ({ plan_id: p.id, qty: Number(this.qtys[p.id] || 0) }));
        },
        reviewLines() {
            return this.activePlans()
                .filter(p => Number(this.qtys[p.id] || 0) > 0)
                .map(p => {
                    const qty = Number(this.qtys[p.id] || 0);
                    const unit = this.unitPrice(p);
                    return { id: p.id, code: p.code, name: p.name, qty, unit, line: unit * qty };
                });
        },
        subtotal() { return this.reviewLines().reduce((s, l) => s + l.line, 0); },
        tax() { return this.subtotal() * this.taxRate; },
        total() { return this.subtotal() + this.tax(); },
        validateStep2() {
            if (!this.companyName || !this.industry || !this.contactName || !this.contactEmail || !this.contactPhone || !this.address) {
                alert('Please complete all required company fields.');
                return false;
            }
            return true;
        },
        validateStep3() {
            if (this.selectedPlanPayload().length === 0) {
                alert('Select at least one plan with a quantity greater than zero.');
                return false;
            }
            return true;
        },
        prepareSubmit(e) {
            if (!this.authorized) {
                e.preventDefault();
                alert('Please authorize HERO to contact your organization.');
                return;
            }
            this.$refs.authorizedInput.disabled = false;
            this.submitting = true;
        },
    };
}
</script>
</body>
</html>
