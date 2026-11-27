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
            --enroll-red-deep: #a10e28;
            --enroll-muted: #64748b;
            --enroll-border: #d7deea;
            --enroll-input: #f4f6fa;
            --enroll-card-shadow: 0 18px 40px -24px rgba(11, 42, 143, 0.35);
        }
        body {
            font-family: "Open Sans", ui-sans-serif, system-ui, sans-serif;
            color: #0f172a;
        }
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
            position: absolute;
            top: 4.5rem;
            right: -2rem;
            width: min(42vw, 420px);
            opacity: 0.09;
            pointer-events: none;
            z-index: 0;
        }
        .enroll-brand-bar.hero-site-brand-bar {
            background: linear-gradient(135deg, #9e0f28 0%, var(--enroll-red) 42%, #d91838 100%);
            box-shadow: 0 8px 28px -12px rgba(161, 14, 40, 0.55);
        }
        .enroll-brand-bar .hero-site-brand-bar__strip {
            background: linear-gradient(90deg, rgba(255,255,255,0.35), rgba(255,255,255,0.05) 40%, transparent);
            height: 2px;
        }
        .enroll-brand-bar .hero-site-brand-bar__portal-pill {
            background: transparent;
            border: 0;
            box-shadow: none;
            color: rgba(255,255,255,0.88);
            letter-spacing: 0.16em;
            font-size: 0.72rem;
            padding: 0;
            border-radius: 0;
        }
        .enroll-brand-bar .hero-site-brand-bar__portal-pill::before { display: none; }
        .enroll-brand-bar .hero-site-brand-bar__center {
            position: static;
            transform: none;
            display: flex;
            margin-left: 0.75rem;
        }
        .enroll-card {
            background: #fff;
            border: 1px solid rgba(215, 222, 234, 0.9);
            border-radius: 1.25rem;
            box-shadow: var(--enroll-card-shadow);
        }
        .enroll-title {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            color: var(--enroll-navy);
        }
        .enroll-title::before {
            content: '';
            width: 4px;
            align-self: stretch;
            min-height: 1.6rem;
            border-radius: 999px;
            background: var(--enroll-red);
        }
        .enroll-label {
            display: block;
            margin-bottom: 0.45rem;
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--enroll-navy);
        }
        .enroll-label .req { color: var(--enroll-red); }
        .enroll-field {
            position: relative;
        }
        .enroll-field > i {
            position: absolute;
            left: 0.95rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.9rem;
            pointer-events: none;
        }
        .enroll-input,
        .enroll-select,
        .enroll-textarea {
            width: 100%;
            border: 1px solid var(--enroll-border);
            background: var(--enroll-input);
            border-radius: 0.85rem;
            padding: 0.78rem 0.95rem 0.78rem 2.55rem;
            font-size: 0.9rem;
            color: #0f172a;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.65);
            transition: border-color .15s, box-shadow .15s, background .15s;
        }
        .enroll-textarea { padding-left: 0.95rem; min-height: 6rem; resize: vertical; }
        .enroll-input:focus,
        .enroll-select:focus,
        .enroll-textarea:focus {
            outline: none;
            background: #fff;
            border-color: rgba(11, 42, 143, 0.45);
            box-shadow: 0 0 0 3px rgba(11, 42, 143, 0.12);
        }
        .enroll-btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.55rem;
            border-radius: 0.85rem;
            background: var(--enroll-navy);
            color: #fff;
            font-weight: 700;
            font-size: 0.92rem;
            padding: 0.85rem 1.25rem;
            transition: background .15s, transform .15s;
        }
        .enroll-btn-primary:hover { background: var(--enroll-navy-deep); }
        .enroll-btn-primary:disabled { opacity: 0.55; cursor: not-allowed; }
        .enroll-btn-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            border-radius: 0.85rem;
            border: 1.5px solid var(--enroll-navy);
            color: var(--enroll-navy);
            background: #fff;
            font-weight: 700;
            font-size: 0.92rem;
            padding: 0.8rem 1.15rem;
        }
        .enroll-btn-secondary:hover { background: #f5f7ff; }
        .enroll-billing {
            display: inline-flex;
            gap: 0.4rem;
            padding: 0.3rem;
            border: 1px solid var(--enroll-border);
            border-radius: 0.85rem;
            background: #fff;
        }
        .enroll-billing button {
            border-radius: 0.65rem;
            padding: 0.55rem 1rem;
            font-size: 0.85rem;
            font-weight: 700;
            border: 1px solid transparent;
            color: var(--enroll-navy);
            background: transparent;
        }
        .enroll-billing button.is-active {
            background: var(--enroll-navy);
            color: #fff;
        }
        .enroll-billing button:not(.is-active) {
            border-color: rgba(11, 42, 143, 0.25);
        }
        .enroll-stepper {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0;
            position: relative;
        }
        .enroll-stepper::before {
            content: '';
            position: absolute;
            left: 12%;
            right: 12%;
            top: 14px;
            height: 2px;
            background: #d5dceb;
            z-index: 0;
        }
        .enroll-step {
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 0.45rem;
        }
        .enroll-step__dot {
            width: 30px;
            height: 30px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            font-weight: 800;
            background: #e8edf6;
            color: #94a3b8;
            border: 2px solid #e8edf6;
        }
        .enroll-step.is-done .enroll-step__dot,
        .enroll-step.is-active .enroll-step__dot {
            background: var(--enroll-navy);
            border-color: var(--enroll-navy);
            color: #fff;
        }
        .enroll-step__label {
            font-size: 0.72rem;
            font-weight: 600;
            color: #94a3b8;
            letter-spacing: 0.01em;
        }
        .enroll-step.is-active .enroll-step__label {
            color: var(--enroll-navy);
            font-weight: 800;
        }
        .enroll-step.is-done .enroll-step__label { color: var(--enroll-navy); }
        .enroll-side-item {
            display: flex;
            gap: 0.85rem;
            align-items: flex-start;
        }
        .enroll-side-icon {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 0.75rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 0.95rem;
        }
        .enroll-side-icon.is-blue { background: rgba(11, 42, 143, 0.1); color: var(--enroll-navy); }
        .enroll-side-icon.is-red { background: rgba(196, 18, 48, 0.1); color: var(--enroll-red); }
        .plan-card input[type=number]::-webkit-outer-spin-button,
        .plan-card input[type=number]::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        .enroll-alert-backdrop {
            position: fixed;
            inset: 0;
            z-index: 80;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.25rem;
            background: rgba(15, 23, 42, 0.48);
            backdrop-filter: blur(3px);
        }
        .enroll-alert {
            width: min(100%, 26rem);
            border-radius: 1.25rem;
            background: #fff;
            border: 1px solid rgba(215, 222, 234, 0.95);
            box-shadow: 0 28px 60px -28px rgba(11, 42, 143, 0.55);
            overflow: hidden;
            animation: enrollAlertIn .18s ease-out;
        }
        @keyframes enrollAlertIn {
            from { opacity: 0; transform: translateY(8px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .enroll-alert__accent {
            height: 4px;
            background: linear-gradient(90deg, var(--enroll-red), var(--enroll-navy));
        }
        .enroll-alert__body { padding: 1.4rem 1.4rem 1.25rem; }
        .enroll-alert__icon {
            width: 3rem;
            height: 3rem;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(196, 18, 48, 0.1);
            color: var(--enroll-red);
            font-size: 1.1rem;
        }
        .enroll-alert__title {
            margin-top: 0.95rem;
            font-family: Montserrat, ui-sans-serif, system-ui, sans-serif;
            font-size: 1.05rem;
            font-weight: 800;
            color: var(--enroll-navy);
        }
        .enroll-alert__message {
            margin-top: 0.45rem;
            font-size: 0.92rem;
            line-height: 1.5;
            color: #475569;
        }
        .enroll-alert__actions {
            display: flex;
            justify-content: flex-end;
            gap: 0.6rem;
            margin-top: 1.25rem;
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
<script>
    document.querySelector('.hero-site-brand-bar')?.classList.add('enroll-brand-bar');
</script>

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
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[color:var(--enroll-red)]" x-text="segmentLabel().toUpperCase() + ' · HERO CLIENT RESCUE S.A.'"></p>
            <h1 class="font-display mt-2 text-2xl font-extrabold tracking-tight text-[color:var(--enroll-navy)] sm:text-3xl" x-text="segmentLabel() + ' Enrollment'"></h1>
        </div>
        <div class="rounded-full bg-white/80 px-3 py-1 text-xs font-bold text-[color:var(--enroll-navy)] ring-1 ring-[color:var(--enroll-border)]">
            Step <span x-text="step"></span> of 4
        </div>
    </div>

    {{-- Stepper --}}
    <ol class="enroll-stepper mb-8">
        <template x-for="(label, idx) in ['Company Size','Company Details','Select Plan','Review & Submit']" :key="idx">
            <li class="enroll-step" :class="{ 'is-active': step === idx + 1, 'is-done': step > idx + 1 }">
                <span class="enroll-step__dot">
                    <template x-if="step > idx + 1"><i class="fa-solid fa-check text-[0.7rem]"></i></template>
                    <template x-if="step <= idx + 1"><span x-text="idx + 1"></span></template>
                </span>
                <span class="enroll-step__label" x-text="label"></span>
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
        <input type="hidden" name="employee_count" :value="employeeCount">
        <input type="hidden" name="authorized" value="1" x-ref="authorizedInput" disabled>
        <template x-for="(row, i) in selectedPlanPayload()" :key="row.plan_id">
            <div>
                <input type="hidden" :name="'plan_quantities['+i+'][plan_id]'" :value="row.plan_id">
                <input type="hidden" :name="'plan_quantities['+i+'][qty]'" :value="row.qty">
            </div>
        </template>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div class="space-y-6">
                {{-- Step 1 --}}
                <div x-show="step === 1" x-cloak class="enroll-card p-6 sm:p-8">
                    <h2 class="enroll-title font-display text-xl font-extrabold">Select Your Company Size</h2>
                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        <button type="button" @click="segment = 'small_business'; if (employeeCount < 25 || employeeCount > 399) employeeCount = 25"
                                class="rounded-2xl border-2 p-5 text-left transition"
                                :class="segment === 'small_business' ? 'border-[color:var(--enroll-navy)] bg-[#f5f7ff]' : 'border-slate-200 hover:border-slate-300'">
                            <div class="flex items-center justify-between">
                                <span class="font-display text-lg font-bold text-[color:var(--enroll-navy)]">Small Business</span>
                                <span class="flex h-5 w-5 items-center justify-center rounded-full border-2" :class="segment === 'small_business' ? 'border-[color:var(--enroll-navy)] bg-[color:var(--enroll-navy)] text-white' : 'border-slate-300'">
                                    <i class="fa-solid fa-check text-[0.6rem]" x-show="segment === 'small_business'"></i>
                                </span>
                            </div>
                            <p class="mt-2 text-sm text-slate-600">25–399 employees</p>
                        </button>
                        <button type="button" @click="segment = 'corporate'; if (employeeCount < 400) employeeCount = 400"
                                class="rounded-2xl border-2 p-5 text-left transition"
                                :class="segment === 'corporate' ? 'border-[color:var(--enroll-navy)] bg-[#f5f7ff]' : 'border-slate-200 hover:border-slate-300'">
                            <div class="flex items-center justify-between">
                                <span class="font-display text-lg font-bold text-[color:var(--enroll-navy)]">Corporate</span>
                                <span class="flex h-5 w-5 items-center justify-center rounded-full border-2" :class="segment === 'corporate' ? 'border-[color:var(--enroll-navy)] bg-[color:var(--enroll-navy)] text-white' : 'border-slate-300'">
                                    <i class="fa-solid fa-check text-[0.6rem]" x-show="segment === 'corporate'"></i>
                                </span>
                            </div>
                            <p class="mt-2 text-sm text-slate-600">400+ employees</p>
                        </button>
                    </div>
                    <div class="mt-8 flex justify-end">
                        <button type="button" @click="step = 2" class="enroll-btn-primary">
                            Continue to Enrollment <i class="fa-solid fa-arrow-right text-xs"></i>
                        </button>
                    </div>
                </div>

                {{-- Step 2 --}}
                <div x-show="step === 2" x-cloak class="enroll-card p-6 sm:p-8">
                    <h2 class="enroll-title font-display text-xl font-extrabold">Tell Us About Your Company</h2>

                    <div class="mt-6 grid gap-x-5 gap-y-4 sm:grid-cols-2">
                        <div>
                            <label class="enroll-label">Company / Organization Name <span class="req">*</span></label>
                            <div class="enroll-field">
                                <i class="fa-solid fa-building"></i>
                                <input name="company_name" required x-model="companyName" value="{{ old('company_name') }}" placeholder="e.g., Global Logistics S.A." class="enroll-input">
                            </div>
                        </div>
                        <div>
                            <label class="enroll-label">Industry / Organization Type <span class="req">*</span></label>
                            <div class="enroll-field">
                                <i class="fa-solid fa-briefcase"></i>
                                <select name="industry" required x-model="industry" class="enroll-select">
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
                                <input name="contact_name" required x-model="contactName" value="{{ old('contact_name') }}" placeholder="e.g., Marie Dupont" class="enroll-input">
                            </div>
                        </div>
                        <div>
                            <label class="enroll-label">Email Address for Portal Setup <span class="req">*</span></label>
                            <div class="enroll-field">
                                <i class="fa-solid fa-envelope"></i>
                                <input type="email" name="contact_email" required x-model="contactEmail" value="{{ old('contact_email') }}" placeholder="hr@company.com" class="enroll-input">
                            </div>
                            <p class="mt-1 text-xs text-slate-500">This email will be used to create the company portal.</p>
                        </div>

                        <div>
                            <label class="enroll-label">Phone / WhatsApp Number <span class="req">*</span></label>
                            <div class="enroll-field">
                                <i class="fa-solid fa-phone"></i>
                                <input name="contact_phone" required x-model="contactPhone" value="{{ old('contact_phone') }}" placeholder="e.g., +509 37 12 3456" class="enroll-input">
                            </div>
                        </div>
                        <div>
                            <label class="enroll-label">Company Address / Location <span class="req">*</span></label>
                            <div class="enroll-field">
                                <i class="fa-solid fa-location-dot"></i>
                                <input name="address" required x-model="address" value="{{ old('address') }}" placeholder="e.g., 12 Rue des Miracles, Port-au-Prince" class="enroll-input">
                            </div>
                        </div>

                        <div>
                            <label class="enroll-label">Position / Title <span class="req">*</span></label>
                            <div class="enroll-field">
                                <i class="fa-solid fa-id-badge"></i>
                                <input name="contact_position" required x-model="contactPosition" value="{{ old('contact_position') }}" placeholder="e.g., HR Manager" class="enroll-input">
                            </div>
                        </div>
                        <div>
                            <label class="enroll-label">Number of Employees <span class="req">*</span></label>
                            <div class="enroll-field">
                                <i class="fa-solid fa-users"></i>
                                <input type="number" min="1" x-model.number="employeeCount" @change="syncSegmentFromCount()" class="enroll-input" value="{{ old('employee_count', 25) }}">
                            </div>
                        </div>

                        <div>
                            <span class="enroll-label">Preferred Billing Cycle</span>
                            <div class="enroll-billing">
                                <button type="button" @click="billingCycle = 'monthly'" :class="{ 'is-active': billingCycle === 'monthly' }">Monthly</button>
                                <button type="button" @click="billingCycle = 'yearly'" :class="{ 'is-active': billingCycle === 'yearly' }">Yearly</button>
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

                {{-- Step 3 --}}
                <div x-show="step === 3" x-cloak class="space-y-4">
                    <div class="enroll-card p-6 sm:p-8">
                        <h2 class="enroll-title font-display text-xl font-extrabold">Select Coverage Plans & Enter Quantities</h2>
                        <p class="mt-3 text-sm text-slate-600">Choose one or more plans and enter headcount for each.</p>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <template x-for="plan in activePlans()" :key="plan.id">
                            <div class="plan-card enroll-card p-5">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <div class="text-xs font-bold uppercase tracking-wide text-[color:var(--enroll-red)]" x-text="plan.code"></div>
                                        <div class="font-display mt-1 text-lg font-bold text-[color:var(--enroll-navy)]" x-text="plan.name"></div>
                                    </div>
                                    <div class="text-right">
                                        <div class="font-display text-lg font-bold text-[color:var(--enroll-navy)]">
                                            $<span x-text="unitPrice(plan).toFixed(2)"></span>
                                        </div>
                                        <div class="text-xs text-slate-500" x-text="billingCycle === 'yearly' ? 'Yearly' : 'Monthly'"></div>
                                    </div>
                                </div>
                                <ul class="mt-3 space-y-1 text-sm text-slate-600">
                                    <template x-for="(f, fi) in (plan.features || []).slice(0, 3)" :key="fi">
                                        <li class="flex gap-2"><span class="text-[color:var(--enroll-navy)]">•</span><span x-text="f"></span></li>
                                    </template>
                                </ul>
                                <label class="enroll-label mt-4">Quantity</label>
                                <div class="enroll-field">
                                    <i class="fa-solid fa-hashtag"></i>
                                    <input type="number" min="0" x-model.number="qtys[plan.id]" class="enroll-input">
                                </div>
                                <p class="mt-1 text-xs text-slate-400" x-show="plan.min_members > 0" x-text="'Minimum ' + plan.min_members + ' when selected'"></p>
                            </div>
                        </template>
                    </div>
                    <p class="text-xs text-slate-500">All prices in USD and subject to {{ (int) round($taxRate * 100) }}% TCA tax.</p>
                    <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                        <button type="button" @click="step = 2" class="enroll-btn-secondary"><i class="fa-solid fa-arrow-left text-xs"></i> Back</button>
                        <button type="button" @click="if (validateStep3()) step = 4" class="enroll-btn-primary">Review Enrollment <i class="fa-solid fa-arrow-right text-xs"></i></button>
                    </div>
                </div>

                {{-- Step 4 --}}
                <div x-show="step === 4" x-cloak class="enroll-card p-6 sm:p-8">
                    <h2 class="enroll-title font-display text-xl font-extrabold">Review Your Enrollment Request</h2>
                    <p class="mt-3 text-sm text-slate-600">Confirm details, then continue to secure payment to activate your company portal.</p>

                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        <div class="rounded-xl border border-slate-100 bg-[#f7f8fb] p-4 text-sm">
                            <div class="font-semibold text-[color:var(--enroll-navy)]">Company Summary</div>
                            <dl class="mt-3 space-y-2 text-slate-700">
                                <div><dt class="text-xs uppercase text-slate-500">Company</dt><dd x-text="companyName"></dd></div>
                                <div><dt class="text-xs uppercase text-slate-500">Contact</dt><dd><span x-text="contactName"></span> · <span x-text="contactPosition"></span></dd></div>
                                <div><dt class="text-xs uppercase text-slate-500">Size</dt><dd><span x-text="employeeCount"></span> employees · <span x-text="segmentLabel()"></span></dd></div>
                                <div><dt class="text-xs uppercase text-slate-500">Location</dt><dd x-text="address"></dd></div>
                            </dl>
                        </div>
                        <div class="rounded-xl border border-slate-100 bg-[#f7f8fb] p-4 text-sm">
                            <div class="font-semibold text-[color:var(--enroll-navy)]">Pricing Summary</div>
                            <dl class="mt-3 space-y-2 text-slate-700">
                                <div class="flex justify-between"><span>Subtotal</span><span>$<span x-text="subtotal().toFixed(2)"></span></span></div>
                                <div class="flex justify-between"><span>TCA Tax ({{ (int) round($taxRate * 100) }}%)</span><span>$<span x-text="tax().toFixed(2)"></span></span></div>
                                <div class="flex justify-between border-t border-slate-200 pt-2 font-bold text-[color:var(--enroll-navy)]"><span>Estimated Total</span><span>$<span x-text="total().toFixed(2)"></span></span></div>
                            </dl>
                        </div>
                    </div>

                    <div class="mt-4 overflow-hidden rounded-xl border border-slate-200">
                        <table class="min-w-full text-left text-sm">
                            <thead class="bg-[#f4f6fa] text-xs uppercase text-slate-500">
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
                        <input type="checkbox" x-model="authorized" class="mt-1 rounded border-slate-300 text-[color:var(--enroll-navy)] focus:ring-[color:var(--enroll-navy)]">
                        <span>I authorize HERO Client Rescue S.A. to contact <strong x-text="companyName || 'this organization'"></strong> regarding this enrollment and to create a company portal using the provided email.</span>
                    </label>

                    <div class="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                        <button type="button" @click="step = 3" class="enroll-btn-secondary"><i class="fa-solid fa-arrow-left text-xs"></i> Back to Plans</button>
                        <button type="submit" :disabled="!authorized || submitting" class="enroll-btn-primary">
                            Continue to Payment <i class="fa-solid fa-arrow-right text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>

            <aside class="space-y-4 lg:sticky lg:top-24 lg:self-start">
                <div class="enroll-card p-5">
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
                                <div class="font-bold text-[color:var(--enroll-navy)]">Plans reviewed</div>
                                <p class="mt-0.5 text-xs leading-relaxed">HERO confirms coverage quantities with your team.</p>
                            </div>
                        </div>
                        <div class="enroll-side-item">
                            <span class="enroll-side-icon is-blue"><i class="fa-solid fa-file-invoice"></i></span>
                            <div>
                                <div class="font-bold text-[color:var(--enroll-navy)]">Invoice issued</div>
                                <p class="mt-0.5 text-xs leading-relaxed">Clear enrollment-based invoice for activation.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </form>

    {{-- Themed alert modal (replaces browser alert) --}}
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
        <div class="enroll-alert" x-transition.scale.duration.150ms>
            <div class="enroll-alert__accent"></div>
            <div class="enroll-alert__body">
                <div class="enroll-alert__icon" aria-hidden="true">
                    <i class="fa-solid fa-circle-exclamation"></i>
                </div>
                <h3 id="enroll-alert-title" class="enroll-alert__title" x-text="alertTitle"></h3>
                <p class="enroll-alert__message" x-text="alertMessage"></p>
                <div class="enroll-alert__actions">
                    <button type="button" class="enroll-btn-primary" @click="closeAlert()" x-ref="alertOkBtn">
                        OK
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function orgEnroll(cfg) {
    const qtys = {};
    [...cfg.sbPlans, ...cfg.corpPlans].forEach(p => { qtys[p.id] = 0; });
    return {
        step: {{ old('company_name') ? 2 : 1 }},
        segment: cfg.segment || 'small_business',
        sbPlans: cfg.sbPlans,
        corpPlans: cfg.corpPlans,
        taxRate: cfg.taxRate || 0.1,
        industries: cfg.industries || [],
        employeeCount: {{ (int) old('employee_count', 25) }},
        companyName: @js(old('company_name', '')),
        industry: @js(old('industry', '')),
        contactName: @js(old('contact_name', '')),
        contactPosition: @js(old('contact_position', '')),
        contactEmail: @js(old('contact_email', '')),
        contactPhone: @js(old('contact_phone', '')),
        address: @js(old('address', '')),
        notes: @js(old('notes', '')),
        billingCycle: 'yearly',
        qtys,
        authorized: false,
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
            if (this.employeeCount >= 400) this.segment = 'corporate';
            else this.segment = 'small_business';
        },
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
        showAlert(message, title = 'Almost there') {
            this.alertTitle = title;
            this.alertMessage = message;
            this.alertOpen = true;
            this.$nextTick(() => this.$refs.alertOkBtn?.focus());
        },
        closeAlert() {
            this.alertOpen = false;
        },
        validateStep2() {
            if (!this.companyName || !this.industry || !this.contactName || !this.contactPosition || !this.contactEmail || !this.contactPhone || !this.address || !this.employeeCount) {
                this.showAlert('Please complete all required company fields marked with * before continuing.', 'Missing company details');
                return false;
            }
            this.syncSegmentFromCount();
            return true;
        },
        validateStep3() {
            if (this.selectedPlanPayload().length === 0) {
                this.showAlert('Select at least one plan and enter a quantity greater than zero.', 'No plans selected');
                return false;
            }
            return true;
        },
        prepareSubmit(e) {
            if (!this.authorized) {
                e.preventDefault();
                this.showAlert('Please authorize HERO to contact your organization before submitting.', 'Authorization required');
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
