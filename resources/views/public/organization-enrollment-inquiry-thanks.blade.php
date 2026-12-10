<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Thank You | HERO Organization Enrollment</title>
    @include('layouts.partials.favicon')
    <link href="https://fonts.bunny.net/css?family=montserrat:600,700,800|open-sans:400,500,600&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root { --enroll-navy: #0b2a8f; --enroll-red: #c41230; }
        .enroll-brand-bar.hero-site-brand-bar {
            background: linear-gradient(135deg, #9e0f28 0%, var(--enroll-red) 42%, #d91838 100%);
        }
        .enroll-brand-bar .hero-site-brand-bar__portal-pill::before { display: none; }
        .enroll-brand-bar .hero-site-brand-bar__portal-pill {
            background: transparent; border: 0; box-shadow: none; letter-spacing: 0.16em;
        }
    </style>
</head>
<body class="bg-[#f7f8fb] text-slate-900 antialiased" style="font-family:'Open Sans',ui-sans-serif,system-ui,sans-serif">
@include('layouts.partials.hero-site-brand-bar', [
    'portalLabel' => strtoupper($request->segmentLabel()).' ENROLLMENT',
    'homeUrl' => 'https://www.heroclientrescue.com/',
    'showWebsiteLink' => false,
])
<script>document.querySelector('.hero-site-brand-bar')?.classList.add('enroll-brand-bar');</script>
<main class="mx-auto max-w-2xl px-4 py-16 text-center">
    <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-[0_18px_40px_-24px_rgba(11,42,143,0.35)]">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-[rgba(11,42,143,0.1)] text-[color:var(--enroll-navy)]">
            <i class="fa-solid fa-handshake text-xl" aria-hidden="true"></i>
        </div>
        <h1 class="mt-4 font-[Montserrat] text-2xl font-extrabold tracking-tight text-[color:var(--enroll-navy)]">Thank you for your inquiry</h1>
        <p class="mt-3 text-sm leading-relaxed text-slate-600">
            We received your wire / check enrollment request for
            <strong>{{ $request->company_name }}</strong>.
            We will get back to you via email or phone call.
        </p>
        <p class="mt-4 rounded-xl bg-[#f4f6fa] px-4 py-3 font-mono text-sm text-slate-800">
            Reference: {{ $request->reference }}
        </p>
        <p class="mt-4 text-sm text-slate-600">
            A HERO team member will follow up with
            <strong>{{ $request->contact_name }}</strong>
            at <strong>{{ $request->contact_email }}</strong>
            @if ($request->contact_phone)
                or <strong>{{ $request->contact_phone }}</strong>
            @endif
            about next steps.
        </p>
        <a href="https://www.heroclientrescue.com/" class="mt-8 inline-flex rounded-xl bg-[color:var(--enroll-navy)] px-5 py-3 text-sm font-bold text-white hover:opacity-95">
            Return to website
        </a>
    </div>
</main>
</body>
</html>
