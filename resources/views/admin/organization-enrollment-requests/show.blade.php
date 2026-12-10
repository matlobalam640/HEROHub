<x-portal-layout>
    <div class="w-full max-w-none space-y-6">
        <div>
            <a href="{{ route('admin.organization-enrollment-requests.index') }}" class="text-sm font-semibold text-[color:var(--hero-primary)] hover:underline">← Back to leads</a>
            <h1 class="mt-2 text-2xl font-semibold text-slate-900">{{ $request->company_name }}</h1>
            <p class="text-sm text-slate-600">Reference {{ $request->reference }} · {{ str_replace('_', ' ', $request->segment) }}</p>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
        @endif

        <div class="hero-portal-panel space-y-4 p-6 text-sm">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                <div><div class="text-slate-500">Contact</div><div class="font-medium">{{ $request->contact_name }} @if($request->contact_position)( {{ $request->contact_position }} )@endif</div></div>
                <div><div class="text-slate-500">Email / phone</div><div class="font-medium">{{ $request->contact_email }} · {{ $request->contact_phone }}</div></div>
                <div><div class="text-slate-500">Employees</div><div class="font-medium">{{ $request->employee_count }}</div></div>
                <div><div class="text-slate-500">Billing</div><div class="font-medium capitalize">{{ $request->billing_cycle }}</div></div>
                <div><div class="text-slate-500">Payment</div><div class="font-medium capitalize">{{ $request->payment_status }} · ${{ number_format((float) $request->total_amount, 2) }}</div></div>
                <div><div class="text-slate-500">Status</div><div class="font-medium capitalize">{{ str_replace('_', ' ', $request->status) }}</div></div>
            </div>

            @if(is_array($request->plan_quantities) && count($request->plan_quantities))
                <div>
                    <div class="mb-2 font-semibold text-slate-900">Plans</div>
                    <ul class="list-disc space-y-1 pl-5 text-slate-700">
                        @foreach($request->plan_quantities as $line)
                            <li>{{ $line['code'] ?? ('Plan #'.($line['plan_id'] ?? '—')) }} × {{ $line['qty'] ?? 0 }} @ ${{ number_format((float) ($line['unit_price'] ?? 0), 2) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <div class="hero-portal-panel space-y-4 p-6">
            <h2 class="text-sm font-semibold text-slate-900">Assign salesperson (commission)</h2>
            <form method="POST" action="{{ route('admin.organization-enrollment-requests.assign-partner', $request) }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                @csrf
                <div class="flex-1">
                    <label class="block text-sm font-medium text-slate-700" for="partner_id">Partner / salesperson</label>
                    <select id="partner_id" name="partner_id" class="mt-1 w-full rounded-xl border-slate-200 shadow-sm">
                        <option value="">— Unassigned —</option>
                        @foreach($partners as $partner)
                            <option value="{{ $partner->id }}" @selected((int) $request->partner_id === (int) $partner->id)>{{ $partner->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white">Save assignment</button>
            </form>
        </div>
    </div>
</x-portal-layout>
