<x-portal-layout>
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

        @include('admin.organization-enrollment-requests.partials.plan-editor', [
            'enrollmentLead' => $request,
            'plans' => $plans,
            'canEditPlans' => $canEditPlans,
            'unpaidInvoice' => $unpaidInvoice ?? null,
            'formAction' => route('admin.organization-enrollment-requests.plans', $request),
            'saveLabel' => ! empty($unpaidInvoice) ? 'Save enrollment' : 'Save plans',
            'editorHint' => ! empty($unpaidInvoice)
                ? 'This enrollment is unpaid. Change the plans and employee counts, then save. The unpaid invoice updates to match.'
                : 'Adjust plan selections and employee counts, then save before converting to an invoice.',
            'taxRate' => \App\Support\TcaTax::rate($request->convertedCompany),
        ])

        @if ($canConvertInvoice || $request->converted_company_id)
            <div class="hero-portal-panel space-y-3 p-6">
                <h2 class="text-sm font-semibold text-slate-900">Convert to invoice</h2>
                @if ($request->converted_company_id)
                    <p class="text-sm text-slate-600">
                        This lead already has invoice <span class="font-medium text-slate-900">{{ $request->invoice_number }}</span>
                        on
                        <a href="{{ route('admin.companies.show', $request->converted_company_id) }}" class="font-semibold text-[color:var(--hero-primary)] hover:underline">{{ $request->convertedCompany?->name ?? 'the company portal' }}</a>.
                        @if (! empty($unpaidInvoice))
                            Plans and employee counts stay editable until payment.
                            <a href="{{ route('admin.companies.show', ['company' => $request->converted_company_id, 'panel' => 'enrollment']) }}" class="font-semibold text-[color:var(--hero-primary)] hover:underline">Edit enrollment</a>.
                        @endif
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
</x-portal-layout>
