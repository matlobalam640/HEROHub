<x-portal-layout>
    <div class="space-y-6">
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Admin · Customers</div>
                    <h1 class="hero-dispatch-hero__title">Historical members</h1>
                    <p class="hero-dispatch-hero__lead">
                        Previous HERO members imported from QuickBooks. Listed as inactive without overriding active portal memberships.
                        When someone buys again on the new platform, their historical record links and can show as reactivated.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @role('admin')
                        <a href="{{ route('admin.historical-members.import') }}"
                           class="rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:opacity-95">
                            Import QuickBooks CSV
                        </a>
                    @endrole
                </div>
            </div>
        </div>

        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                {{ session('status') }}
            </div>
        @endif

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Total</div>
                <div class="mt-1 text-xl font-bold text-slate-900">{{ number_format($stats['total']) }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Inactive</div>
                <div class="mt-1 text-xl font-bold text-slate-900">{{ number_format($stats['inactive']) }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reactivated</div>
                <div class="mt-1 text-xl font-bold text-emerald-700">{{ number_format($stats['reactivated']) }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">With email</div>
                <div class="mt-1 text-xl font-bold text-slate-900">{{ number_format($stats['with_email']) }}</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">No email</div>
                <div class="mt-1 text-xl font-bold text-amber-700">{{ number_format($stats['without_email']) }}</div>
            </div>
        </div>

        <div class="hero-portal-panel overflow-hidden">
            <div class="border-b border-slate-100 px-4 py-4 sm:px-6">
                <form method="GET" action="{{ route('admin.historical-members.index') }}" class="flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-end lg:justify-between">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 flex-1">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Category</label>
                            <select name="category" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                                @foreach ($categories as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['category'] ?? '') === $value || (($filters['category'] ?? '') === '' && $value === 'all'))>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Previous plan</label>
                            <select name="plan_code" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                                <option value="">All plans</option>
                                @foreach ($planCodes as $code)
                                    <option value="{{ $code }}" @selected(($filters['plan_code'] ?? '') === $code)>{{ $code }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Status</label>
                            <select name="status" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                                <option value="all" @selected(($filters['status'] ?? 'all') === 'all' || ($filters['status'] ?? '') === '')>All statuses</option>
                                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                                <option value="reactivated" @selected(($filters['status'] ?? '') === 'reactivated')>Reactivated</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Email</label>
                            <select name="has_email" class="mt-1 w-full rounded-xl border border-slate-200 text-sm">
                                <option value="" @selected(($filters['has_email'] ?? '') === '')>All</option>
                                <option value="yes" @selected(($filters['has_email'] ?? '') === 'yes')>Has email</option>
                                <option value="no" @selected(($filters['has_email'] ?? '') === 'no')>Missing email</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search name, email, phone, company…"
                               class="min-w-[14rem] flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        <button type="submit" class="rounded-xl bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-200">Filter</button>
                        <a href="{{ route('admin.historical-members.index') }}" class="rounded-xl px-3 py-2 text-sm font-semibold text-slate-600 hover:text-hero-primary">Reset</a>
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Member</th>
                            <th class="px-4 py-3">Previous plan</th>
                            <th class="px-4 py-3">Category</th>
                            <th class="px-4 py-3">Last purchase</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Portal link</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            <tr>
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.historical-members.show', $row) }}" class="font-semibold text-hero-primary hover:underline">
                                        {{ $row->full_name ?: '—' }}
                                    </a>
                                    <div class="text-xs text-slate-500">{{ $row->email ?: 'No email' }}</div>
                                    @if ($row->phone)
                                        <div class="text-xs text-slate-500">{{ $row->phone }}</div>
                                    @endif
                                    @if ($row->company_name)
                                        <div class="text-xs text-slate-500">{{ $row->company_name }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $row->last_plan_code ?: '—' }}</div>
                                    <div class="max-w-xs truncate text-xs text-slate-500" title="{{ $row->last_product }}">{{ $row->last_product ?: '—' }}</div>
                                </td>
                                <td class="px-4 py-3">{{ $row->categoryLabel() }}</td>
                                <td class="px-4 py-3">
                                    <div>{{ optional($row->last_purchase_on)->format('M j, Y') ?? '—' }}</div>
                                    <div class="text-xs text-slate-500">{{ $row->membership_transaction_count }} membership txn(s)</div>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($row->status === 'reactivated')
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Reactivated</span>
                                    @else
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700">Inactive</span>
                                    @endif
                                    @if ($row->deleted_in_quickbooks)
                                        <div class="mt-1 text-xs text-amber-700">Deleted in QB</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">
                                    @if ($row->matchedUser)
                                        <a href="{{ route('portal.customers.show', $row->matchedUser) }}" class="font-semibold text-hero-primary hover:underline">
                                            {{ $row->matchedUser->name }}
                                        </a>
                                        <div>Existing account</div>
                                    @elseif ($row->email)
                                        <span class="text-slate-500">No portal account yet</span>
                                    @else
                                        <span class="text-amber-700">Needs email</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-slate-500">
                                    No historical members yet.
                                    @role('admin')
                                        <a href="{{ route('admin.historical-members.import') }}" class="font-semibold text-hero-primary hover:underline">Import the QuickBooks CSV</a>
                                    @endrole
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($rows->hasPages())
                <div class="border-t border-slate-100 px-4 py-3">{{ $rows->links() }}</div>
            @endif
        </div>
    </div>
</x-portal-layout>
