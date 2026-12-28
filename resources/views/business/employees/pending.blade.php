<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-sm font-medium text-hero-primary">Business / Corporate</div>
                <h1 class="font-display mt-1 text-2xl font-semibold tracking-tight text-slate-900">Add Employee</h1>
                <p class="mt-1 text-sm text-slate-600">{{ $company->name }} — prepaid seats from your website purchase activate immediately at no charge. Extra seats go to the cart for payment. Employees do not get portal logins; download membership cards from the roster.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('business.employees.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary">View employees</a>
                <a href="{{ route('business.portal') }}" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm hover:border-hero-primary">← Portal</a>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        @include('companies.partials.plan-employee-csvs', [
            'planEmployeeCsvs' => $planEmployeeCsvs ?? [],
            'downloadZipRoute' => route('business.employees.plan-csvs.zip'),
            'downloadRoute' => fn (string $key) => route('business.employees.plan-csvs.show', $key),
            'uploadRoute' => route('business.employees.plan-csvs.import'),
        ])

        @php
            $availablePrepaid = ($prepaidInventory ?? collect())->filter(fn ($seat) => $seat->remaining() > 0);
        @endphp
        @if($availablePrepaid->isNotEmpty())
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-950">
                <div class="font-semibold">Prepaid seats available</div>
                <ul class="mt-2 space-y-1">
                    @foreach($availablePrepaid as $seat)
                        <li>
                            {{ $seat->plan?->portalSelectLabel() ?? $seat->plan?->name ?? ('Plan #'.$seat->plan_id) }}
                            · {{ ucfirst($seat->billing_interval) }}
                            · <strong>{{ $seat->remaining() }}</strong> remaining
                            ({{ $seat->used_qty }}/{{ $seat->purchased_qty }} used)
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-xs text-emerald-800">Choosing a plan with remaining prepaid seats activates the employee immediately — no cart payment.</p>
            </div>
        @endif

        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Employees added beyond prepaid seats appear in the cart below and require payment before coverage starts. Business employees do not receive portal accounts — use <strong>Download card</strong> on the roster for membership cards.
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="overflow-visible rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm lg:col-span-2">
                <h2 class="text-sm font-semibold text-slate-900">Add employee</h2>
                <form method="POST" action="{{ route('business.employees.drafts.store') }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 overflow-visible">
                    @csrf
                    <input name="first_name" required value="{{ old('first_name') }}" placeholder="First name" class="rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    <input name="last_name" required value="{{ old('last_name') }}" placeholder="Last name" class="rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    <div class="sm:col-span-2">
                        <label class="text-xs font-medium text-slate-600">Date of birth (optional)</label>
                        <x-hero-date-input
                            name="date_of_birth"
                            :value="old('date_of_birth')"
                            :max-date="now()->toDateString()"
                            placeholder="Select date or type YYYY-MM-DD"
                            class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary"
                        />
                        <p class="mt-1 text-xs text-slate-500">Click the field to open the calendar, or type a date like 1990-05-15.</p>
                    </div>
                    <input name="email" type="email" value="{{ old('email') }}" placeholder="Email (optional)" class="rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary sm:col-span-2">
                    <input name="phone" value="{{ old('phone') }}" required placeholder="Phone (required)" class="rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary sm:col-span-2">
                    <input name="position" value="{{ old('position') }}" placeholder="Position (optional)" class="rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    <input name="duty_station" value="{{ old('duty_station') }}" placeholder="Duty station (optional)" class="rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                    <div class="sm:col-span-2">
                        <label class="text-xs font-medium text-slate-600">Arrival date / plan start (optional)</label>
                        <x-hero-date-input
                            name="arrival_date"
                            :value="old('arrival_date')"
                            placeholder="Select arrival date or type YYYY-MM-DD"
                            class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary"
                        />
                        <p class="mt-1 text-xs text-slate-500">For short-term plans paid before arriving in Haiti — coverage starts on this date. Leave blank to start today (prepaid) or on the payment date (cart).</p>
                    </div>
                    <div>
                        <x-plan-select
                            :plans="$plans"
                            name="plan_id"
                            label="Plan"
                            :value="$preferredPlanId"
                            required
                            placeholder="Select a plan"
                            search-placeholder="Search plans…"
                        />
                    </div>
                    <div>
                        <label class="text-xs font-medium text-slate-600">Billing interval</label>
                        <select name="billing_interval" required class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-hero-primary focus:ring-hero-primary">
                            <option value="yearly" @selected(($preferredInterval ?? 'yearly') === 'yearly')>Yearly</option>
                            <option value="monthly" @selected(($preferredInterval ?? '') === 'monthly')>Monthly</option>
                            <option value="onetime" @selected(($preferredInterval ?? '') === 'onetime')>One-time</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="rounded-lg bg-hero-primary px-4 py-2 text-sm font-semibold text-white hover:bg-hero-primary-hover">Add employee</button>
                    </div>
                </form>
            </div>

            <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Overage cart</h2>
                <p class="mt-1 text-xs text-slate-500">Only seats beyond your prepaid website purchase.</p>
                <dl class="mt-4 space-y-2 text-sm text-slate-700">
                    <div class="flex justify-between"><dt>Extra employees</dt><dd>{{ $cart['count'] }}</dd></div>
                    <div class="flex justify-between"><dt>Interval</dt><dd>{{ $cart['interval'] ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt>Subtotal</dt><dd>${{ number_format($cart['base'], 2) }}</dd></div>
                    <div class="flex justify-between"><dt>{{ $cart['tax_label'] ?? 'Tax' }}</dt><dd>${{ number_format($cart['tax'], 2) }}</dd></div>
                    @if(! empty($cart['exempt']))
                        <p class="text-xs font-semibold text-emerald-700">TCA waived — tax-exempt organization</p>
                    @endif
                    <div class="flex justify-between border-t border-slate-100 pt-2 font-semibold text-slate-900">
                        <dt>Total due</dt><dd>${{ number_format($cart['total'], 2) }}</dd>
                    </div>
                </dl>
                @if ($cart['count'] > 0)
                    <a href="{{ route('business.plan-checkout.show') }}"
                       class="mt-4 inline-flex w-full items-center justify-center rounded-xl bg-hero-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-hero-primary-hover">
                        Pay &amp; activate extras
                    </a>
                @else
                    <p class="mt-4 text-xs text-slate-500">No overage seats — prepaid activations do not appear here.</p>
                @endif
            </div>
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-900">Overage draft roster</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Employee</th>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Arrival / start</th>
                            <th class="px-4 py-3">Interval</th>
                            <th class="px-4 py-3">Line (incl. tax)</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($cart['lines'] as $line)
                            @php
                                $draft = $line['draft'];
                            @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $draft->fullName() }}</div>
                                    <div class="text-xs text-slate-500">{{ $draft->email }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ $draft->plan?->name ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $draft->arrival_date?->format('Y-m-d') ?? '— (pay date)' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $draft->billing_interval }}</td>
                                <td class="px-4 py-3 font-mono text-xs">${{ number_format($line['total'], 2) }}</td>
                                <td class="px-4 py-3 text-right">
                                    <form method="POST"
                                          action="{{ route('business.employees.drafts.destroy', $draft) }}"
                                          data-swal-confirm="Remove {{ $draft->fullName() }} from the pending drafts list? This cannot be undone."
                                          data-swal-title="Remove employee draft?"
                                          data-swal-confirm-text="Yes, remove"
                                          data-swal-cancel-text="Cancel">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-red-700 hover:underline">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-slate-500">No draft employees yet. Add employees above, then pay the cart.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</x-portal-layout>
