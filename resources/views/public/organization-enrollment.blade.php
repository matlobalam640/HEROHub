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
        :root {
            --enroll-navy: #0b2a8f;
            --enroll-navy-deep: #071f6b;
            --enroll-red: #c41230;
            --enroll-muted: #64748b;
            --enroll-border: #d7deea;
            --enroll-input: #f4f6fa;
            --enroll-card-shadow: 0 18px 40px -24px rgba(11, 42, 143, 0.35);
        }
        [x-cloak] { display: none !important; }
        body { font-family: "Open Sans", ui-sans-serif, system-ui, sans-serif; color: #0f172a; }
        .font-display { font-family: Montserrat, ui-sans-serif, system-ui, sans-serif; }
        .enroll-canvas {
            position: relative;
            min-height: 100vh;
            background:
                radial-gradient(ellipse 70% 45% at 0% 100%, rgba(11, 42, 143, 0.08), transparent 55%),
                radial-gradient(ellipse 55% 40% at 100% 100%, rgba(196, 18, 48, 0.06), transparent 50%),
                linear-gradient(180deg, #f7f8fb 0%, #eef2f8 100%);
            overflow-x: hidden;
        }
        .enroll-map {
            position: absolute; top: 4.5rem; right: -2rem; width: min(42vw, 420px);
            opacity: 0.09; pointer-events: none; z-index: 0;
        }
        .enroll-brand-bar.hero-site-brand-bar {
            background: linear-gradient(135deg, #9e0f28 0%, var(--enroll-red) 38%, #0b2a8f 120%);
            box-shadow: 0 8px 28px -12px rgba(161, 14, 40, 0.55);
        }
        .enroll-brand-bar .hero-site-brand-bar__strip {
            background: linear-gradient(90deg, rgba(255,255,255,0.35), rgba(255,255,255,0.05) 40%, transparent);
            height: 2px;
        }
        .enroll-brand-bar .hero-site-brand-bar__portal-pill {
            background: transparent; border: 0; box-shadow: none; color: rgba(255,255,255,0.9);
            letter-spacing: 0.16em; font-size: 0.72rem; padding: 0; border-radius: 0;
        }
        .enroll-brand-bar .hero-site-brand-bar__portal-pill::before { display: none; }
        .enroll-brand-bar .hero-site-brand-bar__center {
            position: static; transform: none; display: flex; margin-left: 0.75rem;
        }
        .enroll-card {
            background: #fff; border: 1px solid rgba(215, 222, 234, 0.9);
            border-radius: 1.25rem; box-shadow: var(--enroll-card-shadow);
        }
        .enroll-title {
            display: flex; align-items: center; gap: 0.85rem; color: var(--enroll-navy);
        }
        .enroll-title::before {
            content: ''; width: 4px; align-self: stretch; min-height: 1.6rem;
            border-radius: 999px; background: var(--enroll-red);
        }
        .enroll-label {
            display: block; margin-bottom: 0.45rem; font-size: 0.78rem;
            font-weight: 700; color: var(--enroll-navy);
        }
        .enroll-label .req { color: var(--enroll-red); }
        .enroll-field { position: relative; }
        .enroll-field > i {
            position: absolute; left: 0.85rem; top: 50%; transform: translateY(-50%);
            color: #94a3b8; font-size: 0.8rem; pointer-events: none;
        }
        .enroll-input, .enroll-select, .enroll-textarea {
            width: 100%; border: 1px solid var(--enroll-border); background: var(--enroll-input);
            border-radius: 0.75rem; padding: 0.52rem 0.85rem 0.52rem 2.35rem;
            font-size: 0.875rem; color: #0f172a; line-height: 1.35;
            min-height: 2.5rem;
            transition: border-color .15s, box-shadow .15s, background .15s;
        }
        .enroll-textarea { padding: 0.65rem 0.85rem; min-height: 5rem; resize: vertical; }
        .enroll-input:focus, .enroll-select:focus, .enroll-textarea:focus {
            outline: none; background: #fff; border-color: rgba(11, 42, 143, 0.45);
            box-shadow: 0 0 0 3px rgba(11, 42, 143, 0.12);
        }
        .enroll-btn-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.55rem;
            border-radius: 0.85rem; background: var(--enroll-navy); color: #fff;
            font-weight: 700; font-size: 0.92rem; padding: 0.85rem 1.25rem;
        }
        .enroll-btn-primary:hover { background: var(--enroll-navy-deep); }
        .enroll-btn-primary:disabled { opacity: 0.55; cursor: not-allowed; }
        .enroll-btn-secondary {
            display: inline-flex; align-items: center; justify-content: center; gap: 0.45rem;
            border-radius: 0.85rem; border: 1.5px solid var(--enroll-navy); color: var(--enroll-navy);
            background: #fff; font-weight: 700; font-size: 0.92rem; padding: 0.8rem 1.15rem;
        }
        .enroll-btn-secondary:hover { background: #f5f7ff; }
        .enroll-billing {
            display: flex; width: 100%; gap: 0.4rem; padding: 0.25rem;
            border: 1px solid var(--enroll-border); border-radius: 0.75rem; background: #fff;
            min-height: 2.5rem; box-sizing: border-box;
        }
        .enroll-billing button {
            flex: 1 1 0; border-radius: 0.55rem; padding: 0.4rem 0.75rem; font-size: 0.82rem; font-weight: 700;
            border: 1px solid transparent; color: var(--enroll-navy); background: transparent;
            min-height: 2rem;
        }
        .enroll-billing button.is-active { background: var(--enroll-navy); color: #fff; }
        .enroll-billing button:not(.is-active) { border-color: rgba(11, 42, 143, 0.25); }
        .enroll-stepper { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); position: relative; }
        .enroll-stepper::before {
            content: ''; position: absolute; left: 12%; right: 12%; top: 14px; height: 2px;
            background: #d5dceb; z-index: 0;
        }
        .enroll-step {
            position: relative; z-index: 1; display: flex; flex-direction: column;
            align-items: center; text-align: center; gap: 0.45rem;
        }
        .enroll-step__dot {
            width: 30px; height: 30px; border-radius: 999px; display: inline-flex;
            align-items: center; justify-content: center; font-size: 0.75rem; font-weight: 800;
            background: #e8edf6; color: #94a3b8; border: 2px solid #e8edf6;
        }
        .enroll-step.is-done .enroll-step__dot,
        .enroll-step.is-active .enroll-step__dot {
            background: var(--enroll-navy); border-color: var(--enroll-navy); color: #fff;
        }
        .enroll-step__label { font-size: 0.72rem; font-weight: 600; color: #94a3b8; }
        .enroll-step.is-active .enroll-step__label { color: var(--enroll-navy); font-weight: 800; }
        .enroll-step.is-done .enroll-step__label { color: var(--enroll-navy); }
        .enroll-side-item { display: flex; gap: 0.85rem; align-items: flex-start; }
        .enroll-side-icon {
            width: 2.5rem; height: 2.5rem; border-radius: 0.75rem; display: inline-flex;
            align-items: center; justify-content: center; flex-shrink: 0; font-size: 0.95rem;
        }
        .enroll-side-icon.is-blue { background: rgba(11, 42, 143, 0.1); color: var(--enroll-navy); }
        .enroll-side-icon.is-red { background: rgba(196, 18, 48, 0.1); color: var(--enroll-red); }
        .size-card {
            border: 2px solid #e2e8f0; border-radius: 1.1rem; padding: 1.15rem 1.2rem;
            text-align: left; background: #fff; transition: border-color .15s, background .15s, box-shadow .15s;
        }
        .size-card.is-active {
            border-color: var(--enroll-navy); background: #f5f7ff;
            box-shadow: 0 0 0 3px rgba(11, 42, 143, 0.08);
        }
        .plan-pick-card {
            text-align: left; width: 100%; border: 2px solid #e2e8f0; border-radius: 1.25rem;
            padding: 1.15rem 1.2rem; background: #fff; transition: border-color .15s, box-shadow .15s, background .15s;
            cursor: pointer;
        }
        .plan-pick-card.is-selected {
            border-color: var(--enroll-navy); background: #f5f7ff;
            box-shadow: 0 0 0 3px rgba(11, 42, 143, 0.08);
        }
        .plan-pick-card__check {
            display: inline-flex; align-items: center; justify-content: center;
            width: 1.5rem; height: 1.5rem; border-radius: 0.4rem; border: 2px solid #cbd5e1;
            color: transparent; flex-shrink: 0; font-size: 0.7rem;
        }
        .plan-pick-card.is-selected .plan-pick-card__check {
            border-color: var(--enroll-navy); background: var(--enroll-navy); color: #fff;
        }
        .plan-pick-card__qty {
            margin-top: 0.85rem;
            padding-top: 0.85rem;
            border-top: 1px solid #e2e8f0;
        }
        .plan-price-box {
            display: inline-flex; align-items: stretch; border-radius: 0.75rem; overflow: hidden;
            background: var(--enroll-navy); color: #fff; min-width: 7.5rem;
        }
        .plan-price-box > div { padding: 0.45rem 0.65rem; text-align: center; flex: 1; }
        .plan-price-box > div + div { border-left: 1px solid rgba(255,255,255,0.25); }
        .plan-price-box .lbl { display: block; font-size: 0.58rem; letter-spacing: 0.08em; opacity: 0.8; font-weight: 700; }
        .plan-price-box .amt { display: block; font-size: 0.85rem; font-weight: 800; margin-top: 0.1rem; }
        .plan-code {
            display: inline-flex; border-radius: 0.4rem; background: rgba(196, 18, 48, 0.1);
            color: var(--enroll-red); font-size: 0.68rem; font-weight: 800; padding: 0.2rem 0.45rem;
        }
        .feature-mini {
            border-radius: 1rem; border: 1px solid #e2e8f0; background: #fff; padding: 1rem 1.1rem;
            box-shadow: var(--enroll-card-shadow);
        }
        .tax-bar {
            display: inline-flex; align-items: center; gap: 0.55rem; border-radius: 0.85rem;
            background: #eef3ff; color: var(--enroll-navy); padding: 0.65rem 0.9rem;
            font-size: 0.82rem; font-weight: 600;
        }
        .review-total {
            margin-top: 0.75rem; border-radius: 0.85rem; background: var(--enroll-navy);
            color: #fff; padding: 0.85rem 1rem; display: flex; justify-content: space-between; align-items: center;
        }
        .after-step {
            display: flex; align-items: center; gap: 0.75rem; flex: 1; min-width: 0;
        }
        .enroll-alert-backdrop {
            position: fixed; inset: 0; z-index: 80; display: flex; align-items: center;
            justify-content: center; padding: 1.25rem; background: rgba(15, 23, 42, 0.48);
            backdrop-filter: blur(3px);
        }
        .enroll-alert {
            width: min(100%, 26rem); border-radius: 1.25rem; background: #fff;
            border: 1px solid rgba(215, 222, 234, 0.95);
            box-shadow: 0 28px 60px -28px rgba(11, 42, 143, 0.55); overflow: hidden;
        }
        .enroll-alert__accent { height: 4px; background: linear-gradient(90deg, var(--enroll-red), var(--enroll-navy)); }
        .enroll-alert__body { padding: 1.4rem; }
        .enroll-alert__icon {
            width: 3rem; height: 3rem; border-radius: 999px; display: inline-flex;
            align-items: center; justify-content: center; background: rgba(196, 18, 48, 0.1); color: var(--enroll-red);
        }
        @media (max-width: 640px) {
            .enroll-step__label { font-size: 0.62rem; }
            .enroll-stepper::before { left: 10%; right: 10%; }
        }
    </style>
</head>
<body class="enroll-canvas antialiased">
@include('layouts.partials.hero-site-brand-bar', [
    'portalLabel' => ($initialSegment === 'corporate' ? 'CORPORATE ENROLLMENT' : 'SMALL BUSINESS ENROLLMENT'),
    'homeUrl' => 'https://www.heroclientrescue.com/',
    'showWebsiteLink' => false,
])
<script>document.querySelector('.hero-site-brand-bar')?.classList.add('enroll-brand-bar');</script>

@php
    $mapOrgPlan = function ($p) {
        $isFamily = $p->isOrganizationFamilyPlan();
        $sizes = $isFamily ? $p->organizationFamilySizes() : [];
        $familyOptions = [];
        foreach ($sizes as $size) {
            $familyOptions[] = [
                'size' => $size,
                'label' => $p->familySizeLabel($size),
                'price_yearly' => $p->unitPriceForFamilySize($size, 'yearly'),
                'price_monthly' => $p->unitPriceForFamilySize($size, 'monthly'),
            ];
        }

        return [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'tier' => $p->tier,
            'price' => (float) ($p->price ?? 0),
            'price_monthly' => (float) ($p->price_monthly ?? 0),
            'features' => is_array($p->features) ? array_values($p->features) : [],
            'min_members' => (int) ($p->min_members ?? 0),
            'is_family' => $isFamily,
            'family_options' => $familyOptions,
            'qty_label' => $isFamily ? 'Family packages' : 'Number of employees',
        ];
    };
    $sbPlans = $smallBusinessPlans->map($mapOrgPlan)->values();
    $corpPlans = $corporatePlans->map($mapOrgPlan)->values();
    $taxRate = \App\Support\TcaTax::configuredRate();
@endphp

<svg class="enroll-map" viewBox="0 0 320 280" fill="none" aria-hidden="true">
    <path fill="#0b2a8f" d="M38 92c18-28 48-46 86-52 22-4 44 2 62 14 14 9 28 12 44 8 18-5 34 4 42 20 7 14 4 30-6 42-8 10-8 24 1 34 10 12 8 30-4 40-14 12-34 14-52 8-16-5-34-2-46 10-14 14-36 18-54 10-20-9-28-30-22-50 4-14-2-28-14-36-16-11-22-30-15-48z"/>
</svg>

<div
    class="relative z-10 mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:py-10"
    x-data="orgEnroll({
        segment: @js($initialSegment),
        sbPlans: @js($sbPlans),
        corpPlans: @js($corpPlans),
        taxRate: {{ $taxRate }},
        industries: @js($industries),
    })"
    x-init="$watch('segment', () => syncPortalLabel()); syncPortalLabel()"
>
    {{-- Page heading (changes by step) --}}
    <div class="mb-5 max-w-3xl" x-show="step !== 4" x-cloak>
        <template x-if="step === 1">
            <div>
                <h1 class="font-display text-2xl font-extrabold tracking-tight text-[color:var(--enroll-navy)] sm:text-3xl">Enroll Your Business in HERO Coverage</h1>
                <p class="mt-2 text-sm text-slate-600 sm:text-base">Companies, embassies, NGOs, and organizations can enroll staff online with minimal back-and-forth.</p>
            </div>
        </template>
        <template x-if="step === 2">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[color:var(--enroll-red)]" x-text="segmentLabel().toUpperCase() + ' · HERO CLIENT RESCUE S.A.'"></p>
                <h1 class="font-display mt-2 text-2xl font-extrabold tracking-tight text-[color:var(--enroll-navy)] sm:text-3xl" x-text="segmentLabel() + ' Enrollment'"></h1>
            </div>
        </template>
        <template x-if="step === 3">
            <div>
                <h1 class="font-display text-2xl font-extrabold tracking-tight text-[color:var(--enroll-navy)] sm:text-3xl">Select Coverage Plans</h1>
                <p class="mt-2 text-sm text-slate-600">Select one or more plans and enter how many employees are on each plan. Billing interval is confirmed on the next page.</p>
            </div>
        </template>
    </div>
    <div class="mb-5 max-w-3xl" x-show="step === 4" x-cloak>
        <h1 class="font-display text-2xl font-extrabold tracking-tight text-[color:var(--enroll-navy)] sm:text-3xl">Summary &amp; Payment</h1>
        <p class="mt-2 text-sm text-slate-600">Confirm monthly or annual billing, edit seat counts, change plans if needed, then continue to checkout.</p>
    </div>

    @if(! empty($portalMode))
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">
            <p>Creating this lead from the portal assigns you for commission.</p>
            <a href="{{ route('admin.organization-enrollment-requests.index') }}" class="font-semibold text-[color:var(--enroll-navy)] hover:underline">Back to org enrollment leads</a>
        </div>
    @endif

    {{-- Stepper --}}
    <div class="mb-8 flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-5">
        <span
            class="inline-flex w-fit rounded-full bg-[color:var(--enroll-navy)] px-3 py-1 text-xs font-bold text-white tracking-normal"
            x-text="'Step ' + step + ' of 4'"
        ></span>
        <ol class="enroll-stepper flex-1">
            <template x-for="(label, idx) in ['Company Size','Company Details','Select Plans','Summary & Pay']" :key="idx">
                <li class="enroll-step" :class="{ 'is-active': step === idx + 1, 'is-done': step > idx + 1 }">
                    <span class="enroll-step__dot">
                        <template x-if="step > idx + 1"><i class="fa-solid fa-check text-[0.7rem]"></i></template>
                        <template x-if="step <= idx + 1"><span x-text="idx + 1"></span></template>
                    </span>
                    <span class="enroll-step__label" x-text="label"></span>
                </li>
            </template>
        </ol>
    </div>

    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- novalidate: HTML5 required on hidden steps blocks submit with no visible message --}}
    <form method="POST" action="{{ $formAction ?? route('public.organization-enrollment.store') }}" @submit.prevent="prepareSubmit" novalidate data-no-page-loader x-ref="enrollForm">
        @csrf
        <input type="hidden" name="segment" :value="segment">
        <input type="hidden" name="billing_cycle" :value="billingCycle">
        <input type="hidden" name="employee_count" :value="employeeCount">
        <input type="hidden" name="payment_preference" x-ref="paymentPreferenceInput" :value="paymentPreference">
        <input type="hidden" name="authorized" value="1">
        {{-- Filled in prepareSubmit so plan rows always post (Alpine x-for can miss native submit). --}}
        <div x-ref="planQuantityFields"></div>

        {{-- STEP 1 --}}
        <div x-show="step === 1" x-cloak class="space-y-6">
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_280px]">
                <div class="enroll-card p-6 sm:p-8">
                    <h2 class="enroll-title font-display text-xl font-extrabold">Select Your Company Size</h2>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        <button type="button" class="size-card" :class="{ 'is-active': segment === 'small_business' }"
                                @click="if (segment !== 'small_business') clearPlanSelection(); segment = 'small_business'; if (employeeCount < 25 || employeeCount > 399) employeeCount = 120">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <span class="enroll-side-icon is-blue"><i class="fa-solid fa-building"></i></span>
                                    <div>
                                        <div class="font-display text-lg font-bold text-[color:var(--enroll-navy)]">Small Business</div>
                                        <div class="mt-0.5 text-sm text-slate-500">(25–400 employees)</div>
                                    </div>
                                </div>
                                <span class="mt-1 flex h-5 w-5 items-center justify-center rounded-full border-2"
                                      :class="segment === 'small_business' ? 'border-[color:var(--enroll-navy)] bg-[color:var(--enroll-navy)] text-white' : 'border-slate-300'">
                                    <i class="fa-solid fa-check text-[0.6rem]" x-show="segment === 'small_business'"></i>
                                </span>
                            </div>
                        </button>
                        <button type="button" class="size-card" :class="{ 'is-active': segment === 'corporate' }"
                                @click="if (segment !== 'corporate') clearPlanSelection(); segment = 'corporate'; if (employeeCount < 400) employeeCount = 400">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3">
                                    <span class="enroll-side-icon is-red"><i class="fa-solid fa-city"></i></span>
                                    <div>
                                        <div class="font-display text-lg font-bold text-[color:var(--enroll-navy)]">Corporate</div>
                                        <div class="mt-0.5 text-sm text-slate-500">(400+ employees)</div>
                                    </div>
                                </div>
                                <span class="mt-1 flex h-5 w-5 items-center justify-center rounded-full border-2"
                                      :class="segment === 'corporate' ? 'border-[color:var(--enroll-navy)] bg-[color:var(--enroll-navy)] text-white' : 'border-slate-300'">
                                    <i class="fa-solid fa-check text-[0.6rem]" x-show="segment === 'corporate'"></i>
                                </span>
                            </div>
                        </button>
                    </div>

                    <div class="mt-6 max-w-xs">
                        <label class="enroll-label">Number of Employees <span class="req">*</span></label>
                        <div class="enroll-field">
                            <i class="fa-solid fa-users"></i>
                            <input type="number" min="1" x-model.number="employeeCount" @change="syncSegmentFromCount()" class="enroll-input" value="{{ old('employee_count', 120) }}">
                        </div>
                    </div>

                    <div class="mt-8">
                        <button type="button" @click="if (validateStep1()) step = 2" class="enroll-btn-primary w-full sm:w-auto">
                            Continue to Enrollment <i class="fa-solid fa-arrow-right text-xs"></i>
                        </button>
                    </div>
                </div>

                <aside class="flex flex-col gap-4 lg:self-start">
                    <div class="feature-mini">
                        <span class="enroll-side-icon is-red"><i class="fa-solid fa-bolt"></i></span>
                        <div class="mt-3 font-display text-sm font-bold text-[color:var(--enroll-navy)]">Fast Enrollment</div>
                        <p class="mt-1 text-xs text-slate-600">Submit company details and coverage quantities in minutes.</p>
                    </div>
                    <div class="feature-mini">
                        <span class="enroll-side-icon is-blue"><i class="fa-solid fa-laptop"></i></span>
                        <div class="mt-3 font-display text-sm font-bold text-[color:var(--enroll-navy)]">Portal Creation</div>
                        <p class="mt-1 text-xs text-slate-600">A secure company portal is created with your HR email.</p>
                    </div>
                    <div class="feature-mini">
                        <span class="enroll-side-icon is-red"><i class="fa-solid fa-file-invoice"></i></span>
                        <div class="mt-3 font-display text-sm font-bold text-[color:var(--enroll-navy)]">Invoice-Ready Setup</div>
                        <p class="mt-1 text-xs text-slate-600">Clear pricing with TCA tax before activation.</p>
                    </div>
                </aside>
            </div>
        </div>

        {{-- STEP 2 --}}
        <div x-show="step === 2" x-cloak class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div class="enroll-card p-6 sm:p-8">
                <h2 class="enroll-title font-display text-xl font-extrabold">Tell Us About Your Company</h2>

                <div class="mt-6 grid gap-x-5 gap-y-4 sm:grid-cols-2">
                    {{-- Left column order --}}
                    <div>
                        <label class="enroll-label">Company / Organization Name <span class="req">*</span></label>
                        <div class="enroll-field">
                            <i class="fa-solid fa-building"></i>
                            <input name="company_name" x-model="companyName" value="{{ old('company_name') }}" placeholder="e.g., Global Logistics S.A." class="enroll-input" autocomplete="organization">
                        </div>
                    </div>
                    {{-- Right column order --}}
                    <div>
                        <label class="enroll-label">Industry / Organization Type <span class="req">*</span></label>
                        <div class="enroll-field">
                            <i class="fa-solid fa-briefcase"></i>
                            <select name="industry" x-model="industry" class="enroll-select">
                                <option value="">Select industry…</option>
                                <template x-for="ind in industries" :key="ind">
                                    <option :value="ind" x-text="ind" :selected="industry === ind"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="enroll-label">Point of Contact Full Name <span class="req">*</span></label>
                        <div class="enroll-field">
                            <i class="fa-solid fa-user"></i>
                            <input name="contact_name" x-model="contactName" value="{{ old('contact_name') }}" placeholder="e.g., Marie Dupont" class="enroll-input" autocomplete="name">
                        </div>
                    </div>
                    <div>
                        <label class="enroll-label">Email Address for Portal Setup <span class="req">*</span></label>
                        <div class="enroll-field">
                            <i class="fa-solid fa-envelope"></i>
                            <input type="email" name="contact_email" x-model="contactEmail" value="{{ old('contact_email') }}" placeholder="hr@company.com" class="enroll-input" autocomplete="email">
                        </div>
                        <p class="mt-1 text-xs text-slate-500">This email will be used to create the company portal.</p>
                    </div>

                    <div>
                        <label class="enroll-label">Phone / WhatsApp Number <span class="req">*</span></label>
                        <div class="enroll-field">
                            <i class="fa-solid fa-phone"></i>
                            <input name="contact_phone" x-model="contactPhone" value="{{ old('contact_phone') }}" placeholder="e.g., +509 37 12 3456" class="enroll-input" autocomplete="tel">
                        </div>
                    </div>
                    <div>
                        <label class="enroll-label">Company Address / Location <span class="req">*</span></label>
                        <div class="enroll-field">
                            <i class="fa-solid fa-location-dot"></i>
                            <input name="address" x-model="address" value="{{ old('address') }}" placeholder="e.g., 12 Rue des Miracles, Port-au-Prince" class="enroll-input" autocomplete="street-address">
                        </div>
                    </div>

                    <div>
                        <label class="enroll-label">Number of Employees <span class="req">*</span></label>
                        <div class="enroll-field">
                            <i class="fa-solid fa-users"></i>
                            <input type="number" min="1" x-model.number="employeeCount" @change="syncSegmentFromCount()" class="enroll-input">
                        </div>
                    </div>
                    <div>
                        <span class="enroll-label">Preferred Billing Cycle</span>
                        <div class="enroll-billing">
                            <button type="button" @click="billingCycle = 'monthly'" :class="{ 'is-active': billingCycle === 'monthly' }">Monthly</button>
                            <button type="button" @click="billingCycle = 'yearly'" :class="{ 'is-active': billingCycle === 'yearly' }">Annual</button>
                        </div>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="enroll-label">Notes / Special Requirements</label>
                        <textarea name="notes" rows="3" x-model="notes" class="enroll-textarea" placeholder="Anything we should know before setup…">{{ old('notes') }}</textarea>
                    </div>
                </div>

                <div class="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <button type="button" @click="step = 1" class="enroll-btn-secondary">
                        <i class="fa-solid fa-arrow-left text-xs"></i> Back
                    </button>
                    <button type="button" @click="if (validateStep2()) step = 3" class="enroll-btn-primary sm:min-w-[240px]">
                        Continue to Plan Selection <i class="fa-solid fa-arrow-right text-xs"></i>
                    </button>
                </div>
            </div>

            <aside class="enroll-card p-5 lg:sticky lg:top-24 lg:self-start">
                <h3 class="font-display text-base font-extrabold text-[color:var(--enroll-navy)]">What Happens Next</h3>
                <div class="mt-2 h-0.5 w-12 rounded-full bg-[color:var(--enroll-red)]"></div>
                <div class="mt-5 space-y-4 text-sm text-slate-600">
                    <div class="enroll-side-item">
                        <span class="enroll-side-icon is-blue"><i class="fa-solid fa-laptop"></i></span>
                        <div>
                            <div class="font-bold text-[color:var(--enroll-navy)]">Portal created</div>
                            <p class="mt-0.5 text-xs leading-relaxed">Secure company portal using the email you provide.</p>
                        </div>
                    </div>
                    <div class="enroll-side-item">
                        <span class="enroll-side-icon is-red"><i class="fa-solid fa-layer-group"></i></span>
                        <div>
                            <div class="font-bold text-[color:var(--enroll-navy)]">Choose a plan</div>
                            <p class="mt-0.5 text-xs leading-relaxed">Pick one coverage plan; set seats on the summary.</p>
                        </div>
                    </div>
                    <div class="enroll-side-item">
                        <span class="enroll-side-icon is-blue"><i class="fa-solid fa-credit-card"></i></span>
                        <div>
                            <div class="font-bold text-[color:var(--enroll-navy)]">Pay online</div>
                            <p class="mt-0.5 text-xs leading-relaxed">Confirm totals, then complete secure checkout.</p>
                        </div>
                    </div>
                </div>
            </aside>
        </div>

        {{-- STEP 3: multi-select plans + per-plan employee counts --}}
        <div x-show="step === 3" x-cloak class="space-y-5">
            <div class="enroll-card p-5">
                <h2 class="enroll-title font-display text-xl font-extrabold">Select Coverage Plans</h2>
                <p class="mt-2 text-sm text-slate-600">
                    Select one or more plans for your
                    <span x-text="segmentLabel().toLowerCase()"></span> enrollment, then enter seat quantities.
                    Executive Family of 5 and Family of 6 are separate plans. The Family up to 4 plan is only for families of up to 4. Manager Family plans can include Family of up to 4, Family of 5, and Family of 6.
                    Company size from step 1: <strong x-text="employeeCount"></strong> employees.
                    Seats assigned so far: <strong x-text="assignedSeats()"></strong>.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <template x-for="plan in activePlans()" :key="plan.id">
                    <div
                        class="plan-pick-card"
                        :class="{ 'is-selected': !!selected[plan.id] }"
                        role="checkbox"
                        :aria-checked="!!selected[plan.id]"
                        tabindex="0"
                        @click="togglePlan(plan.id)"
                        @keydown.enter.prevent="togglePlan(plan.id)"
                        @keydown.space.prevent="togglePlan(plan.id)"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0 flex items-start gap-3">
                                <span class="plan-pick-card__check" aria-hidden="true"><i class="fa-solid fa-check"></i></span>
                                <div>
                                    <span class="plan-code" x-text="plan.code"></span>
                                    <div class="font-display mt-2 text-lg font-bold text-[color:var(--enroll-navy)]" x-text="plan.name"></div>
                                </div>
                            </div>
                            <div class="plan-price-box shrink-0">
                                <div>
                                    <span class="lbl">YEARLY</span>
                                    <span class="amt">$<span x-text="Number(plan.price || 0).toFixed(2)"></span></span>
                                </div>
                                <div>
                                    <span class="lbl">MONTHLY</span>
                                    <span class="amt">$<span x-text="Number(plan.price_monthly || 0).toFixed(2)"></span></span>
                                </div>
                            </div>
                        </div>
                        <ul class="mt-3 space-y-1.5 text-sm text-slate-600">
                            <template x-for="(f, fi) in (plan.features || []).slice(0, 4)" :key="fi">
                                <li class="flex gap-2">
                                    <span class="mt-1 text-[0.55rem] text-[color:var(--enroll-navy)]"><i class="fa-solid fa-diamond"></i></span>
                                    <span x-text="f"></span>
                                </li>
                            </template>
                        </ul>
                        <div class="plan-pick-card__qty" x-show="!!selected[plan.id]" x-cloak @click.stop>
                            <template x-if="!plan.is_family">
                                <div>
                                    <label class="enroll-label" :for="'plan-qty-' + plan.id">
                                        Number of employees on this plan <span class="req">*</span>
                                    </label>
                                    <div class="enroll-field max-w-[14rem]">
                                        <i class="fa-solid fa-users"></i>
                                        <input
                                            type="number"
                                            min="1"
                                            :id="'plan-qty-' + plan.id"
                                            class="enroll-input"
                                            :placeholder="plan.qty_label || 'Employees'"
                                            x-model.number="qtys[plan.id]"
                                            @click.stop
                                        >
                                    </div>
                                </div>
                            </template>
                            <template x-if="plan.is_family">
                                <div class="space-y-3">
                                    <div class="enroll-label">Family membership quantities <span class="req">*</span></div>
                                    <p class="text-xs text-slate-500" x-show="(plan.family_options || []).length > 1">Enter how many packages of each family size you need. You can use more than one size.</p>
                                    <p class="text-xs text-slate-500" x-show="(plan.family_options || []).length === 1">Enter how many Family of up to 4 packages you need.</p>
                                    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                                        <table class="min-w-full text-left text-sm">
                                            <thead class="bg-[#f4f6fa] text-[0.68rem] uppercase tracking-wide text-slate-500">
                                                <tr>
                                                    <th class="px-3 py-2">Family membership</th>
                                                    <th class="px-3 py-2">Yearly</th>
                                                    <th class="px-3 py-2">Monthly</th>
                                                    <th class="px-3 py-2">Quantity</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <template x-for="opt in plan.family_options" :key="plan.id + '-' + opt.size">
                                                    <tr class="border-t border-slate-100">
                                                        <td class="px-3 py-2 font-medium text-slate-800" x-text="opt.label"></td>
                                                        <td class="px-3 py-2">$<span x-text="Number(opt.price_yearly || 0).toFixed(2)"></span></td>
                                                        <td class="px-3 py-2">$<span x-text="Number(opt.price_monthly || 0).toFixed(2)"></span></td>
                                                        <td class="px-3 py-2">
                                                            <input
                                                                type="number"
                                                                min="0"
                                                                class="enroll-input !min-h-[2.25rem] !py-1 !pl-3 w-24"
                                                                :id="'plan-family-qty-' + plan.id + '-' + opt.size"
                                                                x-model.number="familyQtys[plan.id][opt.size]"
                                                                @click.stop
                                                            >
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="tax-bar">
                    <i class="fa-solid fa-circle-info"></i>
                    <span>All prices in USD and subject to {{ (int) round($taxRate * 100) }}% TCA tax.</span>
                </div>
                <div class="flex flex-col-reverse gap-3 sm:flex-row">
                    <button type="button" @click="step = 2" class="enroll-btn-secondary"><i class="fa-solid fa-arrow-left text-xs"></i> Back</button>
                    <button type="button" @click="goToSummary()" class="enroll-btn-primary">Continue to Summary <i class="fa-solid fa-arrow-right text-xs"></i></button>
                </div>
            </div>
        </div>

        {{-- STEP 4: editable summary then pay --}}
        <div x-show="step === 4" x-cloak class="space-y-6">
            <div class="enroll-card p-5">
                <h2 class="enroll-title font-display text-xl font-extrabold">Review &amp; Confirm</h2>
                <p class="mt-2 text-sm text-slate-600">Confirm billing interval, edit seat quantities, change plans if needed, then continue to secure payment.</p>
            </div>

            <div class="grid gap-4 lg:grid-cols-3">
                <div class="enroll-card p-5">
                    <h3 class="font-display text-sm font-extrabold text-[color:var(--enroll-navy)]">Company Summary</h3>
                    <div class="mt-2 h-0.5 w-10 rounded-full bg-[color:var(--enroll-red)]"></div>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex gap-3">
                            <span class="enroll-side-icon is-blue !h-9 !w-9"><i class="fa-solid fa-building text-xs"></i></span>
                            <div><div class="text-xs uppercase text-slate-500">Company Name</div><div class="font-semibold text-slate-800" x-text="companyName"></div></div>
                        </div>
                        <div class="flex gap-3">
                            <span class="enroll-side-icon is-blue !h-9 !w-9"><i class="fa-solid fa-users text-xs"></i></span>
                            <div>
                                <div class="text-xs uppercase text-slate-500">Company Size (step 1)</div>
                                <div class="font-semibold text-slate-800"><span x-text="employeeCount"></span> employees</div>
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <span class="enroll-side-icon is-blue !h-9 !w-9"><i class="fa-solid fa-location-dot text-xs"></i></span>
                            <div><div class="text-xs uppercase text-slate-500">Primary Location</div><div class="font-semibold text-slate-800" x-text="address"></div></div>
                        </div>
                        <div class="flex gap-3">
                            <span class="enroll-side-icon is-blue !h-9 !w-9"><i class="fa-solid fa-briefcase text-xs"></i></span>
                            <div><div class="text-xs uppercase text-slate-500">Industry</div><div class="font-semibold text-slate-800" x-text="industry"></div></div>
                        </div>
                    </dl>
                </div>

                <div class="enroll-card p-5 lg:col-span-2 space-y-5">
                    <div>
                        <h3 class="font-display text-sm font-extrabold text-[color:var(--enroll-navy)]">Billing interval</h3>
                        <div class="enroll-billing mt-3 max-w-md">
                            <button type="button" @click="billingCycle = 'monthly'" :class="{ 'is-active': billingCycle === 'monthly' }">Monthly</button>
                            <button type="button" @click="billingCycle = 'yearly'" :class="{ 'is-active': billingCycle === 'yearly' }">Annual</button>
                        </div>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-display text-sm font-extrabold text-[color:var(--enroll-navy)]">Coverage seats</h3>
                            <p class="text-xs text-slate-500">
                                Seats assigned: <strong x-text="assignedSeats()"></strong>
                                / company size <strong x-text="employeeCount"></strong>
                            </p>
                        </div>
                        <p class="mt-1 text-xs text-slate-500" x-show="assignedSeats() !== Number(employeeCount)">
                            Seat total can differ from company size if only some people are covered now.
                        </p>

                        <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200">
                            <table class="min-w-full text-left text-sm">
                                <thead class="bg-[#f4f6fa] text-[0.68rem] uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-3">Plan</th>
                                    <th class="px-3 py-3">Seats</th>
                                    <th class="px-4 py-3">Unit rate</th>
                                    <th class="px-4 py-3">Line</th>
                                    <th class="px-3 py-3"></th>
                                </tr>
                                </thead>
                                <tbody>
                                <template x-for="line in reviewLines()" :key="line.key">
                                    <tr class="border-t border-slate-100">
                                        <td class="px-4 py-3">
                                            <span class="plan-code" x-text="line.code"></span>
                                            <div class="mt-1 text-xs font-medium text-slate-700" x-text="line.name"></div>
                                        </td>
                                        <td class="px-3 py-3">
                                            <template x-if="!line.family_size">
                                                <input
                                                    type="number"
                                                    min="0"
                                                    class="enroll-input !min-h-[2.25rem] !py-1 !pl-3 w-24"
                                                    x-model.number="qtys[line.id]"
                                                >
                                            </template>
                                            <template x-if="line.family_size">
                                                <input
                                                    type="number"
                                                    min="0"
                                                    class="enroll-input !min-h-[2.25rem] !py-1 !pl-3 w-24"
                                                    x-model.number="familyQtys[line.id][line.family_size]"
                                                >
                                            </template>
                                        </td>
                                        <td class="px-4 py-3">$<span x-text="Number(line.unit || 0).toFixed(2)"></span></td>
                                        <td class="px-4 py-3 font-semibold">$<span x-text="Number(line.line || 0).toFixed(2)"></span></td>
                                        <td class="px-3 py-3">
                                            <button type="button" class="text-xs font-semibold text-[color:var(--enroll-navy)]" @click="step = 3">Change</button>
                                        </td>
                                    </tr>
                                </template>
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-3" x-show="unselectedPlans().length">
                            <label class="enroll-label">Add another plan</label>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="plan in unselectedPlans()" :key="'add-'+plan.id">
                                    <button type="button" class="enroll-btn-secondary !py-2 !text-xs" @click="togglePlan(plan.id)">
                                        <span x-text="plan.name"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <button type="button" class="mt-3 text-xs font-semibold text-[color:var(--enroll-navy)]" @click="step = 3">
                            ← Back to plan list
                        </button>
                    </div>

                    <div>
                        <h3 class="font-display text-sm font-extrabold text-[color:var(--enroll-navy)]">Pricing Summary</h3>
                        <div class="mt-2 h-0.5 w-10 rounded-full bg-[color:var(--enroll-red)]"></div>
                        <dl class="mt-4 space-y-2 text-sm text-slate-700">
                            <div class="flex justify-between"><span x-text="billingCycle === 'yearly' ? 'Subtotal (Annual)' : 'Subtotal (Monthly)'"></span><span>$<span x-text="subtotal().toFixed(2)"></span></span></div>
                            <div class="flex justify-between"><span>TCA Tax ({{ (int) round($taxRate * 100) }}%)</span><span>$<span x-text="tax().toFixed(2)"></span></span></div>
                        </dl>
                        <div class="review-total">
                            <span class="text-xs font-semibold uppercase tracking-wide opacity-90" x-text="billingCycle === 'yearly' ? 'Total due (Annual)' : 'Total due (Monthly)'"></span>
                            <span class="font-display text-lg font-extrabold">$<span x-text="total().toFixed(2)"></span></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="enroll-card p-5">
                <h3 class="font-display text-sm font-extrabold text-[color:var(--enroll-navy)]">How would you like to pay?</h3>
                <p class="mt-2 text-sm text-slate-600">Choose online card payment to activate your portal now, or wire/check to submit an inquiry for our team to follow up.</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <button
                        type="button"
                        class="size-card text-left"
                        :class="{ 'is-active': paymentPreference === 'card' }"
                        @click="paymentPreference = 'card'"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-start gap-3">
                                <span class="enroll-side-icon is-red"><i class="fa-solid fa-credit-card"></i></span>
                                <div>
                                    <div class="font-display text-base font-bold text-[color:var(--enroll-navy)]">Pay Now</div>
                                    <p class="mt-1 text-xs leading-relaxed text-slate-600">Pay online by card. Your company portal is created and an HR invite is emailed right away.</p>
                                </div>
                            </div>
                            <span class="mt-1 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2"
                                  :class="paymentPreference === 'card' ? 'border-[color:var(--enroll-navy)] bg-[color:var(--enroll-navy)] text-white' : 'border-slate-300'">
                                <i class="fa-solid fa-check text-[0.6rem]" x-show="paymentPreference === 'card'"></i>
                            </span>
                        </div>
                    </button>
                    <button
                        type="button"
                        class="size-card text-left"
                        :class="{ 'is-active': paymentPreference === 'wire' }"
                        @click="paymentPreference = 'wire'"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-start gap-3">
                                <span class="enroll-side-icon is-blue"><i class="fa-solid fa-building-columns"></i></span>
                                <div>
                                    <div class="font-display text-base font-bold text-[color:var(--enroll-navy)]">Pay via Wire / Check</div>
                                    <p class="mt-1 text-xs leading-relaxed text-slate-600">Submit an organization lead. Our team will follow up by email or phone about wire/check payment.</p>
                                </div>
                            </div>
                            <span class="mt-1 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2"
                                  :class="paymentPreference === 'wire' ? 'border-[color:var(--enroll-navy)] bg-[color:var(--enroll-navy)] text-white' : 'border-slate-300'">
                                <i class="fa-solid fa-check text-[0.6rem]" x-show="paymentPreference === 'wire'"></i>
                            </span>
                        </div>
                    </button>
                </div>
            </div>

            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                <button type="button" @click="step = 3" class="enroll-btn-secondary"><i class="fa-solid fa-arrow-left text-xs"></i> Back to Plans</button>
                <button type="submit" :disabled="submitting" class="enroll-btn-primary">
                    <span x-show="submitting">Submitting…</span>
                    <span x-show="!submitting && paymentPreference === 'wire'">Submit Inquiry <i class="fa-solid fa-arrow-right text-xs"></i></span>
                    <span x-show="!submitting && paymentPreference !== 'wire'">Pay Now <i class="fa-solid fa-arrow-right text-xs"></i></span>
                </button>
            </div>
        </div>
    </form>

    <div
        class="enroll-alert-backdrop"
        x-show="alertOpen"
        x-cloak
        x-transition.opacity.duration.150ms
        @keydown.escape.window="closeAlert()"
        @click.self="closeAlert()"
        role="dialog"
        aria-modal="true"
        aria-labelledby="enroll-alert-title"
    >
        <div class="enroll-alert">
            <div class="enroll-alert__accent"></div>
            <div class="enroll-alert__body">
                <div class="enroll-alert__icon"><i class="fa-solid fa-circle-exclamation"></i></div>
                <h3 id="enroll-alert-title" class="mt-3 font-display text-lg font-extrabold text-[color:var(--enroll-navy)]" x-text="alertTitle"></h3>
                <p class="mt-2 text-sm leading-relaxed text-slate-600" x-text="alertMessage"></p>
                <div class="mt-5 flex justify-end">
                    <button type="button" class="enroll-btn-primary" @click="closeAlert()" x-ref="alertOkBtn">OK</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function orgEnroll(cfg) {
    const qtys = {};
    const familyQtys = {};
    const selected = {};
    const emptyFamilyQtys = (plan) => {
        const row = {};
        (plan.family_options || []).forEach((opt) => { row[opt.size] = 0; });
        return row;
    };
    [...cfg.sbPlans, ...cfg.corpPlans].forEach(p => {
        qtys[p.id] = 0;
        familyQtys[p.id] = emptyFamilyQtys(p);
        selected[p.id] = false;
    });
    return {
        step: {{ old('payment_preference') || old('plan_quantities') ? 4 : (old('company_name') ? 2 : 1) }},
        segment: cfg.segment || 'small_business',
        sbPlans: cfg.sbPlans,
        corpPlans: cfg.corpPlans,
        taxRate: cfg.taxRate || 0.1,
        industries: cfg.industries || [],
        employeeCount: {{ (int) old('employee_count', 120) }},
        companyName: @js(old('company_name', '')),
        industry: @js(old('industry', '')),
        contactName: @js(old('contact_name', '')),
        contactEmail: @js(old('contact_email', '')),
        contactPhone: @js(old('contact_phone', '')),
        address: @js(old('address', '')),
        notes: @js(old('notes', '')),
        billingCycle: 'yearly',
        paymentPreference: @js(old('payment_preference', 'card')),
        qtys,
        familyQtys,
        selected,
        submitting: false,
        alertOpen: false,
        alertTitle: 'Almost there',
        alertMessage: '',
        segmentLabel() {
            return this.segment === 'corporate' ? 'Corporate' : 'Small Business';
        },
        syncPortalLabel() {
            const pill = document.querySelector('.hero-site-brand-bar__portal-pill');
            if (pill) pill.textContent = this.segmentLabel().toUpperCase() + ' ENROLLMENT';
        },
        syncSegmentFromCount() {
            const next = this.employeeCount >= 400 ? 'corporate' : 'small_business';
            if (next !== this.segment) {
                this.clearPlanSelection();
                this.segment = next;
            }
        },
        clearPlanSelection() {
            Object.keys(this.selected).forEach((id) => {
                this.selected[id] = false;
                this.qtys[id] = 0;
                const plan = [...this.sbPlans, ...this.corpPlans].find(p => Number(p.id) === Number(id));
                this.familyQtys[id] = plan ? emptyFamilyQtys(plan) : {};
            });
        },
        activePlans() { return this.segment === 'corporate' ? this.corpPlans : this.sbPlans; },
        selectedPlans() {
            return this.activePlans().filter(p => !!this.selected[p.id]);
        },
        unselectedPlans() {
            return this.activePlans().filter(p => !this.selected[p.id]);
        },
        planSeatCount(plan) {
            if (plan.is_family) {
                return (plan.family_options || []).reduce((sum, opt) => {
                    return sum + Number(this.familyQtys[plan.id]?.[opt.size] || 0);
                }, 0);
            }
            return Number(this.qtys[plan.id] || 0);
        },
        familyOptionPrice(plan, opt) {
            return this.billingCycle === 'monthly'
                ? Number(opt.price_monthly || 0)
                : Number(opt.price_yearly || 0);
        },
        togglePlan(planId) {
            const plan = this.activePlans().find(p => Number(p.id) === Number(planId));
            if (this.selected[planId]) {
                this.selected[planId] = false;
                this.qtys[planId] = 0;
                if (plan) this.familyQtys[planId] = emptyFamilyQtys(plan);
                return;
            }
            this.selected[planId] = true;
            if (plan?.is_family) {
                if (!this.familyQtys[planId]) this.familyQtys[planId] = emptyFamilyQtys(plan);
                const firstSize = plan.family_options?.[0]?.size;
                if (firstSize && this.planSeatCount(plan) < 1) {
                    this.familyQtys[planId][firstSize] = 1;
                }
                this.$nextTick(() => {
                    const input = document.getElementById('plan-family-qty-' + planId + '-' + firstSize);
                    input?.focus();
                    input?.select?.();
                });
                return;
            }
            if (!Number(this.qtys[planId] || 0)) {
                this.qtys[planId] = 1;
            }
            this.$nextTick(() => {
                const input = document.getElementById('plan-qty-' + planId);
                input?.focus();
                input?.select?.();
            });
        },
        goToSummary() {
            if (!this.validateStep3()) return;
            this.step = 4;
        },
        unitPrice(plan) {
            if (this.billingCycle === 'monthly') return Number(plan.price_monthly || plan.price || 0);
            return Number(plan.price || ((plan.price_monthly || 0) * 12) || 0);
        },
        selectedPlanPayload() {
            const rows = [];
            this.selectedPlans().forEach((p) => {
                if (p.is_family) {
                    (p.family_options || []).forEach((opt) => {
                        const qty = Number(this.familyQtys[p.id]?.[opt.size] || 0);
                        if (qty > 0) {
                            rows.push({ plan_id: p.id, qty, family_size: opt.size });
                        }
                    });
                    return;
                }
                const qty = Number(this.qtys[p.id] || 0);
                if (qty > 0) {
                    rows.push({ plan_id: p.id, qty });
                }
            });
            return rows;
        },
        reviewLines() {
            const lines = [];
            this.selectedPlans().forEach((p) => {
                if (p.is_family) {
                    (p.family_options || []).forEach((opt) => {
                        const qty = Number(this.familyQtys[p.id]?.[opt.size] || 0);
                        if (qty < 1) return;
                        const unit = this.familyOptionPrice(p, opt);
                        lines.push({
                            key: p.id + '-' + opt.size,
                            id: p.id,
                            code: p.code,
                            name: p.name + ' — ' + opt.label,
                            family_size: opt.size,
                            qty,
                            unit,
                            line: unit * qty,
                        });
                    });
                    return;
                }
                const qty = Number(this.qtys[p.id] || 0);
                if (qty < 1) return;
                const unit = this.unitPrice(p);
                lines.push({
                    key: String(p.id),
                    id: p.id,
                    code: p.code,
                    name: p.name,
                    family_size: null,
                    qty,
                    unit,
                    line: unit * qty,
                });
            });
            return lines;
        },
        assignedSeats() {
            return this.selectedPlans().reduce((sum, p) => sum + this.planSeatCount(p), 0);
        },
        subtotal() { return this.reviewLines().reduce((s, l) => s + l.line, 0); },
        tax() { return this.subtotal() * this.taxRate; },
        total() { return this.subtotal() + this.tax(); },
        showAlert(message, title = 'Almost there') {
            this.alertTitle = title;
            this.alertMessage = message;
            this.alertOpen = true;
            this.$nextTick(() => this.$refs.alertOkBtn?.focus());
        },
        closeAlert() { this.alertOpen = false; },
        validateStep1() {
            if (!this.employeeCount || this.employeeCount < 1) {
                this.showAlert('Please enter the number of employees.', 'Missing company size');
                return false;
            }
            this.syncSegmentFromCount();
            return true;
        },
        validateStep2() {
            if (!this.companyName || !this.industry || !this.contactName || !this.contactEmail || !this.contactPhone || !this.address || !this.employeeCount) {
                this.showAlert('Please complete all required company fields marked with * before continuing.', 'Missing company details');
                return false;
            }
            this.syncSegmentFromCount();
            return true;
        },
        validateStep3() {
            if (this.selectedPlans().length < 1) {
                this.showAlert('Select at least one coverage plan to continue.', 'Choose plans');
                return false;
            }
            const missingQty = this.selectedPlans().some(p => this.planSeatCount(p) < 1);
            if (missingQty) {
                this.showAlert('Enter seat quantities for each selected plan (for Family plans, use Family of 4/5/6).', 'Seat counts required');
                return false;
            }
            return true;
        },
        validateStep4() {
            if (this.selectedPlanPayload().length < 1) {
                this.showAlert('Enter a seat quantity greater than zero for each selected plan.', 'Missing seat quantity');
                return false;
            }
            return true;
        },
        syncFieldsFromDom() {
            const form = this.$refs.enrollForm;
            if (!form) return;
            const val = (name) => (form.querySelector(`[name="${name}"]`)?.value || '').trim();
            this.companyName = val('company_name') || this.companyName;
            this.industry = val('industry') || this.industry;
            this.contactName = val('contact_name') || this.contactName;
            this.contactEmail = val('contact_email') || this.contactEmail;
            this.contactPhone = val('contact_phone') || this.contactPhone;
            this.address = val('address') || this.address;
            this.notes = val('notes') || this.notes;
            if (this.$refs.paymentPreferenceInput) {
                this.$refs.paymentPreferenceInput.value = this.paymentPreference;
            }
        },
        prepareSubmit() {
            if (this.submitting) {
                return;
            }
            this.syncFieldsFromDom();
            if (!this.paymentPreference) {
                this.showAlert('Choose Pay Now or Pay via Wire / Check to continue.', 'Payment method required');
                return;
            }
            if (!this.validateStep2() || !this.validateStep3() || !this.validateStep4()) {
                return;
            }

            const payload = this.selectedPlanPayload();
            const holder = this.$refs.planQuantityFields;
            holder.innerHTML = '';
            payload.forEach((row, i) => {
                const planInput = document.createElement('input');
                planInput.type = 'hidden';
                planInput.name = `plan_quantities[${i}][plan_id]`;
                planInput.value = String(row.plan_id);
                holder.appendChild(planInput);

                const qtyInput = document.createElement('input');
                qtyInput.type = 'hidden';
                qtyInput.name = `plan_quantities[${i}][qty]`;
                qtyInput.value = String(row.qty);
                holder.appendChild(qtyInput);

                if (row.family_size) {
                    const sizeInput = document.createElement('input');
                    sizeInput.type = 'hidden';
                    sizeInput.name = `plan_quantities[${i}][family_size]`;
                    sizeInput.value = String(row.family_size);
                    holder.appendChild(sizeInput);
                }
            });

            // Ensure Alpine-bound values are written into the form before native submit.
            const form = this.$refs.enrollForm;
            if (form) {
                const set = (name, value) => {
                    const el = form.querySelector(`[name="${name}"]`);
                    if (el) el.value = value ?? '';
                };
                set('segment', this.segment);
                set('billing_cycle', this.billingCycle);
                set('employee_count', String(this.employeeCount || ''));
                set('payment_preference', this.paymentPreference);
                set('company_name', this.companyName);
                set('industry', this.industry);
                set('contact_name', this.contactName);
                set('contact_email', this.contactEmail);
                set('contact_phone', this.contactPhone);
                set('address', this.address);
                set('notes', this.notes);
            }

            this.submitting = true;
            form.submit();
        },
    };
}
</script>
</body>
</html>
