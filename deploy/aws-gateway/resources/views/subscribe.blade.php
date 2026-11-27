<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#141d35">

    <link rel="icon" sizes="192x192" href="{{ asset('brand/hero-logo.png') }}" type="image/png"/>
    <link rel="shortcut icon" href="{{ asset('brand/hero-logo.png') }}" type="image/png"/>
    <link rel="apple-touch-icon" href="{{ asset('brand/hero-logo.png') }}" type="image/png"/>

    <title>Secure Checkout | HERO Client Rescue</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=montserrat:400,500,600,700,800" rel="stylesheet"/>

    <style>
        :root {
            --hero-navy: #141d35;
            --hero-navy-deep: #0a0f1c;
            --hero-navy-mid: #1e2a45;
            --hero-red: #ca0600;
            --hero-gold: #dec328;
            --hero-ink: #141d35;
            --hero-muted: #5b657a;
            --hero-line: rgba(20, 29, 53, 0.12);
            --hero-surface: #ffffff;
            --hero-canvas: #f4f1ea;
        }

        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            font-family: Montserrat, ui-sans-serif, system-ui, sans-serif;
            color: var(--hero-ink);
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
            position: sticky; top: 0; z-index: 40;
            background: linear-gradient(180deg, var(--hero-navy-mid) 0%, var(--hero-navy) 100%);
            box-shadow: 0 8px 28px -12px rgba(10, 15, 28, 0.55);
        }
        .brand-bar__strip {
            height: 3px;
            background: linear-gradient(90deg, var(--hero-red) 0%, var(--hero-red) 38%, var(--hero-gold) 38%, var(--hero-gold) 100%);
        }
        .brand-bar__inner {
            max-width: 1100px;
            margin: 0 auto;
            padding: 0.85rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .brand-bar__logo {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            text-decoration: none;
            color: #fff;
            min-width: 0;
        }
        .brand-bar__logo img {
            width: 40px; height: 40px; object-fit: contain;
            filter: brightness(1.08);
        }
        .brand-bar__title {
            display: inline-flex; align-items: baseline; gap: 0.35rem;
            font-size: 1.05rem; font-weight: 700; letter-spacing: 0.02em; white-space: nowrap;
        }
        .brand-bar__title-hero { text-transform: uppercase; letter-spacing: 0.05em; }
        .brand-bar__title-rest { font-weight: 600; color: rgba(255,255,255,0.9); }
        .brand-bar__pill {
            display: inline-flex; align-items: center; gap: 0.45rem;
            padding: 0.4rem 0.85rem;
            border-radius: 999px;
            font-size: 0.68rem; font-weight: 700; letter-spacing: 0.14em; text-transform: uppercase;
            color: rgba(255,255,255,0.92);
            background: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.14);
        }
        .brand-bar__pill::before {
            content: ''; width: 7px; height: 7px; border-radius: 999px;
            background: var(--hero-gold);
            box-shadow: 0 0 8px rgba(222, 195, 40, 0.7);
        }
        .brand-bar__nav a {
            color: rgba(255,255,255,0.85);
            text-decoration: none;
            font-size: 0.85rem; font-weight: 600;
            padding: 0.45rem 0.75rem; border-radius: 0.5rem;
        }
        .brand-bar__nav a:hover { background: rgba(255,255,255,0.1); color: #fff; }

        .page {
            max-width: 1100px;
            margin: 0 auto;
            padding: 1.75rem 1.25rem 3rem;
        }

        .hero-intro {
            margin-bottom: 1.5rem;
        }
        .hero-intro h1 {
            margin: 0;
            font-size: clamp(1.65rem, 3vw, 2.15rem);
            font-weight: 800;
            letter-spacing: -0.02em;
            color: var(--hero-navy);
        }
        .hero-intro p {
            margin: 0.65rem 0 0;
            max-width: 40rem;
            color: var(--hero-muted);
            font-size: 0.95rem;
            line-height: 1.55;
        }

        .layout {
            display: grid;
            gap: 1.25rem;
        }
        @media (min-width: 960px) {
            .layout {
                grid-template-columns: minmax(0, 1.55fr) minmax(280px, 0.9fr);
                align-items: start;
                gap: 1.5rem;
            }
        }

        .panel {
            background: var(--hero-surface);
            border: 1px solid rgba(20, 29, 53, 0.08);
            border-radius: 1rem;
            box-shadow: 0 18px 40px -28px rgba(20, 29, 53, 0.45);
        }
        .panel--form { padding: 1.35rem 1.35rem 1.5rem; }
        @media (min-width: 640px) {
            .panel--form { padding: 1.6rem 1.75rem 1.85rem; }
        }

        .section-label {
            margin: 0 0 0.85rem;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: var(--hero-navy);
        }
        .section-label span {
            display: inline-block;
            padding-bottom: 0.35rem;
            border-bottom: 2px solid var(--hero-gold);
        }

        .errors {
            list-style: none;
            margin: 0 0 1rem;
            padding: 0.85rem 1rem;
            border-radius: 0.65rem;
            background: #fff1f0;
            border: 1px solid rgba(202, 6, 0, 0.25);
            color: var(--hero-red);
            font-size: 0.875rem;
        }
        .errors li + li { margin-top: 0.25rem; }

        .grid { display: grid; gap: 0.85rem; }
        .grid-2 { display: grid; gap: 0.85rem; }
        @media (min-width: 560px) {
            .grid-2 { grid-template-columns: 1fr 1fr; }
        }

        .field input {
            width: 100%;
            padding: 0.9rem 1rem;
            border-radius: 0.55rem;
            border: 1px solid #d9dde5;
            background: #f7f8fa;
            color: var(--hero-ink);
            font: inherit;
            font-size: 0.9rem;
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
        }
        .field input::placeholder { color: #8b93a5; }
        .field input:focus {
            border-color: var(--hero-navy);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(20, 29, 53, 0.12);
        }

        .card-fields { margin-top: 0.35rem; }
        #ccnumber, #ccexp, #cvv { min-height: 3.1rem; }

        .pay-btn {
            margin-top: 1.15rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 11rem;
            padding: 0.95rem 1.5rem;
            border: 0;
            border-radius: 0.55rem;
            background: linear-gradient(180deg, #1e2a45 0%, #141d35 100%);
            color: #fff;
            font: inherit;
            font-size: 0.95rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            cursor: pointer;
            box-shadow: 0 10px 24px -14px rgba(20, 29, 53, 0.85);
            transition: transform .12s ease, box-shadow .12s ease, filter .12s ease;
        }
        .pay-btn:hover {
            filter: brightness(1.06);
            transform: translateY(-1px);
            box-shadow: 0 14px 28px -14px rgba(20, 29, 53, 0.9);
        }
        .pay-btn:focus-visible {
            outline: 2px solid var(--hero-gold);
            outline-offset: 3px;
        }

        .secure-note {
            margin: 0.85rem 0 0;
            font-size: 0.78rem;
            color: var(--hero-muted);
        }

        .summary {
            padding: 0;
            overflow: hidden;
            background: linear-gradient(165deg, #1e2a45 0%, #141d35 70%, #0a0f1c 100%);
            color: #fff;
            border: 1px solid rgba(255,255,255,0.08);
        }
        .summary__head {
            padding: 1.25rem 1.35rem 1rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .summary__eyebrow {
            margin: 0 0 0.4rem;
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: var(--hero-gold);
        }
        .summary__head h2 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 700;
        }
        .summary__body {
            padding: 1.15rem 1.35rem 1.4rem;
        }
        .summary ul {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
            gap: 0.85rem;
        }
        .summary li {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            font-size: 0.9rem;
            color: rgba(255,255,255,0.78);
        }
        .summary li span:last-child {
            color: #fff;
            font-weight: 650;
            white-space: nowrap;
        }
        .summary .total {
            margin-top: 0.35rem;
            padding-top: 0.95rem;
            border-top: 1px solid rgba(255,255,255,0.14);
            font-size: 1.05rem;
            font-weight: 800;
            color: #fff;
        }
        .summary .total span:last-child { color: var(--hero-gold); }

        .cards-accepted {
            margin-top: 1.1rem;
            padding-top: 1rem;
            border-top: 1px solid rgba(255,255,255,0.1);
            font-size: 0.75rem;
            line-height: 1.45;
            color: rgba(255,255,255,0.62);
        }

        .page-footer {
            margin-top: 1.75rem;
            text-align: center;
            font-size: 0.8rem;
            color: var(--hero-muted);
        }
        .page-footer a {
            color: var(--hero-navy);
            font-weight: 600;
            text-decoration: none;
        }
        .page-footer a:hover { color: var(--hero-red); }

        @media (max-width: 720px) {
            .brand-bar__nav { display: none; }
            .brand-bar__title-rest { display: none; }
        }
    </style>

    <script
            src="https://usapayments.transactiongateway.com/token/Collect.js"
            data-tokenization-key="{{ config('app.usa_payment_tokenization_key') }}"
            data-payment-selector="#paybtn"
            data-variant="inline"
            data-style-sniffer="false"
            data-google-font="Montserrat:500"
            data-validation-callback="(function (field, valid, message) {console.log(field + ': ' + valid + ' -- ' + message)})"
            data-custom-css='{
                "padding-left": "1rem",
                "padding-right": "1rem",
                "padding-top": "0.9rem",
                "padding-bottom": "0.9rem",
                "background-color": "#f7f8fa",
                "color": "#141d35",
                "width": "100%",
                "font-size": "0.9rem",
                "border-width": "1px",
                "border-color": "#d9dde5",
                "border-style": "solid",
                "border-radius": "0.55rem",
                "outline": "0",
                "font-family": "Montserrat, sans-serif"
                }'
            data-invalid-css='{
                "background-color":"#fff1f0",
                "padding-left": "1rem",
                "padding-right": "1rem",
                "padding-top": "0.9rem",
                "padding-bottom": "0.9rem",
                "color": "#141d35",
                "width": "100%",
                "font-size": "0.9rem",
                "border-width": "1px",
                "border-color": "#ca0600",
                "border-style": "solid",
                "border-radius": "0.55rem",
                "outline": "0",
                "font-family": "Montserrat, sans-serif"
                }'
            data-valid-css='{
                "background-color":"#f3faf3",
                "padding-left": "1rem",
                "padding-right": "1rem",
                "padding-top": "0.9rem",
                "padding-bottom": "0.9rem",
                "color": "#141d35",
                "width": "100%",
                "font-size": "0.9rem",
                "border-width": "1px",
                "border-color": "#8ecf8e",
                "border-style": "solid",
                "border-radius": "0.55rem",
                "outline": "0",
                "font-family": "Montserrat, sans-serif"
                }'
            data-placeholder-css='{
                "outline": "0",
                "color": "#8b93a5"
            }'
            data-focus-css='{
                "padding-left": "1rem",
                "padding-right": "1rem",
                "padding-top": "0.9rem",
                "padding-bottom": "0.9rem",
                "background-color": "#ffffff",
                "color": "#141d35",
                "width": "100%",
                "font-size": "0.9rem",
                "border-width": "1px",
                "border-color": "#141d35",
                "border-style": "solid",
                "border-radius": "0.55rem",
                "outline": "0",
                "box-shadow": "0 0 0 3px rgba(20, 29, 53, 0.12)",
                "font-family": "Montserrat, sans-serif"
            }'
            data-timeout-duration="10000"
            data-timeout-callback="(function() {console.log('Timeout reached')})"
            data-fields-available-callback="(function() {console.log('Collect.js has added fields to the form')})"
            data-field-cvv-display='required'
            data-field-ccnumber-selector='#ccnumber'
            data-field-ccnumber-title='Card Number'
            data-field-ccnumber-placeholder='Card Number'
            data-field-ccnumber-enable-card-brand-previews='true'
            data-field-ccexp-selector='#ccexp'
            data-field-ccexp-title='Expiration Date'
            data-field-ccexp-placeholder='00 / 00'
            data-field-cvv-selector='#cvv'
            data-field-cvv-title='CVV'
            data-field-cvv-placeholder='***'
            data-currency="USD"
            data-country="US"
    ></script>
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
        <span class="brand-bar__pill">Secure checkout</span>
        <nav class="brand-bar__nav" aria-label="Site links">
            <a href="https://www.heroclientrescue.com/" target="_blank" rel="noopener noreferrer">Main website</a>
        </nav>
    </div>
