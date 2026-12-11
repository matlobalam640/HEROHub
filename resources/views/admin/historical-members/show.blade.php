<x-portal-layout>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <a href="{{ route('admin.historical-members.index') }}" class="text-sm font-semibold text-hero-primary hover:underline">← Historical members</a>
                <h1 class="mt-2 text-2xl font-semibold text-slate-900">{{ $member->full_name ?: 'Historical member' }}</h1>
                <p class="mt-1 text-sm text-slate-600">Imported from QuickBooks · classified as {{ strtolower($member->statusLabel()) }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($member->status === 'reactivated')
                    <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">Reactivated</span>
                @else
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">Inactive</span>
                @endif
                @if ($newsletterSent ?? false)
                    <span class="rounded-full bg-sky-100 px-3 py-1 text-xs font-semibold text-sky-800">Newsletter sent</span>
                @endif
                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">{{ $member->categoryLabel() }}</span>
                @role('admin')
                    <form method="POST"
                          action="{{ route('admin.historical-members.destroy', $member) }}"
                          data-swal-confirm="Delete {{ $member->full_name ?: ($member->email ?: 'this historical member') }}? Purchase history for this record will also be removed. This cannot be undone."
                          data-swal-title="Delete historical member?"
                          data-swal-confirm-text="Yes, delete"
                          data-swal-cancel-text="Cancel">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="from_show" value="1">
                        <button type="submit" class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                            Delete
                        </button>
                    </form>
                @endrole
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div class="hero-portal-panel overflow-hidden lg:col-span-1">
                <div class="hero-panel-header border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-900">Contact</div>
                <dl class="space-y-3 px-5 py-4 text-sm">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Email</dt>
                        <dd class="mt-0.5 text-slate-900">{{ $member->email ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Phone</dt>
                        <dd class="mt-0.5 text-slate-900">{{ $member->phone ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Company</dt>
                        <dd class="mt-0.5 text-slate-900">{{ $member->company_name ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Sales rep</dt>
                        <dd class="mt-0.5 text-slate-900">{{ $member->sales_rep ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Portal account</dt>
                        <dd class="mt-0.5 text-slate-900">
                            @if ($member->matchedUser)
                                <a href="{{ route('portal.customers.show', $member->matchedUser) }}" class="font-semibold text-hero-primary hover:underline">
                                    {{ $member->matchedUser->name }} ({{ $member->matchedUser->email }})
                                </a>
                                @if ($hasActivePortalMembership)
                                    <div class="mt-1 text-xs text-emerald-700">Has an active membership on the new portal</div>
                                @endif
                            @else
                                <span class="text-slate-500">Not linked — no matching portal login</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>

            <div class="hero-portal-panel overflow-hidden lg:col-span-2">
                <div class="hero-panel-header border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-900">Previous membership summary</div>
                <dl class="grid grid-cols-1 gap-4 px-5 py-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Last plan</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">{{ $member->last_plan_code ?: '—' }}</dd>
                        <dd class="text-xs text-slate-500">{{ $member->last_product }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Last amount</dt>
                        <dd class="mt-0.5 text-slate-900">
                            {{ $member->last_amount !== null ? '$'.number_format((float) $member->last_amount, 2) : '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">First purchase</dt>
                        <dd class="mt-0.5 text-slate-900">{{ optional($member->first_purchase_on)->format('M j, Y') ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Last purchase</dt>
                        <dd class="mt-0.5 text-slate-900">{{ optional($member->last_purchase_on)->format('M j, Y') ?? '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">All previous plan codes</dt>
                        <dd class="mt-0.5 text-slate-900">
                            {{ ! empty($member->previous_plan_codes) ? implode(', ', $member->previous_plan_codes) : '—' }}
                        </dd>
                    </div>
                </dl>
            </div>
        </div>

        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header border-b border-slate-100 px-5 py-3 text-sm font-semibold text-slate-900">
                Purchase history ({{ $member->purchases->count() }})
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Plan</th>
                            <th class="px-4 py-3">Category</th>
                            <th class="px-4 py-3">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($member->purchases as $purchase)
                            <tr>
                                <td class="px-4 py-3 whitespace-nowrap">{{ optional($purchase->transaction_on)->format('Y-m-d') ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    <div class="max-w-xl text-slate-900">{{ $purchase->product_full_name ?: '—' }}</div>
                                    @if ($purchase->description)
                                        <div class="mt-0.5 max-w-xl truncate text-xs text-slate-500" title="{{ $purchase->description }}">{{ $purchase->description }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">{{ $purchase->plan_code ?: '—' }}</td>
                                <td class="px-4 py-3 capitalize">{{ str_replace('_', ' ', (string) $purchase->category) }}</td>
                                <td class="px-4 py-3">
                                    {{ $purchase->amount !== null ? '$'.number_format((float) $purchase->amount, 2) : '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-slate-500">No purchase rows stored.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-portal-layout>
