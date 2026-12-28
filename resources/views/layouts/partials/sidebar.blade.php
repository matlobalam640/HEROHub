@php
    $mobile = $mobile ?? false;
    $isCustomer = auth()->check() && auth()->user()->hasRole('customer');
    $isBusinessNav = auth()->check() && \App\Providers\RouteServiceProvider::isBusinessPortalPrimary(auth()->user());
    $isPartnerNav = auth()->check() && \App\Providers\RouteServiceProvider::isPartnerPortalPrimary(auth()->user());
    $hasPersonalMembership = auth()->check()
        && \App\Models\Membership::query()->where('account_user_id', auth()->id())->exists();
    // Business/HR logins only see "My membership" when they personally have a plan.
    // Pure customers keep the membership menu even while awaiting first coverage.
    $showMyMembershipNav = auth()->check() && (
        $hasPersonalMembership
        || (
            auth()->user()->hasRole('customer')
            && ! $isBusinessNav
        )
    );
    $allowsFamilyDependentsNav = false;
    if ($showMyMembershipNav && auth()->check()) {
        $sidebarMembership = \App\Models\Membership::query()
            ->with('plan')
            ->where('account_user_id', auth()->id())
            ->orderByDesc('id')
            ->first();
        $allowsFamilyDependentsNav = $sidebarMembership?->plan?->allowsFamilyDependents() ?? false;
    }
    $sidebarHomeUrl = route('dashboard');
    if (auth()->check() && \App\Providers\RouteServiceProvider::isCustomerPortalOnly(auth()->user())) {
        $sidebarHomeUrl = route('customer.membership');
    } elseif ($isBusinessNav) {
        $sidebarHomeUrl = route('business.portal');
    } elseif ($isPartnerNav) {
        $sidebarHomeUrl = route('partner.portal');
    }
    $portalPage = request()->routeIs('portal.coming-soon') ? request()->route('page') : null;
    $planFormFrom = request()->routeIs('admin.plans.create')
        ? (is_string(request()->query('from')) && in_array(request()->query('from'), ['retail', 'small-business', 'corporate'], true)
            ? request()->query('from')
            : 'retail')
        : null;
    $portalPlansRetail = request()->routeIs('portal.plans.retail') || $planFormFrom === 'retail';
    $portalPlansSmallBusiness = request()->routeIs('portal.plans.small-business') || $planFormFrom === 'small-business';
    $portalPlansCorporate = request()->routeIs('portal.plans.corporate') || $planFormFrom === 'corporate';
@endphp

