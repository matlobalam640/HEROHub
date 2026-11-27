<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Request Received | HERO Organization Enrollment</title>
    @include('layouts.partials.favicon')
    <link href="https://fonts.bunny.net/css?family=montserrat:600,700,800|open-sans:400,500,600&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
@include('layouts.partials.hero-site-brand-bar', [
    'portalLabel' => 'Organization Enrollment',
    'homeUrl' => 'https://www.heroclientrescue.com/',
])
<main class="mx-auto max-w-2xl px-4 py-16 text-center">
    <div class="rounded-2xl border border-emerald-200 bg-white p-8 shadow-sm">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
            <i class="fa-solid fa-check text-xl" aria-hidden="true"></i>
        </div>
        <h1 class="mt-4 font-[Montserrat] text-2xl font-bold tracking-tight">Enrollment request received</h1>
        <p class="mt-3 text-sm text-slate-600">
            Thanks, <strong>{{ $request->contact_name }}</strong>. We received the request for
            <strong>{{ $request->company_name }}</strong> ({{ $request->segmentLabel() }}).
        </p>
        <p class="mt-4 rounded-xl bg-slate-50 px-4 py-3 font-mono text-sm text-slate-800">
            Reference: {{ $request->reference }}
        </p>
        <p class="mt-4 text-sm text-slate-600">
            A HERO team member will review your coverage selections and follow up at
            <strong>{{ $request->contact_email }}</strong> about portal setup and invoicing.
        </p>
        <a href="https://www.heroclientrescue.com/" class="mt-8 inline-flex rounded-xl bg-[color:var(--hero-primary)] px-5 py-3 text-sm font-semibold text-white hover:opacity-95">
            Return to website
        </a>
    </div>
</main>
</body>
</html>
