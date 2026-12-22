<x-portal-layout>
    @php
        $defaultInterval = in_array(($request->billing_cycle ?: 'yearly'), ['yearly', 'monthly', 'onetime'], true)
            ? ($request->billing_cycle ?: 'yearly')
            : 'yearly';
        $planRows = collect($request->plan_quantities ?? [])
            ->map(function ($line) use ($defaultInterval) {
                $interval = strtolower((string) ($line['billing_interval'] ?? $defaultInterval));
                if (! in_array($interval, ['yearly', 'monthly', 'onetime'], true)) {
                    $interval = $defaultInterval;
                }

                return [
                    'plan_id' => (int) ($line['plan_id'] ?? 0),
                    'qty' => (int) ($line['qty'] ?? 0),
                    'family_size' => isset($line['family_size']) ? (int) $line['family_size'] : null,
                    'billing_interval' => $interval,
                    'auto_renew' => array_key_exists('auto_renew', $line)
                        ? (bool) $line['auto_renew']
                        : $interval !== 'onetime',
                    'unit_price' => (float) ($line['unit_price'] ?? 0),
                ];
            })
            ->values()
            ->all();
        if ($planRows === []) {
            $planRows = [[
                'plan_id' => 0,
                'qty' => 0,
                'family_size' => null,
                'billing_interval' => $defaultInterval,
                'auto_renew' => $defaultInterval !== 'onetime',
                'unit_price' => 0,
            ]];
        }
        $planOptions = $plans->map(function ($plan) {
            $isFamily = $plan->isOrganizationFamilyPlan();
            $familyOptions = [];
            foreach ($plan->organizationFamilySizes() as $size) {
                $familyOptions[] = [
                    'size' => $size,
                    'label' => $plan->familySizeLabel($size),
                    'price_yearly' => $plan->unitPriceForFamilySize($size, 'yearly'),
                    'price_monthly' => $plan->unitPriceForFamilySize($size, 'monthly'),
                ];
            }

            return [
                'id' => (int) $plan->id,
                'label' => $plan->code.' — '.$plan->name,
                'is_family' => $isFamily,
                'family_options' => $familyOptions,
                'price_yearly' => (float) ($plan->price ?: (($plan->price_monthly ?? 0) * 12)),
                'price_monthly' => (float) ($plan->price_monthly ?: $plan->price),
            ];
        })->values();
    @endphp

    <div class="w-full max-w-none space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <a href="{{ route('admin.organization-enrollment-requests.index') }}" class="text-sm font-semibold text-[color:var(--hero-primary)] hover:underline">← Back to leads</a>
                <h1 class="mt-2 text-2xl font-semibold text-slate-900">{{ $request->company_name }}</h1>
                <p class="text-sm text-slate-600">Reference {{ $request->reference }} · {{ $request->segmentLabel() }}</p>
            </div>
            @if ($request->convertedCompany)
                <a href="{{ route('admin.companies.show', $request->convertedCompany) }}" class="inline-flex items-center justify-center rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white">
                    Open company portal
                </a>
            @endif
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <ul class="list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="hero-portal-panel space-y-4 p-6 text-sm">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                <div><div class="text-slate-500">Contact</div><div class="font-medium">{{ $request->contact_name }} @if($request->contact_position)( {{ $request->contact_position }} )@endif</div></div>
                <div><div class="text-slate-500">Email / phone</div><div class="font-medium">{{ $request->contact_email }} · {{ $request->contact_phone ?: '—' }}</div></div>
                <div><div class="text-slate-500">Employees</div><div class="font-medium">{{ $request->employee_count ?? '—' }}</div></div>
                <div><div class="text-slate-500">Billing</div><div class="font-medium capitalize">{{ $request->billing_cycle }}</div></div>
                <div><div class="text-slate-500">Payment</div><div class="font-medium capitalize">{{ str_replace('_', ' ', (string) $request->payment_status) }} · ${{ number_format((float) $request->total_amount, 2) }}</div></div>
                <div><div class="text-slate-500">Status</div><div class="font-medium">{{ $request->statusLabel() }}</div></div>
                @if ($request->invoice_number)
                    <div><div class="text-slate-500">Invoice</div><div class="font-medium">{{ $request->invoice_number }}</div></div>
                @endif
                @if ($request->convertedCompany)
                    <div>
                        <div class="text-slate-500">Company</div>
                        <div class="font-medium">
                            <a href="{{ route('admin.companies.show', $request->convertedCompany) }}" class="text-[color:var(--hero-primary)] hover:underline">{{ $request->convertedCompany->name }}</a>
                        </div>
                    </div>
                @endif
            </div>

            @if ($request->notes)
                <div>
                    <div class="mb-1 font-semibold text-slate-900">Notes</div>
                    <p class="whitespace-pre-wrap text-slate-700">{{ $request->notes }}</p>
                </div>
            @endif
        </div>

        <div
            class="hero-portal-panel space-y-4 p-6"
            x-data="orgLeadPlans({
                billingCycle: @js(old('billing_cycle', $request->billing_cycle ?: 'yearly')),
                rows: @js(old('plan_quantities', $planRows)),
                plans: @js($planOptions),
                canEdit: @js($canEditPlans),
            })"
        >
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Plans &amp; employee counts</h2>
                    <p class="text-sm text-slate-600">Adjust plan selections and seat counts, then save before converting to an invoice.</p>
                </div>
                <div class="text-right text-sm text-slate-700" x-show="rows.length">
                    <div>Subtotal: $<span x-text="subtotal.toFixed(2)"></span></div>
                    <div class="font-semibold text-slate-900">Est. total (incl. tax): $<span x-text="estimatedTotal.toFixed(2)"></span></div>
                </div>
            </div>

            @if ($canEditPlans)
                <form method="POST" action="{{ route('admin.organization-enrollment-requests.plans', $request) }}" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-slate-700" for="billing_cycle">Billing cycle</label>
                        <select id="billing_cycle" name="billing_cycle" x-model="billingCycle" class="mt-1 w-full max-w-xs rounded-xl border-slate-200 shadow-sm">
                            <option value="yearly">Yearly</option>
                            <option value="monthly">Monthly</option>
                            <option value="onetime">One-time</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Default for new lines. Each line can override Interval below.</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="border-b border-slate-200 text-slate-500">
                                <tr>
                                    <th class="py-2 pr-3 font-medium">Plan</th>
                                    <th class="py-2 pr-3 font-medium">Family size</th>
                                    <th class="py-2 pr-3 font-medium">Qty</th>
                                    <th class="py-2 pr-3 font-medium">Interval</th>
                                    <th class="py-2 pr-3 font-medium">Auto renew</th>
                                    <th class="py-2 pr-3 font-medium">Unit</th>
                                    <th class="py-2 pr-3 font-medium">Line</th>
                                    <th class="py-2 font-medium"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(row, index) in rows" :key="index">
                                    <tr class="border-b border-slate-100">
                                        <td class="py-2 pr-3">
                                            {{-- Options are Blade-rendered (not Alpine x-for) so saved plan_ids preselect correctly. --}}
                                            <select
                                                class="w-full min-w-[16rem] rounded-xl border-slate-200 shadow-sm"
                                                :name="`plan_quantities[${index}][plan_id]`"
                                                x-model.number="row.plan_id"
                                                @change="onPlanChange(row)"
                                            >
                                                <option value="0">Select a plan…</option>
                                                @foreach ($plans as $plan)
                                                    <option value="{{ (int) $plan->id }}">{{ $plan->code }} — {{ $plan->name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td class="py-2 pr-3">
                                            <template x-if="isFamilyPlan(row)">
                                                <select
                                                    class="w-44 rounded-xl border-slate-200 shadow-sm"
                                                    :name="`plan_quantities[${index}][family_size]`"
                                                    x-model.number="row.family_size"
                                                >
                                                    <template x-for="opt in familyOptions(row)" :key="opt.size">
                                                        <option :value="opt.size" x-text="opt.label"></option>
                                                    </template>
                                                </select>
                                            </template>
                                            <template x-if="!isFamilyPlan(row)">
                                                <span class="text-xs text-slate-400">—</span>
                                            </template>
                                        </td>
                                        <td class="py-2 pr-3">
                                            <input
                                                type="number"
                                                min="0"
                                                max="100000"
                                                class="w-28 rounded-xl border-slate-200 shadow-sm"
                                                :name="`plan_quantities[${index}][qty]`"
                                                x-model.number="row.qty"
                                            >
                                        </td>
                                        <td class="py-2 pr-3">
                                            <select
                                                class="w-36 rounded-xl border-slate-200 shadow-sm"
                                                :name="`plan_quantities[${index}][billing_interval]`"
                                                x-model="row.billing_interval"
                                                @change="onIntervalChange(row)"
                                            >
                                                <option value="yearly">Yearly</option>
                                                <option value="monthly">Monthly</option>
                                                <option value="onetime">One-time</option>
                                            </select>
                                        </td>
                                        <td class="py-2 pr-3">
                                            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                                <input type="hidden" :name="`plan_quantities[${index}][auto_renew]`" value="0">
                                                <input
                                                    type="checkbox"
                                                    class="rounded border-slate-300 text-[color:var(--hero-primary)] focus:ring-[color:var(--hero-primary)]"
                                                    :name="`plan_quantities[${index}][auto_renew]`"
                                                    value="1"
                                                    x-model="row.auto_renew"
                                                    :disabled="row.billing_interval === 'onetime'"
                                                >
                                                <span x-text="row.billing_interval === 'onetime' ? 'N/A' : 'Yes'"></span>
                                            </label>
                                        </td>
                                        <td class="py-2 pr-3 text-slate-700" x-text="'$' + unitPrice(row).toFixed(2)"></td>
                                        <td class="py-2 pr-3 font-medium text-slate-900" x-text="'$' + lineTotal(row).toFixed(2)"></td>
                                        <td class="py-2 text-right">
                                            <button
                                                type="button"
                                                class="text-sm font-semibold text-rose-600 hover:underline"
                                                x-show="rows.length > 1"
                                                @click="removeRow(index)"
                                            >Remove</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <button type="button" class="text-sm font-semibold text-[color:var(--hero-primary)] hover:underline" @click="addRow()">+ Add plan</button>
                        <button type="submit" class="rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white">Save plans</button>
                    </div>
                </form>
            @else
                <ul class="list-disc space-y-1 pl-5 text-sm text-slate-700">
                    @forelse(($request->plan_quantities ?? []) as $line)
                        @php
                            $lineInterval = strtolower((string) ($line['billing_interval'] ?? $request->billing_cycle ?: 'yearly'));
                            $lineAutoRenew = array_key_exists('auto_renew', $line)
                                ? (bool) $line['auto_renew']
                                : $lineInterval !== 'onetime';
                            $lineFamilySize = isset($line['family_size']) ? (int) $line['family_size'] : null;
                        @endphp
                        <li>
                            {{ $line['code'] ?? ('Plan #'.($line['plan_id'] ?? '—')) }}
                            — {{ $line['name'] ?? '' }}
                            × {{ $line['qty'] ?? 0 }}
                            @if ($lineFamilySize)
                                · family of {{ $lineFamilySize }}
                            @endif
                            · {{ $lineInterval }}
                            · auto renew {{ $lineAutoRenew ? 'yes' : 'no' }}
                            @ ${{ number_format((float) ($line['unit_price'] ?? 0), 2) }}
                            = ${{ number_format((float) ($line['line_total'] ?? 0), 2) }}
                        </li>
                    @empty
                        <li>No plans selected.</li>
                    @endforelse
                </ul>
                <div class="text-sm text-slate-700">
                    Subtotal ${{ number_format((float) $request->subtotal, 2) }}
                    · Tax ${{ number_format((float) $request->tax_amount, 2) }}
                    · Total ${{ number_format((float) $request->total_amount, 2) }}
                </div>
            @endif
        </div>

        @if ($canConvertInvoice || $request->converted_company_id)
            <div class="hero-portal-panel space-y-3 p-6">
                <h2 class="text-sm font-semibold text-slate-900">Convert to invoice</h2>
                @if ($request->converted_company_id)
                    <p class="text-sm text-slate-600">
                        This lead already has invoice <span class="font-medium text-slate-900">{{ $request->invoice_number }}</span>
                        on
                        <a href="{{ route('admin.companies.show', $request->converted_company_id) }}" class="font-semibold text-[color:var(--hero-primary)] hover:underline">{{ $request->convertedCompany?->name ?? 'the company portal' }}</a>.
                    </p>
                @else
                    <p class="text-sm text-slate-600">Creates the company portal and a due invoice, then opens the invoice so you can send it to the company or download the PDF. Email is not sent until you choose Send invoice.</p>
                    <form
                        method="POST"
                        action="{{ route('admin.organization-enrollment-requests.convert-invoice', $request) }}"
                        data-swal-title="Convert lead to invoice?"
                        data-swal-confirm="Create the company portal and invoice, then open it for send/download? No email is sent yet."
                        data-swal-confirm-text="Yes, create invoice"
                        data-swal-cancel-text="Cancel"
                    >
                        @csrf
                        <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white">Convert lead to invoice</button>
                    </form>
                @endif
            </div>
        @endif

        <div class="hero-portal-panel space-y-4 p-6">
            <h2 class="text-sm font-semibold text-slate-900">Assign salesperson (commission)</h2>
            <form method="POST" action="{{ route('admin.organization-enrollment-requests.assign-partner', $request) }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                @csrf
                <div class="flex-1">
                    <label class="block text-sm font-medium text-slate-700" for="salesperson_user_id">Salesperson</label>
                    <select id="salesperson_user_id" name="salesperson_user_id" class="mt-1 w-full rounded-xl border-slate-200 shadow-sm">
                        <option value="">— Unassigned —</option>
                        @foreach($salespeople as $salesperson)
                            <option value="{{ $salesperson->id }}" @selected((int) $selectedSalespersonUserId === (int) $salesperson->id)>{{ $salesperson->name }} ({{ $salesperson->email }})</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white">Save assignment</button>
            </form>
        </div>
    </div>

    <script>
        function orgLeadPlans({ billingCycle, rows, plans, canEdit }) {
            const taxRate = {{ (float) \App\Support\TcaTax::configuredRate() }};
            const defaultInterval = ['yearly', 'monthly', 'onetime'].includes(billingCycle) ? billingCycle : 'yearly';
            const emptyRow = () => ({
                plan_id: 0,
                qty: 0,
                family_size: null,
                billing_interval: defaultInterval,
                auto_renew: defaultInterval !== 'onetime',
                unit_price: 0,
            });

            return {
                billingCycle: defaultInterval,
                rows: Array.isArray(rows) && rows.length ? rows : [emptyRow()],
                plans: plans || [],
                canEdit: !!canEdit,
                addRow() {
                    this.rows.push(emptyRow());
                },
                removeRow(index) {
                    if (this.rows.length <= 1) return;
                    this.rows.splice(index, 1);
                },
                onIntervalChange(row) {
                    if (row.billing_interval === 'onetime') {
                        row.auto_renew = false;
                    }
                },
                onPlanChange(row) {
                    const plan = this.planFor(row);
                    if (plan?.is_family) {
                        const first = plan.family_options?.[0]?.size || 4;
                        if (!row.family_size || !plan.family_options.some((opt) => Number(opt.size) === Number(row.family_size))) {
                            row.family_size = first;
                        }
                    } else {
                        row.family_size = null;
                    }
                },
                planFor(row) {
                    return this.plans.find((plan) => Number(plan.id) === Number(row.plan_id)) || null;
                },
                isFamilyPlan(row) {
                    return !!this.planFor(row)?.is_family;
                },
                familyOptions(row) {
                    return this.planFor(row)?.family_options || [];
                },
                rowInterval(row) {
                    const interval = String(row.billing_interval || this.billingCycle || 'yearly');
                    return ['yearly', 'monthly', 'onetime'].includes(interval) ? interval : 'yearly';
                },
                unitPrice(row) {
                    const plan = this.planFor(row);
                    if (!plan) {
                        return Number(row.unit_price || 0);
                    }
                    if (plan.is_family) {
                        const size = Number(row.family_size || plan.family_options?.[0]?.size || 4);
                        const opt = (plan.family_options || []).find((o) => Number(o.size) === size);
                        if (opt) {
                            return this.rowInterval(row) === 'monthly'
                                ? Number(opt.price_monthly || 0)
                                : Number(opt.price_yearly || 0);
                        }
                    }
                    return this.rowInterval(row) === 'monthly'
                        ? Number(plan.price_monthly || 0)
                        : Number(plan.price_yearly || 0);
                },
                lineTotal(row) {
                    return this.unitPrice(row) * Math.max(0, Number(row.qty || 0));
                },
                get subtotal() {
                    return this.rows.reduce((sum, row) => sum + this.lineTotal(row), 0);
                },
                get estimatedTotal() {
                    return this.subtotal * (1 + taxRate);
                },
            };
        }
    </script>
</x-portal-layout>