</header>

<main class="page">
    <div class="hero-intro">
        <h1>Complete your membership payment</h1>
        <p>Enter your billing details below. Your card is processed securely — HERO never stores full card numbers on this page.</p>
    </div>

    <div class="layout">
        <section class="panel panel--form" aria-label="Payment form">
            @if ($errors->any())
                <ul class="errors">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif

            <form action="/subscribe/{{ $plan->plan_id }}" method="POST">
                @csrf

                <p class="section-label"><span>Billing details</span></p>
                <div class="grid">
                    <div class="grid-2">
                        <div class="field">
                            <input type="text" placeholder="First Name" name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" required>
                        </div>
                        <div class="field">
                            <input type="text" placeholder="Last Name" name="last_name" value="{{ old('last_name') }}" autocomplete="family-name" required>
                        </div>
                    </div>
                    <div class="field">
                        <input type="email" placeholder="Email Address" name="email" value="{{ old('email') }}" autocomplete="email" required>
                    </div>
                    <div class="field">
                        <input type="text" placeholder="Phone Number" name="phone" value="{{ old('phone') }}" autocomplete="tel">
                    </div>
                    <div class="grid-2">
                        <div class="field">
                            <input type="text" placeholder="Country" name="country" value="{{ old('country') }}" autocomplete="country-name">
                        </div>
                        <div class="field">
                            <input type="text" placeholder="State" name="state" value="{{ old('state') }}" autocomplete="address-level1">
                        </div>
                    </div>
                    <div class="grid-2">
                        <div class="field">
                            <input type="text" placeholder="City" name="city" value="{{ old('city') }}" autocomplete="address-level2">
                        </div>
                        <div class="field">
                            <input type="text" placeholder="Zip Code" name="zip_code" value="{{ old('zip_code') }}" autocomplete="postal-code">
                        </div>
                    </div>
                    <div class="field">
                        <input type="text" placeholder="Street" name="street" value="{{ old('street') }}" autocomplete="street-address">
                    </div>
                </div>

                <p class="section-label" style="margin-top: 1.35rem;"><span>Card details</span></p>
                <div class="grid card-fields">
                    <input type="hidden" name="amount" value="{{ $plan->plan_amount }}">
                    <div id="ccnumber"></div>
                    <div class="grid-2">
                        <div id="ccexp"></div>
                        <div id="cvv"></div>
                    </div>
                </div>

                <button type="button" id="paybtn" class="pay-btn">Pay now</button>
                <p class="secure-note">Encrypted card tokenization via USA Payments. Supported cards: Visa, Mastercard, Discover, Amex, Diners Club, JCB, Maestro.</p>
            </form>
        </section>

        <aside class="panel summary" aria-label="Order summary">
            <div class="summary__head">
                <p class="summary__eyebrow">Order summary</p>
                <h2>Your plan</h2>
            </div>
            <div class="summary__body">
                <ul>
                    <li>
                        <span>{{ $plan->plan_name }}</span>
                        <span>${{ number_format((float) $plan->plan_amount, 2) }}</span>
                    </li>
                    <li>
                        <span>Tax (10%)</span>
                        <span>${{ number_format((float) $plan->plan_amount * 0.10, 2) }}</span>
                    </li>
                    <li class="total">
                        <span>Total due</span>
                        <span>${{ number_format((float) $plan->plan_amount * 1.10, 2) }}</span>
                    </li>
                </ul>
                <p class="cards-accepted">After payment you’ll receive email instructions to finish membership registration in the HERO portal.</p>
            </div>
        </aside>
    </div>

    <p class="page-footer">
        © {{ date('Y') }} HERO Client Rescue S.A. ·
        <a href="https://www.heroclientrescue.com/" target="_blank" rel="noopener noreferrer">heroclientrescue.com</a>
    </p>
</main>
</body>
</html>
