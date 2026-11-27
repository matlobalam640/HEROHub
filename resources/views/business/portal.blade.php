<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div>
            <div class="text-sm font-medium text-hero-primary">Business / Corporate</div>
            <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Company portal</h1>
            <p class="mt-1 text-sm text-slate-600">Manage employees, coverage, and billing for your organization.</p>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                {{ session('status') }}
            </div>
        @endif

        @if($errors->has('company'))
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                {{ $errors->first('company') }}
            </div>
        @endif

        @if($companies->isEmpty())
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-slate-900">
                <p class="font-semibold">No company linked to your account</p>
                <p class="mt-1 text-sm text-slate-700">Ask a HERO administrator to create a company and set you as the HR owner (<code class="text-xs">owner_user_id</code>).</p>
            </div>
        @else
            @if($company)
                <div class="rounded-2xl border border-slate-200/80 bg-white px-5 py-4 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="text-xs font-medium uppercase tracking-wide text-slate-500">Organization</div>
                            <div class="mt-1 text-lg font-semibold text-slate-900">{{ $company->name }}</div>
                        </div>
                        @if ($company->tax_exempt)
                            <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">Tax exempt (TCA waived)</span>
                        @endif
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <div class="text-xs font-medium uppercase tracking-wide text-slate-500">Active employees</div>
                        <div class="mt-1 text-2xl font-semibold text-slate-900">{{ $stats['active'] }}</div>
                        <div class="mt-2 text-xs text-slate-500">Used for billing</div>
                    </div>
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <div class="text-xs font-medium uppercase tracking-wide text-slate-500">Inactive / paused</div>
                        <div class="mt-1 text-2xl font-semibold text-slate-900">{{ $stats['inactive'] }}</div>
                    </div>
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                        <div class="text-xs font-medium uppercase tracking-wide text-slate-500">Other statuses</div>
                        <div class="mt-1 text-2xl font-semibold text-slate-900">{{ $stats['other'] }}</div>
                    </div>
                    <div class="rounded-2xl border border-slate-200/90 bg-hero-primary-soft p-5 shadow-sm ring-1 ring-slate-200/60">
                        <div class="text-xs font-medium uppercase tracking-wide text-hero-primary">Est. monthly total</div>
                        <div class="mt-1 text-2xl font-semibold text-hero-primary">${{ number_format((float) $company->billing_cached_monthly_total, 2) }}</div>
                        <div class="mt-2 text-xs text-slate-600">{{ $company->billing_cached_active_employees }} active × seat rate (see billing)</div>
                    </div>
                </div>

                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('business.employees.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-hero-primary-hover">
                        <i class="fa-solid fa-users" aria-hidden="true"></i>
                        Employees
                    </a>
                    <a href="{{ route('business.employees.create') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:border-hero-primary hover:text-hero-primary">
                        <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                        Add Employee
                    </a>
                    <a href="{{ route('business.billing.edit') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:border-hero-primary hover:text-hero-primary">
                        <i class="fa-solid fa-file-invoice-dollar" aria-hidden="true"></i>
                        Company billing
                    </a>
                </div>
            @endif
        @endif
    </div>
</x-portal-layout>