<div class="flex h-full min-h-0 flex-col">
    <a
        href="{{ $sidebarHomeUrl }}"
        class="sidebar-brand flex h-16 shrink-0 items-center gap-3 px-5 outline-none transition-opacity hover:opacity-95 focus-visible:rounded-md focus-visible:ring-2 focus-visible:ring-[color:var(--hero-primary)]/25 focus-visible:ring-offset-2"
    >
        <img
            src="{{ asset('brand/hero-logo.png') }}"
            alt="{{ config('app.name', 'HERO') }}"
            class="h-8 w-auto shrink-0 object-contain object-left transition-all duration-200 lg:hidden"
            width="128"
            height="32"
            loading="eager"
            decoding="async"
        />
        <div
            class="flex min-w-0 flex-1 items-center gap-2"
            @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
        >
            <div class="truncate font-display text-xs font-bold uppercase tracking-[0.14em] text-[color:var(--hero-primary)]">Navigation</div>
        </div>
    </a>

    <nav
        class="sidebar-menu min-h-0 flex-1 overflow-y-auto px-3 py-4 sm:px-4"
        aria-label="{{ __('Main navigation') }}"
    >
        <ul class="sidebar-menu-root" role="list">
            @unless($isCustomer || $isBusinessNav || $isPartnerNav)
            {{-- Overview — Dashboards & Reports as pill CTAs --}}
            <li class="sidebar-nav-group">
                <span
                    class="sidebar-section-label block"
                    @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
                >Overview</span>
                <ul class="sidebar-nav-stack sidebar-nav-stack--pill" role="list">
                    <li class="sidebar-menu-item">
                        <a href="{{ route('dashboard') }}"
                           class="sidebar-link sidebar-link--pill group {{ request()->routeIs('dashboard') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('dashboard')) aria-current="page" data-nav-active @endif
                           title="Dashboards">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-house fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Dashboards</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('portal.coming-soon', ['page' => 'reports']) }}"
                           class="sidebar-link sidebar-link--pill group {{ $portalPage === 'reports' ? 'sidebar-link-active' : '' }}"
                           @if($portalPage === 'reports') aria-current="page" data-nav-active @endif
                           title="Reports">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-chart-column fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Reports</span>
                        </a>
                    </li>
                </ul>
                <ul class="sidebar-nav-stack mt-2" role="list">
                    <li class="sidebar-menu-item sidebar-plans-group">
                        <div class="space-y-1">
                            <div
                                class="sidebar-section-label block !mt-0.5 !pb-1 !pt-2 !normal-case !tracking-normal !text-[0.7rem] text-[color:var(--sidebar-text-strong)]"
                                @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
                            >Customers</div>
                            <ul role="list" class="sidebar-plans-nest space-y-1">
                                <li class="sidebar-menu-item">
                                    <a href="{{ route('portal.coming-soon', ['page' => 'customers']) }}"
                                       class="sidebar-link group text-[0.8125rem] {{ $portalPage === 'customers' || request()->routeIs('portal.customers.*') ? 'sidebar-link-active' : '' }}"
                                       @if($portalPage === 'customers' || request()->routeIs('portal.customers.*')) aria-current="page" data-nav-active @endif
                                       title="All customers">
                                        <span class="sidebar-icon shrink-0"><i class="fa-solid fa-users-gear fa-fw" aria-hidden="true"></i></span>
                                        <span class="min-w-0 flex-1 truncate leading-snug" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>All customers</span>
                                    </a>
                                </li>
                                <li class="sidebar-menu-item">
                                    <a href="{{ route('admin.companies.index') }}"
                                       class="sidebar-link group text-[0.8125rem] {{ request()->routeIs('admin.companies.*') ? 'sidebar-link-active' : '' }}"
                                       @if(request()->routeIs('admin.companies.*')) aria-current="page" data-nav-active @endif
                                       title="All companies">
                                        <span class="sidebar-icon shrink-0"><i class="fa-solid fa-building-columns fa-fw" aria-hidden="true"></i></span>
                                        <span class="min-w-0 flex-1 truncate leading-snug" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>All companies</span>
                                    </a>
                                </li>
                                <li class="sidebar-menu-item">
                                    <a href="{{ route('admin.historical-members.index') }}"
                                       class="sidebar-link group text-[0.8125rem] {{ request()->routeIs('admin.historical-members.*') ? 'sidebar-link-active' : '' }}"
                                       @if(request()->routeIs('admin.historical-members.*')) aria-current="page" data-nav-active @endif
                                       title="Historical members">
                                        <span class="sidebar-icon shrink-0"><i class="fa-solid fa-clock-rotate-left fa-fw" aria-hidden="true"></i></span>
                                        <span class="min-w-0 flex-1 truncate leading-snug" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Historical members</span>
                                    </a>
                                </li>
                                <li class="sidebar-menu-item">
                                    <a href="{{ route('admin.newsletters.index') }}"
                                       class="sidebar-link group text-[0.8125rem] {{ request()->routeIs('admin.newsletters.*') ? 'sidebar-link-active' : '' }}"
                                       @if(request()->routeIs('admin.newsletters.*')) aria-current="page" data-nav-active @endif
                                       title="Newsletters">
                                        <span class="sidebar-icon shrink-0"><i class="fa-solid fa-envelope-open-text fa-fw" aria-hidden="true"></i></span>
                                        <span class="min-w-0 flex-1 truncate leading-snug" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Newsletters</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>
                </ul>
            </li>
            @endunless

            {{-- Personal membership (retail customers + company HR when their login has a linked membership) --}}
            @if($showMyMembershipNav)
            <li class="sidebar-nav-group">
                <span
                    class="sidebar-section-label block"
                    @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
                >My membership</span>
                <ul class="sidebar-nav-stack" role="list">
                    <li class="sidebar-menu-item">
                        <a href="{{ route('customer.membership') }}"
                           class="sidebar-link group {{ request()->routeIs('customer.membership') && ! request()->routeIs('customer.membership.coverage') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('customer.membership') && ! request()->routeIs('customer.membership.coverage')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-id-card fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Membership Details & ID Card</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('customer.membership.coverage') }}"
                           class="sidebar-link group {{ request()->routeIs('customer.membership.coverage') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('customer.membership.coverage')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-user-shield fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Coverage Information</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('customer.membership.plan') }}" class="sidebar-link group {{ request()->routeIs('customer.membership.plan') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('customer.membership.plan')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-arrow-up-right-dots fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Upgrade / Downgrade Plan</span>
                        </a>
                    </li>
                    @if ($allowsFamilyDependentsNav)
                    <li class="sidebar-menu-item">
                        <a href="{{ route('customer.membership.family') }}" class="sidebar-link group {{ request()->routeIs('customer.membership.family') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('customer.membership.family')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-people-roof fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Family Members</span>
                        </a>
                    </li>
                    @endif
                    <li class="sidebar-menu-item">
                        <a href="{{ route('customer.membership') }}#auto-renew" class="sidebar-link group">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-arrows-rotate fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Auto-Renew</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('customer.membership.visitors') }}" class="sidebar-link group {{ request()->routeIs('customer.membership.visitors') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('customer.membership.visitors')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-user-clock fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Visitor Coverage</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('customer.membership.billing') }}" class="sidebar-link group {{ request()->routeIs('customer.membership.billing') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('customer.membership.billing')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-credit-card fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Payment Method</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('customer.membership.payments') }}" class="sidebar-link group {{ request()->routeIs('customer.membership.payments') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('customer.membership.payments')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-file-invoice-dollar fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Payment History & Invoices</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('profile.edit') }}" class="sidebar-link group {{ request()->routeIs('profile.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('profile.*')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-user-lock fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Profile &amp; security</span>
                        </a>
                    </li>
                </ul>
            </li>
            @endif

            @if($isBusinessNav)
            <li class="sidebar-nav-group">
                <span
                    class="sidebar-section-label block"
                    @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
                >Company / HR</span>
                <ul class="sidebar-nav-stack" role="list">
                    <li class="sidebar-menu-item">
                        <a href="{{ route('business.portal') }}"
                           class="sidebar-link group {{ request()->routeIs('business.portal') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('business.portal')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-building-user fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Overview</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('business.employees.index') }}"
                           class="sidebar-link group {{ request()->routeIs('business.employees.index') || request()->routeIs('business.employees.edit') || request()->routeIs('business.employees.update') || request()->routeIs('business.employees.status') || request()->routeIs('business.employees.destroy') || request()->routeIs('business.employees.card-pdf') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('business.employees.index') || request()->routeIs('business.employees.edit') || request()->routeIs('business.employees.card-pdf')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-users fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Employees</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('business.employees.create') }}"
                           class="sidebar-link group {{ request()->routeIs('business.employees.create') || request()->routeIs('business.employees.drafts.*') || request()->routeIs('business.plan-checkout.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('business.employees.create') || request()->routeIs('business.employees.drafts.*') || request()->routeIs('business.plan-checkout.*')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-user-plus fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Add Employee</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('business.billing.edit') }}"
                           class="sidebar-link group {{ request()->routeIs('business.billing.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('business.billing.*')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-file-invoice-dollar fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Company billing</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('business.payments.index') }}"
                           class="sidebar-link group {{ request()->routeIs('business.payments.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('business.payments.*')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-file-invoice fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Payment history &amp; invoices</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('profile.edit') }}"
                           class="sidebar-link group {{ request()->routeIs('profile.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('profile.*')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-user-lock fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Profile &amp; security</span>
                        </a>
                    </li>
                </ul>
            </li>
            @endif

            @if($isPartnerNav)
            <li class="sidebar-nav-group">
                <span
                    class="sidebar-section-label block"
                    @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
                >Partner / Reseller</span>
                <ul class="sidebar-nav-stack" role="list">
                    <li class="sidebar-menu-item">
                        <a href="{{ route('partner.portal') }}"
                           class="sidebar-link group {{ request()->routeIs('partner.portal') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('partner.portal')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-handshake fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Overview</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('partner.enroll.create') }}"
                           class="sidebar-link group {{ request()->routeIs('partner.enroll.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('partner.enroll.*')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-user-plus fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Enroll member</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('partner.sales.index') }}"
                           class="sidebar-link group {{ request()->routeIs('partner.sales.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('partner.sales.*')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-receipt fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Sales &amp; status</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('partner.commissions') }}"
                           class="sidebar-link group {{ request()->routeIs('partner.commissions') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('partner.commissions')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-chart-pie fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Commissions</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('profile.edit') }}"
                           class="sidebar-link group {{ request()->routeIs('profile.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('profile.*')) aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-user-lock fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Profile &amp; security</span>
                        </a>
                    </li>
                </ul>
            </li>
            @endif

            @unless($isCustomer || $isBusinessNav || $isPartnerNav)
            {{-- Dispatch --}}
            <li class="sidebar-nav-group">
                <span
                    class="sidebar-section-label block"
                    @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
                >Dispatch</span>
                <ul class="sidebar-nav-stack" role="list">
                    <li class="sidebar-menu-item">
                        <a href="{{ route('dispatch.verification') }}"
                           class="sidebar-link group {{ request()->routeIs('dispatch.verification') ? 'sidebar-link-active' : '' }} {{ ! auth()->user()->hasAnyRole(['dispatch', 'admin']) ? 'sidebar-link-muted pointer-events-none' : '' }}"
                           @if(request()->routeIs('dispatch.verification') && auth()->user()->hasAnyRole(['dispatch', 'admin'])) aria-current="page" data-nav-active @endif
                           title="{{ auth()->user()->hasAnyRole(['dispatch', 'admin']) ? 'Coverage verification' : 'Requires dispatch or admin role' }}">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-clipboard-check fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Coverage Verification</span>
                        </a>
                    </li>
                    @if(auth()->user()->hasAnyRole(['admin', 'dispatch']))
                    <li class="sidebar-menu-item">
                        <a href="{{ route('admin.enrollment.index') }}"
                           class="sidebar-link group {{ request()->routeIs('admin.enrollment.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('admin.enrollment.*')) aria-current="page" data-nav-active @endif
                           title="Enroll office walk-in members">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-id-card fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Walk-in member</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('admin.household-enrollment.index') }}"
                           class="sidebar-link group {{ request()->routeIs('admin.household-enrollment.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('admin.household-enrollment.*')) aria-current="page" data-nav-active @endif
                           title="Build mixed family + individual household packages">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-people-roof fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Household package</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('admin.business-enrollment.index') }}"
                           class="sidebar-link group {{ request()->routeIs('admin.business-enrollment.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('admin.business-enrollment.*')) aria-current="page" data-nav-active @endif
                           title="Enroll a business and invite HR to the company portal">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-building fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Business enroll</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('admin.organization-enrollment-requests.index') }}"
                           class="sidebar-link group {{ request()->routeIs('admin.organization-enrollment-requests.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('admin.organization-enrollment-requests.*')) aria-current="page" data-nav-active @endif
                           title="Website Small Business / Corporate enrollment leads">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-building-user fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Org enrollment leads</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('admin.organization-enrollment-requests.create') }}"
                           class="sidebar-link group {{ request()->routeIs('admin.organization-enrollment-requests.create') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('admin.organization-enrollment-requests.create')) aria-current="page" data-nav-active @endif
                           title="Create an organization enrollment lead">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-file-circle-plus fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>New org lead</span>
                        </a>
                    </li>
                    @endif
                </ul>
            </li>

            {{-- Operations — same pattern --}}
            <li class="sidebar-nav-group">
                <span
                    class="sidebar-section-label block"
                    @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
                >Operations</span>
                <ul class="sidebar-nav-stack" role="list">
                    <li class="sidebar-menu-item">
                        <a href="{{ route('portal.coming-soon', ['page' => 'memberships']) }}"
                           class="sidebar-link group {{ $portalPage === 'memberships' ? 'sidebar-link-active' : '' }}"
                           @if($portalPage === 'memberships') aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-clipboard-list fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Memberships</span>
                        </a>
                    </li>
                    <li class="sidebar-menu-item sidebar-plans-group">
                        <div class="space-y-1">
                            <div
                                class="sidebar-section-label block !mt-0.5 !pb-1 !pt-2 !normal-case !tracking-normal !text-[0.7rem] text-[color:var(--sidebar-text-strong)]"
                                @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
                            >Plans</div>
                            <ul role="list" class="sidebar-plans-nest space-y-1">
                                <li class="sidebar-menu-item">
                                    <a href="{{ route('portal.plans.retail') }}"
                                       class="sidebar-link group text-[0.8125rem] {{ $portalPlansRetail ? 'sidebar-link-active' : '' }}"
                                       @if($portalPlansRetail) aria-current="page" data-nav-active @endif
                                       title="Retail Membership Plans">
                                        <span class="sidebar-icon shrink-0"><i class="fa-solid fa-tags fa-fw" aria-hidden="true"></i></span>
                                        <span class="min-w-0 flex-1 truncate leading-snug" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Retail Membership Plans</span>
                                    </a>
                                </li>
                                <li class="sidebar-menu-item">
                                    <a href="{{ route('portal.plans.small-business') }}"
                                       class="sidebar-link group text-[0.8125rem] {{ $portalPlansSmallBusiness ? 'sidebar-link-active' : '' }}"
                                       @if($portalPlansSmallBusiness) aria-current="page" data-nav-active @endif
                                       title="Small Business Plans">
                                        <span class="sidebar-icon shrink-0"><i class="fa-solid fa-briefcase fa-fw" aria-hidden="true"></i></span>
                                        <span class="min-w-0 flex-1 truncate leading-snug" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Small Business Plans</span>
                                    </a>
                                </li>
                                <li class="sidebar-menu-item">
                                    <a href="{{ route('portal.plans.corporate') }}"
                                       class="sidebar-link group text-[0.8125rem] {{ $portalPlansCorporate ? 'sidebar-link-active' : '' }}"
                                       @if($portalPlansCorporate) aria-current="page" data-nav-active @endif
                                       title="Corporate Plans">
                                        <span class="sidebar-icon shrink-0"><i class="fa-solid fa-city fa-fw" aria-hidden="true"></i></span>
                                        <span class="min-w-0 flex-1 truncate leading-snug" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Corporate Plans</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>
                    <li class="sidebar-menu-item">
                        <a href="{{ route('portal.coming-soon', ['page' => 'partners']) }}"
                           class="sidebar-link group {{ $portalPage === 'partners' ? 'sidebar-link-active' : '' }}"
                           @if($portalPage === 'partners') aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-handshake fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Partners</span>
                        </a>
                    </li>
                    @if(auth()->user()->hasRole('admin'))
                    <li class="sidebar-menu-item">
                        <a href="{{ route('admin.migration.index') }}"
                           class="sidebar-link group {{ request()->routeIs('admin.migration.*') ? 'sidebar-link-active' : '' }}"
                           @if(request()->routeIs('admin.migration.*')) aria-current="page" data-nav-active @endif
                           title="Import memberships from CSV">
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-file-import fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Migration</span>
                        </a>
                    </li>
                    @endif
                    <li class="sidebar-menu-item">
                        <a href="{{ route('portal.coming-soon', ['page' => 'settings']) }}"
                           class="sidebar-link group {{ $portalPage === 'settings' ? 'sidebar-link-active' : '' }}"
                           @if($portalPage === 'settings') aria-current="page" data-nav-active @endif>
                            <span class="sidebar-icon shrink-0"><i class="fa-solid fa-gear fa-fw" aria-hidden="true"></i></span>
                            <span class="min-w-0 flex-1 truncate" @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless>Settings</span>
                        </a>
                    </li>
                </ul>
            </li>
            @endunless
        </ul>
    </nav>

    <div
        class="sidebar-footer shrink-0 px-5 py-4 text-xs"
        style="color: var(--sidebar-section);"
        @unless($mobile) x-show="!sidebarCollapsed" x-cloak @endunless
    >
        <div class="flex items-center justify-between">
            <span class="opacity-90">© {{ now()->year }} HERO</span>
            <a class="inline-flex items-center gap-1.5 font-medium transition hover:opacity-100" style="color: var(--sidebar-text);" href="{{ route('profile.edit') }}">
                <i class="fa-solid fa-user text-[0.75rem]" aria-hidden="true"></i>
                Profile
            </a>
        </div>
    </div>
</div>
