{{-- Light sidebar polish — complements app.css portal sidebar rules --}}

<style id="hero-portal-sidebar-styles">
    /* Reserve sidebar space before Alpine initializes (avoids content under fixed sidebar). */
    @media (min-width: 1024px) {
        .hero-portal-shell {
            padding-left: 18rem; /* w-72 */
        }

        .portal-sidebar--desktop {
            width: 18rem;
        }

        html.portal-sidebar-collapsed .hero-portal-shell {
            padding-left: 5.5rem; /* 88px */
        }

        html.portal-sidebar-collapsed .portal-sidebar--desktop {
            width: 5.5rem;
        }
    }

    .portal-sidebar {
        box-shadow: 1px 0 0 rgba(20, 29, 53, 0.08);
    }

    .portal-sidebar .sidebar-brand img {
        filter: none;
    }

    .dashboard-card-header,
    .hero-panel-header {
        border-bottom: 1px solid rgba(20, 29, 53, 0.08);
        background: linear-gradient(180deg, #ffffff 0%, #f8f9fb 100%);
        box-shadow: inset 0 -2px 0 var(--hero-gold-500);
    }

    .dashboard-card-header__title {
        color: var(--hero-primary);
    }

    .dashboard-card-header__sub,
    .hero-panel-header .text-xs {
        color: rgba(20, 29, 53, 0.62);
    }

    /* Titles in panel headers — do not force navy onto CTA buttons (navy-on-navy = invisible). */
    .hero-panel-header .text-sm:not(button):not(a.bg-hero-primary):not(.hero-btn-primary),
    .hero-panel-header .font-semibold:not(button):not(a.bg-hero-primary):not(.hero-btn-primary),
    .hero-panel-header .text-slate-800:not(button),
    .hero-panel-header .text-slate-900:not(button) {
        color: var(--hero-primary) !important;
    }

    .hero-panel-header button.bg-hero-primary,
    .hero-panel-header button.hero-btn-primary,
    .hero-panel-header a.bg-hero-primary,
    .hero-panel-header a.hero-btn-primary {
        color: #ffffff !important;
    }
</style>

