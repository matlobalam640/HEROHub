@php
    $homeUrl = $homeUrl ?? config('heroportal.membership_subscribe_url', 'https://www.heroclientrescue.com/');
    $portalLabel = $portalLabel ?? 'Membership Portal';
    $showWebsiteLink = $showWebsiteLink ?? true;
@endphp
<style>
    .hero-site-brand-bar__title {
        display: inline-flex;
        min-width: 0;
        align-items: baseline;
        gap: 0.375rem;
        font-family: Montserrat, Inter, ui-sans-serif, system-ui, sans-serif;
        font-size: 0.95rem;
        font-weight: 700;
        line-height: 1;
        letter-spacing: 0.02em;
        color: #fff;
        white-space: nowrap;
    }
    .hero-site-brand-bar__title-hero {
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .hero-site-brand-bar__title-rest {
        font-weight: 600;
        color: rgba(255, 255, 255, 0.92);
    }
    @media (min-width: 640px) {
        .hero-site-brand-bar__title { font-size: 1.125rem; }
    }
</style>
<header class="hero-site-brand-bar">
    <div class="hero-site-brand-bar__strip" aria-hidden="true"></div>
    <div class="hero-site-brand-bar__inner relative">
        <a href="{{ $homeUrl }}" class="hero-site-brand-bar__logo" @if(str_starts_with($homeUrl, 'http')) target="_blank" rel="noopener noreferrer" @endif>
            <img
                src="{{ asset('brand/hero-logo.png') }}"
                alt=""
                class="h-9 w-9 shrink-0 object-contain brightness-110 sm:h-10 sm:w-10"
                width="40"
                height="40"
                loading="eager"
                decoding="async"
            >
            <span class="hero-site-brand-bar__title">
                <span class="hero-site-brand-bar__title-hero">HERO</span>
                <span class="hero-site-brand-bar__title-rest">Client Rescue</span>
            </span>
            <span class="sr-only">HERO Client Rescue</span>
        </a>

        <div class="hero-site-brand-bar__center">
            <span class="hero-site-brand-bar__portal-pill">{{ $portalLabel }}</span>
        </div>

        @if($showWebsiteLink)
            <nav class="hero-site-brand-bar__nav" aria-label="External links">
                <a href="https://www.heroclientrescue.com/" target="_blank" rel="noopener noreferrer">
                    Main website
                </a>
                <a href="https://www.heroclientrescue.com/" target="_blank" rel="noopener noreferrer" class="hidden sm:inline-flex">
                    Become a member
                </a>
            </nav>
        @endif
    </div>
</header>
