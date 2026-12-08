<x-portal-layout>
    <style>
        .hero-gold-divider {
            display: block;
            width: 100%;
            height: 2px;
            margin: 0.85rem 0;
            border: 0;
            border-radius: 999px;
            background: linear-gradient(
                90deg,
                rgba(196, 173, 34, 0.15) 0%,
                #c4ad22 16%,
                #dec328 50%,
                #c4ad22 84%,
                rgba(196, 173, 34, 0.15) 100%
            );
            box-shadow:
                0 1px 0 rgba(255, 255, 255, 0.9),
                0 2px 6px rgba(20, 29, 53, 0.08);
        }
    </style>
    <div class="space-y-6" x-data="adminEmployeeDraftTable()" @keydown.escape.window="closePlanMenu()">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="text-sm font-medium text-hero-primary">Admin · Companies</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">{{ $company->name }}</h1>
                <p class="mt-1 text-sm text-slate-600">
                    <span class="font-semibold text-emerald-700">Active</span>
                    @if ($company->ownerUser)
                        · HR person: {{ $company->ownerUser->name }} ({{ $company->ownerUser->email }})
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.companies.index') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">← Companies</a>
                @if ($company->ownerUser)
                    <form method="POST" action="{{ route('admin.companies.reset-password', $company) }}">
                        @csrf
                        <input type="hidden" name="password_mode" value="generate">
                        <button type="submit" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Reset Password</button>
                    </form>
                @endif
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">{{ $errors->first() }}</div>
        @endif

        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Tax exempt (TCA)</div>
                    <p class="mt-1 text-xs text-slate-500">Default is taxed (10% TCA). Exemption is rare and admin-only — companies cannot self-declare.</p>
                </div>
                @if ($company->tax_exempt)
                    <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">Tax exempt</span>
                @else
                    <span class="inline-flex items-center rounded-full bg-slate-50 px-3 py-1 text-xs font-semibold text-slate-600 ring-1 ring-slate-200">Taxed (default)</span>
                @endif
            </div>
            <div class="space-y-4 p-6">
                @if (auth()->user()?->hasRole('admin'))
                    <form method="POST" action="{{ route('admin.companies.tax-exempt', $company) }}" class="space-y-3">
                        @csrf
                        <label class="flex items-start gap-3">
                            <input type="checkbox" name="tax_exempt" value="1" @checked(old('tax_exempt', $company->tax_exempt))
                                   class="mt-1 rounded border-slate-300 text-hero-primary focus:ring-hero-primary">
                            <span class="text-sm text-slate-700">
                                <span class="font-semibold text-slate-900">Mark company tax-exempt</span>
                                <span class="mt-0.5 block text-xs text-slate-500">Applies to employee drafts, cart checkout, and invoices for this company. Leave unchecked to keep standard TCA.</span>
                            </span>
                        </label>
                        <div>
                            <label for="tax_exempt_note" class="block text-sm font-medium text-slate-700">Note (optional)</label>
                            <input id="tax_exempt_note" name="tax_exempt_note" value="{{ old('tax_exempt_note', $company->tax_exempt_note) }}"
                                   maxlength="255"
                                   class="mt-2 w-full max-w-xl rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary"
                                   placeholder="e.g. nonprofit acknowledgment on file">
                        </div>
                        @if ($company->tax_exempt_set_at)
                            <p class="text-xs text-slate-500">
                                Set {{ $company->tax_exempt_set_at->format('M j, Y g:i A') }}
                                @if ($company->taxExemptSetBy)
                                    by {{ $company->taxExemptSetBy->name }}
                                @endif
                            </p>
                        @endif
                        <button type="submit" class="rounded-xl bg-hero-primary px-3 py-2 text-xs font-semibold text-white hover:bg-hero-primary-hover">
                            Save tax exemption
                        </button>
                    </form>
                @else
                    <p class="text-sm text-slate-600">
                        @if ($company->tax_exempt)
                            This company is tax-exempt. Only an admin can change that setting.
                        @else
                            This company is billed with standard TCA. Only an admin can grant tax exemption.
                        @endif
                    </p>
                    @if ($company->tax_exempt_set_at)
                        <p class="text-xs text-slate-500">
                            Set {{ $company->tax_exempt_set_at->format('M j, Y g:i A') }}
                            @if ($company->taxExemptSetBy)
                                by {{ $company->taxExemptSetBy->name }}
                            @endif
                        </p>
                    @endif
                @endif
                @if ($company->tax_exempt)
                    <a href="{{ route('admin.companies.tax-exempt-confirmation', $company) }}"
                       data-no-page-loader
                       class="inline-flex text-sm font-semibold text-hero-primary hover:underline">
                        Download tax-exempt confirmation PDF
                    </a>
                @endif
            </div>
        </div>

        <div class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950">
            Add employees on behalf of this business below (table or CSV). Each row needs a plan. Business employees do not get portal logins — HR downloads membership cards. Staged employees stay unpaid until HR pays the cart from the company portal.
            @if ($cart['count'] > 0)
                · Current cart: <strong>{{ $cart['count'] }}</strong> employee(s) · <strong>${{ number_format($cart['total'], 2) }}</strong>
                @if (! empty($cart['exempt']))
                    (tax exempt)
                @else
                    incl. tax
                @endif
            @endif
        </div>

        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Pending employee drafts (awaiting HR payment)</div>
                    <p class="mt-1 text-xs text-slate-500">Only drafts marked “needs to collect” appear here. Already-paid batches are activated immediately with an invoice reference.</p>
                </div>
                @if ($cart['count'] > 0 && $company->ownerUser)
                    <form method="POST" action="{{ route('admin.companies.notify-hr', $company) }}">
                        @csrf
                        <button type="submit" class="rounded-xl bg-hero-primary px-3 py-2 text-xs font-semibold text-white hover:bg-hero-primary-hover">
                            Email HR payment summary
                        </button>
                    </form>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Name</th>
                            <th class="px-4 py-3">Email</th>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Arrival / start</th>
                            <th class="px-4 py-3">Interval</th>
                            <th class="px-4 py-3">Line (incl. tax)</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($cart['lines'] as $line)
                            @php $draft = $line['draft']; @endphp
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ $draft->fullName() }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $draft->email }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $draft->plan?->name ?? '—' }} <span class="font-mono text-xs text-slate-400">({{ $draft->plan?->code }})</span></td>
                                <td class="px-4 py-3 text-slate-600">{{ $draft->arrival_date?->format('Y-m-d') ?? '— (pay date)' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $draft->billing_interval }}</td>
                                <td class="px-4 py-3 font-mono text-xs">${{ number_format($line['total'], 2) }}</td>
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('admin.companies.drafts.destroy', [$company, $draft]) }}" onsubmit="return confirm('Remove this draft?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-6 text-center text-slate-500">No pending drafts yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($cart['count'] > 0)
                <div class="border-t border-slate-100 px-6 py-3 text-sm text-slate-700">
                    Cart total: <strong>${{ number_format($cart['total'], 2) }}</strong>
                    ({{ $cart['count'] }} · {{ $cart['interval'] }})
                </div>
            @endif
        </div>

        <div
            class="rounded-2xl border border-slate-200/80 bg-white shadow-sm"
            x-data="{
                paymentDecision: '{{ old('payment_decision', 'needs_collect') }}',
                invoiceReference: @js(old('invoice_reference', '')),
                paymentSource: @js(old('payment_source', '')),
                fileName: '',
                clearFile() {
                    this.fileName = '';
                    if (this.$refs.csvFile) {
                        this.$refs.csvFile.value = '';
                    }
                },
            }"
        >
            <div class="border-b border-slate-100 px-6 py-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Upload CSV</div>
                    <p class="mt-1 text-xs text-slate-500">
                        Required columns: <span class="font-mono">first_name, last_name, plan_code, billing_interval</span>
                        (<span class="font-mono">yearly</span>, <span class="font-mono">monthly</span>, or <span class="font-mono">onetime</span>).
                        Optional: <span class="font-mono">email, date_of_birth, arrival_date, phone, position, duty_station</span>.
                        Business employees do not get portal logins. All rows must share the same billing interval.
                    </p>
                </div>
                <a
                    href="{{ route('admin.companies.drafts.csv-template', $company) }}"
                    data-no-page-loader
                    class="inline-flex shrink-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50"
                >
                    Download template
                </a>
            </div>
            <form
                method="POST"
                action="{{ route('admin.companies.drafts.csv', $company) }}"
                enctype="multipart/form-data"
                class="space-y-4 p-6"
            >
                @csrf
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">CSV file *</div>
                    <div class="mt-1 flex items-center gap-2">
                        <input
                            type="file"
                            name="file"
                            x-ref="csvFile"
                            accept=".csv,text/csv,text/plain"
                            required
                            x-on:change="fileName = ($event.target.files && $event.target.files[0]) ? $event.target.files[0].name : ''"
                            class="block min-w-0 flex-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-normal normal-case tracking-normal text-slate-800 file:mr-3 file:rounded-lg file:border-0 file:bg-hero-primary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-hero-primary-hover"
                        >
                        <button
                            type="button"
                            x-show="fileName"
                            x-cloak
                            x-on:click="clearFile()"
                            title="Remove selected file"
                            aria-label="Remove selected file"
                            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 hover:border-red-200 hover:bg-red-50 hover:text-red-600"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                            </svg>
                        </button>
                    </div>
                    <p x-show="fileName" x-cloak class="mt-1 truncate text-xs text-slate-500" x-text="'Selected: ' + fileName"></p>
                </div>
                @error('file')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                @enderror

                <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment decision *</div>
                    <p class="mt-1 text-xs text-slate-500">Same rules as manual entry — HR pays in portal, or activate now if already paid outside.</p>
                    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white px-3 py-3 text-sm shadow-sm"
                               :class="paymentDecision === 'needs_collect' ? 'border-hero-primary ring-2 ring-hero-primary/20' : 'border-slate-200'">
                            <input type="radio" name="payment_decision" value="needs_collect" class="mt-1 border-slate-300 text-hero-primary focus:ring-hero-primary" x-model="paymentDecision" required>
                            <span>
                                <span class="block font-semibold text-slate-900">Needs to collect</span>
                                <span class="mt-0.5 block text-xs text-slate-500">HR will pay this cart from the company portal.</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white px-3 py-3 text-sm shadow-sm"
                               :class="paymentDecision === 'already_paid' ? 'border-hero-primary ring-2 ring-hero-primary/20' : 'border-slate-200'">
                            <input type="radio" name="payment_decision" value="already_paid" class="mt-1 border-slate-300 text-hero-primary focus:ring-hero-primary" x-model="paymentDecision" required>
                            <span>
                                <span class="block font-semibold text-slate-900">Already paid</span>
                                <span class="mt-0.5 block text-xs text-slate-500">Paid outside the portal as advance — activate now with invoice details.</span>
                            </span>
                        </label>
                    </div>

                    <div x-show="paymentDecision === 'already_paid'" x-cloak class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Invoice reference *
                            <input
                                type="text"
                                name="invoice_reference"
                                x-model="invoiceReference"
                                :required="paymentDecision === 'already_paid'"
                                maxlength="80"
                                placeholder="External invoice / receipt #"
                                class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                            >
                        </label>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Payment source *
                            <input
                                type="text"
                                name="payment_source"
                                x-model="paymentSource"
                                :required="paymentDecision === 'already_paid'"
                                maxlength="120"
                                placeholder="e.g. Wire transfer, bank deposit, check"
                                class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                            >
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button
                        type="submit"
                        class="rounded-xl bg-hero-primary px-4 py-2 text-sm font-semibold text-white hover:bg-hero-primary-hover"
                        x-text="paymentDecision === 'already_paid' ? 'Upload CSV & activate' : 'Upload CSV & notify HR'"
                    ></button>
                </div>
            </form>
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white shadow-sm" style="overflow: visible;">
            <div class="border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Add employees on behalf of business</div>
                <p class="mt-1 text-xs text-slate-500">Plan is required on every row. All rows must share the same billing interval. Choose whether payment still needs collecting (HR pays in portal) or is already paid outside the portal.</p>
            </div>
            <form method="POST" action="{{ route('admin.companies.drafts.bulk', $company) }}" class="space-y-4 p-6" style="overflow: visible;">
                @csrf
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                        Billing email
                        <input
                            type="email"
                            name="billing_email"
                            value="{{ old('billing_email', $company->billing_email) }}"
                            placeholder="Company billing email"
                            class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                        >
                        <span class="mt-1 block text-[11px] font-normal text-slate-500">
                            Used for receipts/invoice communications tied to this batch.
                        </span>
                    </label>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Company</div>
                        <div class="mt-1 text-sm text-slate-900 font-medium">{{ $company->name }}</div>
                        <div class="text-[11px] text-slate-500">
                            Current: {{ $company->billing_email ?: '—' }}
                        </div>
                    </div>
                </div>
                <div class="space-y-0">
                    <template x-for="(row, index) in rows" :key="row.key">
                        <div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3">
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    First
                                    <input type="text" :name="`employees[${index}][first_name]`" x-model="row.first_name" required class="mt-1 w-full rounded-lg border-slate-200 text-sm">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Last
                                    <input type="text" :name="`employees[${index}][last_name]`" x-model="row.last_name" required class="mt-1 w-full rounded-lg border-slate-200 text-sm">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Email
                                    <input type="email" :name="`employees[${index}][email]`" x-model="row.email" class="mt-1 w-full rounded-lg border-slate-200 text-sm" placeholder="Optional">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    DOB
                                    <input
                                        type="text"
                                        class="hero-date-input mt-1 w-full rounded-lg border-slate-200 text-sm"
                                        :name="`employees[${index}][date_of_birth]`"
                                        x-model="row.date_of_birth"
                                        data-alpine-date="1"
                                        data-max-date="{{ now()->toDateString() }}"
                                        placeholder="YYYY-MM-DD"
                                        x-init="$nextTick(() => window.bindHeroDateInput && window.bindHeroDateInput($el))"
                                    >
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Phone
                                    <input type="text" :name="`employees[${index}][phone]`" x-model="row.phone" class="mt-1 w-full rounded-lg border-slate-200 text-sm">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Position
                                    <input type="text" :name="`employees[${index}][position]`" x-model="row.position" class="mt-1 w-full rounded-lg border-slate-200 text-sm" placeholder="Optional">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Duty station
                                    <input type="text" :name="`employees[${index}][duty_station]`" x-model="row.duty_station" class="mt-1 w-full rounded-lg border-slate-200 text-sm" placeholder="Optional">
                                </label>
                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Arrival date
                                    <input
                                        type="text"
                                        class="hero-date-input mt-1 w-full rounded-lg border-slate-200 text-sm"
                                        :name="`employees[${index}][arrival_date]`"
                                        x-model="row.arrival_date"
                                        data-alpine-date="1"
                                        placeholder="YYYY-MM-DD"
                                        x-init="$nextTick(() => window.bindHeroDateInput && window.bindHeroDateInput($el))"
                                    >
                                    <span class="mt-1 block text-[11px] font-normal normal-case tracking-normal text-slate-500">Plan start if set; leave blank to start on pay date.</span>
                                </label>
                            </div>

                            <div class="mt-3 grid grid-cols-1 gap-3 md:grid-cols-3">
                                <div
                                    class="md:col-span-2"
                                    data-plan-picker
                                    @click.outside="planMenuKey === row.key && closePlanMenu()"
                                >
                                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Plan *</div>
                                    <input type="hidden" :name="`employees[${index}][plan_id]`" x-model="row.plan_id" required>
                                    <button
                                        type="button"
                                        class="mt-1 flex w-full items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-left text-sm shadow-sm hover:border-slate-300 focus:border-hero-primary focus:outline-none focus:ring-2 focus:ring-hero-primary/20"
                                        @click.stop="togglePlanMenu(row.key)"
                                        :aria-expanded="(planMenuKey === row.key).toString()"
                                    >
                                        <span
                                            class="min-w-0 flex-1 truncate normal-case tracking-normal"
                                            :class="row.plan_id ? 'font-medium text-slate-900' : 'text-slate-500'"
                                            x-text="planLabel(row.plan_id)"
                                        ></span>
                                        <i class="fa-solid fa-chevron-down shrink-0 text-[10px] text-slate-500 transition-transform" :class="planMenuKey === row.key && 'rotate-180'" aria-hidden="true"></i>
                                    </button>

                                    <div
                                        x-show="planMenuKey === row.key"
                                        x-cloak
                                        class="mt-2 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg ring-1 ring-slate-900/5"
                                    >
                                        <div class="border-b border-slate-100 p-2">
                                            <div class="relative">
                                                <i class="fa-solid fa-magnifying-glass pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400" aria-hidden="true"></i>
                                                <input
                                                    type="text"
                                                    x-model="planQuery"
                                                    :data-plan-search="row.key"
                                                    placeholder="Search plans…"
                                                    autocomplete="off"
                                                    class="w-full rounded-lg border border-slate-200 bg-slate-50 py-2.5 pl-10 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-hero-primary focus:bg-white focus:outline-none focus:ring-2 focus:ring-hero-primary/20"
                                                    @keydown.enter.prevent="filteredPlans[0] && pickPlan(row, filteredPlans[0])"
                                                >
                                            </div>
                                        </div>
                                        <div class="max-h-56 overflow-y-auto py-1">
                                            <p class="px-3 py-2 text-sm text-slate-500" x-show="filteredPlans.length === 0" x-cloak>No matching plans.</p>
                                            <template x-for="plan in filteredPlans" :key="plan.id">
                                                <button
                                                    type="button"
                                                    class="flex w-full px-3 py-2.5 text-left text-sm leading-snug text-slate-800 hover:bg-slate-50"
                                                    :class="String(row.plan_id) === String(plan.id) ? 'bg-hero-primary-soft font-semibold text-hero-primary' : ''"
                                                    @click="pickPlan(row, plan)"
                                                >
                                                    <span class="whitespace-normal break-words" x-text="plan.label"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                </div>

                                <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    Interval *
                                    <select :name="`employees[${index}][billing_interval]`" x-model="row.billing_interval" required class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal">
                                        <option value="yearly">Yearly</option>
                                        <option value="monthly">Monthly</option>
                                        <option value="onetime">One-time</option>
                                    </select>
                                </label>
                            </div>

                            <div
                                x-show="lineAmounts(row)"
                                x-cloak
                                class="mt-3 rounded-xl border border-slate-200 bg-white px-3 py-3 shadow-sm"
                            >
                                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Employee summary</div>
                                <dl class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                                        <dt class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Plan price</dt>
                                        <dd class="mt-0.5 text-sm font-semibold text-slate-900" x-text="money(lineAmounts(row)?.base)"></dd>
                                    </div>
                                    <div class="rounded-lg bg-slate-50 px-3 py-2">
                                        <dt class="text-[11px] font-medium uppercase tracking-wide text-slate-500">Tax (<span x-text="taxPercentLabel"></span>)</dt>
                                        <dd class="mt-0.5 text-sm font-semibold text-slate-900" x-text="money(lineAmounts(row)?.tax)"></dd>
                                    </div>
                                    <div class="rounded-lg bg-hero-primary-soft px-3 py-2">
                                        <dt class="text-[11px] font-medium uppercase tracking-wide text-hero-primary">Total</dt>
                                        <dd class="mt-0.5 text-sm font-bold text-hero-primary" x-text="money(lineAmounts(row)?.total)"></dd>
                                    </div>
                                </dl>
                                <p class="mt-2 text-[11px] text-slate-500" x-show="!lineAmounts(row)?.base" x-cloak>This plan has no price for the selected interval.</p>
                            </div>

                            <div class="mt-2 flex justify-end" x-show="rows.length > 1">
                                <button type="button" class="text-xs font-semibold text-red-600 hover:underline" x-on:click="removeRow(index)">Remove</button>
                            </div>
                        </div>
                        <div class="hero-gold-divider" x-show="index < rows.length - 1" x-cloak aria-hidden="true"></div>
                        </div>
                    </template>
                </div>
                <div class="hero-gold-divider my-4" aria-hidden="true"></div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4">
                    <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Payment decision *</div>
                    <p class="mt-1 text-xs text-slate-500">Businesses sometimes pay outside the portal in advance. Choose how this batch should be handled.</p>
                    <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white px-3 py-3 text-sm shadow-sm"
                               :class="paymentDecision === 'needs_collect' ? 'border-hero-primary ring-2 ring-hero-primary/20' : 'border-slate-200'">
                            <input type="radio" name="payment_decision" value="needs_collect" class="mt-1 border-slate-300 text-hero-primary focus:ring-hero-primary" x-model="paymentDecision" required>
                            <span>
                                <span class="block font-semibold text-slate-900">Needs to collect</span>
                                <span class="mt-0.5 block text-xs text-slate-500">HR will pay this cart from the company portal.</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border bg-white px-3 py-3 text-sm shadow-sm"
                               :class="paymentDecision === 'already_paid' ? 'border-hero-primary ring-2 ring-hero-primary/20' : 'border-slate-200'">
                            <input type="radio" name="payment_decision" value="already_paid" class="mt-1 border-slate-300 text-hero-primary focus:ring-hero-primary" x-model="paymentDecision" required>
                            <span>
                                <span class="block font-semibold text-slate-900">Already paid</span>
                                <span class="mt-0.5 block text-xs text-slate-500">Paid outside the portal as advance — activate now with invoice details.</span>
                            </span>
                        </label>
                    </div>

                    <div x-show="paymentDecision === 'already_paid'" x-cloak class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Invoice reference *
                            <input
                                type="text"
                                name="invoice_reference"
                                x-model="invoiceReference"
                                :required="paymentDecision === 'already_paid'"
                                maxlength="80"
                                placeholder="External invoice / receipt #"
                                class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                            >
                        </label>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">
                            Payment source *
                            <input
                                type="text"
                                name="payment_source"
                                x-model="paymentSource"
                                :required="paymentDecision === 'already_paid'"
                                maxlength="120"
                                placeholder="e.g. Wire transfer, bank deposit, check"
                                class="mt-1 w-full rounded-lg border-slate-200 text-sm normal-case tracking-normal"
                            >
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button type="button" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50" x-on:click="addRow()">Add row</button>
                    <div class="text-sm text-slate-700" x-show="cartTotals.count > 0" x-cloak>
                        Batch: <span class="font-semibold text-slate-900" x-text="cartTotals.count"></span>
                        · Total <span class="font-bold text-hero-primary" x-text="money(cartTotals.total)"></span>
                        <span class="text-xs text-slate-500">(incl. tax)</span>
                    </div>
                    <button
                        type="submit"
                        class="rounded-xl bg-hero-primary px-4 py-2 text-sm font-semibold text-white hover:bg-hero-primary-hover"
                        x-text="paymentDecision === 'already_paid' ? 'Save & activate (already paid)' : 'Save drafts & notify HR'"
                    ></button>
                </div>
                <p class="text-xs text-slate-500">
                    Saving always notifies the company HR person.
                    <span x-show="paymentDecision === 'needs_collect'" x-cloak>They will receive the cart invoice to pay in the portal.</span>
                    <span x-show="paymentDecision === 'already_paid'" x-cloak>They will receive confirmation that payment was already recorded and employees were activated.</span>
                </p>
            </form>
        </div>

        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                <div class="text-sm font-semibold text-slate-900">Active / existing memberships</div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Member</th>
                            <th class="px-4 py-3">Membership #</th>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($employees as $membership)
                            @php $mem = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first(); @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $mem ? trim($mem->first_name.' '.$mem->last_name) : '—' }}</div>
                                    <div class="text-xs text-slate-500">{{ $mem?->email ?? '—' }}</div>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $membership->membership_number }}</td>
                                <td class="px-4 py-3">{{ $membership->plan?->name ?? '—' }}</td>
                                <td class="px-4 py-3">{{ $membership->status }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-6 text-center text-slate-500">No paid memberships yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @php
        $taxRate = $company->tax_exempt ? 0.0 : \App\Support\TcaTax::configuredRate();
        $planSelectOptions = collect($plans)->map(function ($plan) {
            $option = is_array($plan) ? $plan : $plan->toPortalSelectOption(false);

            return [
                'id' => (string) ($option['id'] ?? ''),
                'label' => (string) ($option['label'] ?? ''),
                'search' => (string) ($option['search'] ?? mb_strtolower((string) ($option['label'] ?? ''))),
                'price' => (float) (is_array($plan) ? ($plan['price'] ?? 0) : ($plan->price ?? 0)),
                'price_monthly' => (float) (is_array($plan) ? ($plan['price_monthly'] ?? 0) : ($plan->price_monthly ?? 0)),
            ];
        })->values()->all();
    @endphp

    <script>
        function adminEmployeeDraftTable() {
            const defaultInterval = @js($cart['interval'] ?? 'yearly');
            const planOptions = @js($planSelectOptions);
            const taxRate = @js($taxRate);
            const makeRow = (interval = 'yearly') => ({
                key: Math.random().toString(36).slice(2),
                first_name: '',
                last_name: '',
                email: '',
                date_of_birth: '',
                arrival_date: '',
                phone: '',
                position: '',
                duty_station: '',
                plan_id: '',
                billing_interval: interval || 'yearly',
            });

            return {
                rows: [makeRow(defaultInterval)],
                plans: planOptions,
                taxRate,
                paymentDecision: 'needs_collect',
                invoiceReference: '',
                paymentSource: '',
                planMenuKey: null,
                planQuery: '',
                init() {
                    this._onDocPointer = (e) => {
                        if (!this.planMenuKey) return;
                        const picker = e.target?.closest?.('[data-plan-picker]');
                        if (picker) return;
                        this.closePlanMenu();
                    };
                    document.addEventListener('mousedown', this._onDocPointer, true);
                    document.addEventListener('touchstart', this._onDocPointer, true);
                    return () => {
                        document.removeEventListener('mousedown', this._onDocPointer, true);
                        document.removeEventListener('touchstart', this._onDocPointer, true);
                    };
                },
                get taxPercentLabel() {
                    return Math.round(this.taxRate * 1000) / 10 + '%';
                },
                get filteredPlans() {
                    const q = (this.planQuery || '').trim().toLowerCase();
                    if (!q) return this.plans;
                    return this.plans.filter((plan) => String(plan.search || plan.label || '').toLowerCase().includes(q));
                },
                get cartTotals() {
                    let base = 0;
                    let tax = 0;
                    let count = 0;
                    this.rows.forEach((row) => {
                        const amounts = this.lineAmounts(row);
                        if (!amounts) return;
                        base += amounts.base;
                        tax += amounts.tax;
                        count += 1;
                    });
                    return {
                        count,
                        base: Math.round(base * 100) / 100,
                        tax: Math.round(tax * 100) / 100,
                        total: Math.round((base + tax) * 100) / 100,
                    };
                },
                planLabel(id) {
                    if (!id) return 'Select plan';
                    const match = this.plans.find((plan) => String(plan.id) === String(id));
                    return match ? match.label : 'Select plan';
                },
                lineAmounts(row) {
                    if (!row?.plan_id) return null;
                    const plan = this.plans.find((item) => String(item.id) === String(row.plan_id));
                    if (!plan) return null;

                    const interval = String(row.billing_interval || 'yearly').toLowerCase();
                    let unit = 0;
                    if (interval === 'onetime') {
                        unit = Number(plan.price) || 0;
                    } else if (interval === 'monthly') {
                        unit = Number(plan.price_monthly) || Number(plan.price) || 0;
                    } else {
                        unit = Number(plan.price) || 0;
                        if (unit <= 0 && Number(plan.price_monthly) > 0) {
                            unit = Math.round(Number(plan.price_monthly) * 12 * 100) / 100;
                        }
                    }

                    if (unit <= 0) {
                        return { base: 0, tax: 0, total: 0 };
                    }

                    const base = Math.round(unit * 100) / 100;
                    const tax = Math.round(base * this.taxRate * 100) / 100;
                    return {
                        base,
                        tax,
                        total: Math.round((base + tax) * 100) / 100,
                    };
                },
                money(value) {
                    const amount = Number(value);
                    if (!Number.isFinite(amount)) return '—';
                    return '$' + amount.toFixed(2);
                },
                togglePlanMenu(key) {
                    if (this.planMenuKey === key) {
                        this.closePlanMenu();
                        return;
                    }
                    this.planMenuKey = key;
                    this.planQuery = '';
                    this.$nextTick(() => {
                        document.querySelector(`[data-plan-search="${key}"]`)?.focus();
                    });
                },
                closePlanMenu() {
                    this.planMenuKey = null;
                    this.planQuery = '';
                },
                pickPlan(row, plan) {
                    row.plan_id = String(plan.id);
                    this.closePlanMenu();
                },
                addRow() {
                    const interval = this.rows[0]?.billing_interval || defaultInterval || 'yearly';
                    this.rows.push(makeRow(interval));
                    this.$nextTick(() => window.initHeroDatePickers && window.initHeroDatePickers());
                },
                removeRow(index) {
                    if (this.rows.length > 1) {
                        this.rows.splice(index, 1);
                    }
                },
            };
        }
    </script>
</x-portal-layout>
