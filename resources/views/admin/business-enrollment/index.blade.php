<x-portal-layout>
    <div class="space-y-6">
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Dispatch · Business enroll</div>
                    <h1 class="hero-dispatch-hero__title">Enroll business (B2B)</h1>
                    <p class="hero-dispatch-hero__lead">Capture company and HR person details. The company becomes an active portal account immediately (not billed as a plan). Optionally enroll employees with plans below — memberships are per employee. The HR person is not a member unless listed as an employee.</p>
                </div>
                <div class="hidden shrink-0 sm:block" aria-hidden="true">
                    <span class="hero-dispatch-hero__icon">
                        <i class="fa-solid fa-building" aria-hidden="true"></i>
                    </span>
                </div>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('status') }}
            </div>
        @endif

        @if ($result)
            <div class="hero-portal-panel overflow-hidden">
                <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Enrollment started</div>
                </div>
                <div class="space-y-2 p-6 text-sm text-slate-700">
                    <p><strong>{{ $result['company_name'] }}</strong></p>
                    <p>HR: {{ $result['hr_name'] }} — {{ $result['hr_email'] }}</p>
                    <p>Status: <span class="font-semibold text-emerald-700">Active company portal</span></p>
                    @if (!empty($result['tax_exempt']))
                        <p><span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">Tax exempt — TCA waived for employees</span></p>
                    @endif
                    <p class="text-xs text-slate-500">{{ $result['owner_created'] ? 'Portal invite email sent with sign-in credentials.' : 'Existing user linked — sign-in link emailed.' }}
                        @if (!empty($result['employees_provisioned']))
                            · {{ $result['employees_provisioned'] }} employee(s) enrolled with plans.
                        @elseif (!empty($result['drafts_created']))
                            · {{ $result['drafts_created'] }} employee draft(s) staged.
                        @endif
                    </p>
                    <div class="flex flex-wrap items-center gap-3 pt-2">
                        @if (!empty($result['company_id']))
                            <form method="POST" action="{{ route('admin.companies.resend-invite', $result['company_id']) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-800 shadow-sm hover:bg-slate-50">
                                    <i class="fa-solid fa-paper-plane text-hero-primary" aria-hidden="true"></i>
                                    Resend invite email
                                </button>
                            </form>
                            <a href="{{ route('admin.companies.show', $result['company_id']) }}" class="inline-flex text-sm font-semibold text-hero-primary hover:underline">Manage employee drafts →</a>
                        @endif
                        <a href="{{ route('admin.companies.index') }}" class="inline-flex text-sm font-semibold text-hero-primary hover:underline">Open companies list →</a>
                    </div>
                </div>
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.business-enrollment.store') }}" class="space-y-6">
            @csrf

            <div class="hero-portal-panel overflow-hidden">
                <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">Company</div>
                </div>
                <div class="grid grid-cols-1 gap-4 p-6 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="company_name" class="block text-sm font-medium text-slate-700">Company name</label>
                        <input id="company_name" name="company_name" value="{{ old('company_name') }}" required
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div>
                        <label for="billing_email" class="block text-sm font-medium text-slate-700">Billing email (optional)</label>
                        <input id="billing_email" name="billing_email" type="email" value="{{ old('billing_email') }}"
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                        <p class="mt-1 text-xs text-slate-500">Defaults to the HR email when left blank.</p>
                    </div>
                    <div>
                        <label for="company_phone" class="block text-sm font-medium text-slate-700">Company phone</label>
                        <input id="company_phone" name="company_phone" value="{{ old('company_phone') }}"
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div>
                        <label for="company_city" class="block text-sm font-medium text-slate-700">City</label>
                        <input id="company_city" name="company_city" value="{{ old('company_city') }}"
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div>
                        <label for="company_country" class="block text-sm font-medium text-slate-700">Country</label>
                        <input id="company_country" name="company_country" value="{{ old('company_country', 'USA') }}"
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="address_line1" class="block text-sm font-medium text-slate-700">Address (optional)</label>
                        <input id="address_line1" name="address_line1" value="{{ old('address_line1') }}"
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div>
                        <label for="postal_code" class="block text-sm font-medium text-slate-700">Postal code</label>
                        <input id="postal_code" name="postal_code" value="{{ old('postal_code') }}"
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="cart_discount_amount" class="block text-sm font-medium text-slate-700">Employee cart discount (USD)</label>
                        <input id="cart_discount_amount" name="cart_discount_amount" type="number" min="0" step="0.01"
                               value="{{ old('cart_discount_amount') }}"
                               class="mt-2 w-full max-w-xs rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary"
                               placeholder="0.00">
                        <p class="mt-1 text-xs text-slate-500">Applied once to the pending employee cart total before TCA. You can change it later on the company page.</p>
                    </div>
                    @if (auth()->user()?->hasRole('admin'))
                        <div class="sm:col-span-2">
                            <label class="flex items-start gap-3 rounded-xl border border-slate-200 px-4 py-3">
                                <input type="checkbox" name="tax_exempt" value="1"
                                       class="mt-1 rounded border-slate-300 text-hero-primary focus:ring-hero-primary"
                                       @checked(old('tax_exempt'))>
                                <span>
                                    <span class="block text-sm font-semibold text-slate-900">Tax exempt (TCA) — rare exception</span>
                                    <span class="block text-xs text-slate-500">
                                        Admin only. Leave unchecked for normal 10% TCA (default). When checked, this company and its employee checkouts/invoices skip TCA.
                                    </span>
                                </span>
                            </label>
                        </div>
                    @endif
                </div>
            </div>

            <div class="hero-portal-panel overflow-hidden">
                <div class="hero-panel-header border-b border-slate-100 px-6 py-4">
                    <div class="text-sm font-semibold text-slate-900">HR / portal contact</div>
                    <p class="mt-1 text-xs text-slate-500">This person receives the invite and manages the company portal.</p>
                </div>
                <div class="grid grid-cols-1 gap-4 p-6 sm:grid-cols-2">
                    <div>
                        <label for="hr_first_name" class="block text-sm font-medium text-slate-700">First name</label>
                        <input id="hr_first_name" name="hr_first_name" value="{{ old('hr_first_name') }}" required
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div>
                        <label for="hr_last_name" class="block text-sm font-medium text-slate-700">Last name</label>
                        <input id="hr_last_name" name="hr_last_name" value="{{ old('hr_last_name') }}" required
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="hr_email" class="block text-sm font-medium text-slate-700">Email (portal login)</label>
                        <input id="hr_email" name="hr_email" type="email" value="{{ old('hr_email') }}" required
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="hr_phone" class="block text-sm font-medium text-slate-700">Phone (optional)</label>
                        <input id="hr_phone" name="hr_phone" value="{{ old('hr_phone') }}"
                               class="mt-2 w-full rounded-xl border border-slate-200 px-3 py-2.5 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    </div>
                </div>
            </div>

            <div class="hero-portal-panel overflow-visible" x-data="employeeDraftTable()">
                <div class="hero-panel-header flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div>
                        <div class="text-sm font-semibold text-slate-900">Employees (optional)</div>
                        <p class="mt-1 text-xs text-slate-500">Stage employees with plans now, or leave empty for HR to add later. Email is optional. All rows must share the same billing interval.</p>
                    </div>
                    <button type="button" @click="addRow()" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50">
                        + Add row
                    </button>
                </div>
                <div class="overflow-x-auto overflow-y-visible p-4">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-2 py-2">First</th>
                                <th class="px-2 py-2">Last</th>
                                <th class="px-2 py-2">Email <span class="normal-case font-normal text-slate-400">(optional)</span></th>
                                <th class="px-2 py-2">DOB</th>
                                <th class="px-2 py-2">Plan</th>
                                <th class="px-2 py-2">Interval</th>
                                <th class="px-2 py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, index) in rows" :key="row._key">
                                <tr class="border-t border-slate-100">
                                    <td class="px-2 py-2">
                                        <input type="text" :name="`employees[${index}][first_name]`" x-model="row.first_name" class="w-full min-w-[6rem] rounded-lg border-slate-200 text-sm">
                                    </td>
                                    <td class="px-2 py-2">
                                        <input type="text" :name="`employees[${index}][last_name]`" x-model="row.last_name" class="w-full min-w-[6rem] rounded-lg border-slate-200 text-sm">
                                    </td>
                                    <td class="px-2 py-2">
                                        <input type="email" :name="`employees[${index}][email]`" x-model="row.email" placeholder="Optional" class="w-full min-w-[10rem] rounded-lg border-slate-200 text-sm">
                                    </td>
                                    <td class="px-2 py-2">
                                        <div class="relative min-w-[9rem]">
                                            <input
                                                type="text"
                                                class="hero-date-input w-full rounded-lg border-slate-200 py-2 pl-3 pr-9 text-sm"
                                                :name="`employees[${index}][date_of_birth]`"
                                                x-model="row.date_of_birth"
                                                data-max-date="today"
                                                data-alpine-date="1"
                                                autocomplete="off"
                                                placeholder="Select date"
                                                x-init="
                                                    $nextTick(() => {
                                                        window.bindHeroDateInput?.($el);
                                                    });
                                                "
                                                @click.prevent="$el._flatpickr ? $el._flatpickr.open() : window.bindHeroDateInput?.($el)?.open()"
                                            >
                                            <button
                                                type="button"
                                                class="absolute inset-y-0 right-0 flex w-8 items-center justify-center text-slate-500 hover:text-hero-primary"
                                                tabindex="-1"
                                                @click.prevent="
                                                    const input = $el.previousElementSibling;
                                                    if (!input) return;
                                                    const fp = input._flatpickr || window.bindHeroDateInput?.(input);
                                                    fp?.open();
                                                "
                                                aria-label="Open calendar"
                                            >
                                                <i class="fa-regular fa-calendar" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                    <td class="px-2 py-2">
                                        <x-plan-select-alpine-row
                                            :plans="$plans"
                                            name-expr="`employees[${index}][plan_id]`"
                                            model="row.plan_id"
                                            placeholder="Select plan"
                                            search-placeholder="Search plans…"
                                            class="w-full min-w-[14rem] rounded-lg border-slate-200 text-sm"
                                        />
                                    </td>
                                    <td class="px-2 py-2">
                                        <select :name="`employees[${index}][billing_interval]`" x-model="row.billing_interval" class="w-full min-w-[7rem] rounded-lg border-slate-200 text-sm">
                                            <option value="yearly">Yearly</option>
                                            <option value="monthly">Monthly</option>
                                            <option value="onetime">One-time</option>
                                        </select>
                                    </td>
                                    <td class="px-2 py-2">
                                        <button type="button" @click="removeRow(index)" class="text-xs font-semibold text-red-600 hover:underline">Remove</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                    <p class="mt-2 text-xs text-slate-500" x-show="rows.length === 0">No employee rows yet. Click “Add row” or leave empty for HR to add after login.</p>
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-hero-primary px-5 py-2.5 text-sm font-semibold text-white shadow-hero-cta hover:bg-hero-primary-hover">
                    Create company &amp; send invite
                </button>
            </div>
        </form>
    </div>

    <script>
        function employeeDraftTable() {
            let keySeq = 0;
            const nextKey = () => 'emp-' + (++keySeq) + '-' + Date.now();
            const oldRows = @json(old('employees', []));
            const rows = Array.isArray(oldRows) && oldRows.length
                ? oldRows.map((r) => ({
                    _key: nextKey(),
                    first_name: r.first_name || '',
                    last_name: r.last_name || '',
                    email: r.email || '',
                    date_of_birth: r.date_of_birth || '',
                    plan_id: r.plan_id ? String(r.plan_id) : '',
                    billing_interval: r.billing_interval || 'yearly',
                }))
                : [];
            return {
                rows,
                addRow() {
                    this.rows.push({
                        _key: nextKey(),
                        first_name: '',
                        last_name: '',
                        email: '',
                        date_of_birth: '',
                        plan_id: '',
                        billing_interval: this.rows[0]?.billing_interval || 'yearly',
                    });
                },
                removeRow(index) {
                    const rowEl = this.$el?.querySelectorAll?.('tbody tr')?.[index];
                    rowEl?.querySelectorAll?.('input.hero-date-input').forEach((input) => {
                        input._flatpickr?.destroy();
                    });
                    this.rows.splice(index, 1);
                },
            };
        }
    </script>
</x-portal-layout>
