<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#141d35">

    <link rel="icon" sizes="192x192" href="{{ asset('brand/hero-logo.png') }}" type="image/png"/>
    <link rel="shortcut icon" href="{{ asset('brand/hero-logo.png') }}" type="image/png"/>
    <link rel="apple-touch-icon" href="{{ asset('brand/hero-logo.png') }}" type="image/png"/>

    <title>Payment Successful | HERO Client Rescue</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=montserrat:400,500,600,700,800" rel="stylesheet"/>

    <style>
        :root {
            --hero-navy: #141d35;
            --hero-red: #ca0600;
            --hero-gold: #dec328;
            --hero-muted: #5b657a;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            font-family: Montserrat, ui-sans-serif, system-ui, sans-serif;
            color: var(--hero-navy);
            background:
                radial-gradient(ellipse 80% 50% at 10% -10%, rgba(222, 195, 40, 0.18), transparent 55%),
                radial-gradient(ellipse 60% 40% at 100% 0%, rgba(202, 6, 0, 0.12), transparent 50%),
                linear-gradient(180deg, #f7f5f0 0%, #ebe6db 100%);
        }
        .sr-only {
            position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
            overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0;
        }
        .brand-bar {
            background: linear-gradient(180deg, #1e2a45 0%, #141d35 100%);
            box-shadow: 0 8px 28px -12px rgba(10, 15, 28, 0.55);
        }
        .brand-bar__strip {
            height: 3px;
            background: linear-gradient(90deg, var(--hero-red) 0%, var(--hero-red) 38%, var(--hero-gold) 38%, var(--hero-gold) 100%);
        }
        .brand-bar__inner {
            max-width: 720px;
            margin: 0 auto;
            padding: 0.85rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .brand-bar__logo {
            display: inline-flex; align-items: center; gap: 0.75rem;
            text-decoration: none; color: #fff;
        }
        .brand-bar__logo img { width: 40px; height: 40px; object-fit: contain; filter: brightness(1.08); }
        .brand-bar__title {
            display: inline-flex; align-items: baseline; gap: 0.35rem;
            font-size: 1.05rem; font-weight: 700; letter-spacing: 0.02em;
        }
        .brand-bar__title-hero { text-transform: uppercase; letter-spacing: 0.05em; }
        .brand-bar__title-rest { font-weight: 600; color: rgba(255,255,255,0.9); }
        .brand-bar__nav a {
            color: rgba(255,255,255,0.85); text-decoration: none;
            font-size: 0.85rem; font-weight: 600;
            padding: 0.45rem 0.75rem; border-radius: 0.5rem;
        }
        .brand-bar__nav a:hover { background: rgba(255,255,255,0.1); color: #fff; }

        .wrap {
            max-width: 560px;
            margin: 0 auto;
            padding: 2.5rem 1.25rem 3rem;
        }
        .card {
            background: #fff;
            border: 1px solid rgba(20, 29, 53, 0.08);
            border-radius: 1rem;
            padding: 2rem 1.5rem;
            text-align: center;
            box-shadow: 0 18px 40px -28px rgba(20, 29, 53, 0.45);
        }
        .icon {
            width: 4rem; height: 4rem; margin: 0 auto 1rem;
            border-radius: 999px;
            display: grid; place-items: center;
            background: rgba(222, 195, 40, 0.18);
            color: var(--hero-navy);
        }
        .icon svg { width: 2.1rem; height: 2.1rem; }
        h1 {
            margin: 0 0 0.65rem;
            font-size: 1.65rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }
        p {
            margin: 0 0 0.85rem;
            color: var(--hero-muted);
            line-height: 1.55;
            font-size: 0.95rem;
        }
        .actions {
            margin-top: 1.5rem;
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            justify-content: center;
        }
        .btn {
            display: inline-flex; align-items: center; justify-content: center;
            padding: 0.8rem 1.2rem;
            border-radius: 0.55rem;
            font-weight: 700; font-size: 0.88rem;
            text-decoration: none;
            letter-spacing: 0.02em;
        }
        .btn-primary {
            background: linear-gradient(180deg, #1e2a45 0%, #141d35 100%);
            color: #fff;
        }
        .btn-secondary {
            background: #fff;
            color: var(--hero-navy);
            border: 1px solid rgba(20, 29, 53, 0.18);
        }
        .btn-primary:hover { filter: brightness(1.06); }
        .btn-secondary:hover { background: #f7f8fa; }
        .support {
            margin-top: 1.25rem;
            font-size: 0.85rem;
        }
        .support a { color: var(--hero-navy); font-weight: 650; }
        .support a:hover { color: var(--hero-red); }

        @media (max-width: 560px) {
            .brand-bar__title-rest { display: none; }
            .brand-bar__nav { display: none; }
        }
    </style>
</head>
<body>
<header class="brand-bar">
    <div class="brand-bar__strip" aria-hidden="true"></div>
    <div class="brand-bar__inner">
        <a class="brand-bar__logo" href="https://www.heroclientrescue.com/" target="_blank" rel="noopener noreferrer">
            <img src="{{ asset('brand/hero-logo.png') }}" alt="" width="40" height="40">
            <span class="brand-bar__title">
                <span class="brand-bar__title-hero">HERO</span>
                <span class="brand-bar__title-rest">Client Rescue</span>
            </span>
            <span class="sr-only">HERO Client Rescue</span>
        </a>
        <nav class="brand-bar__nav" aria-label="Site links">
            <a href="https://www.heroclientrescue.com/" target="_blank" rel="noopener noreferrer">Main website</a>
        </nav>
    </div>
</header>

<main class="wrap">
    <div class="card">
        <div class="icon" aria-hidden="true">
            <svg fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9.25"></circle>
                <path d="M8.5 12.25l2.35 2.35L15.7 9.7" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
        </div>
        <h1>Payment Successful! Complete Your Membership Enrollment Now.</h1>
        <p>Thank you. Your payment was received. Coverage is <strong>not</strong> active yet.</p>
        <p>Check your email for portal credentials, then complete the enrollment form. Your mandatory 5-day (120-hour) waiting period starts only after enrollment is submitted.</p>
        <div class="actions">
            <a class="btn btn-primary" href="https://membership.heroclientrescue.com/" target="_blank" rel="noopener noreferrer">Open membership portal</a>
            <a class="btn btn-secondary" href="https://www.heroclientrescue.com/" target="_blank" rel="noopener noreferrer">Back to website</a>
        </div>
        <p class="support">Questions? Email <a href="mailto:support@heroclientrescue.com">support@heroclientrescue.com</a></p>
    </div>
</main>
</body>
</html>
