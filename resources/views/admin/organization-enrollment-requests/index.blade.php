<x-portal-layout>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Org enrollment leads</h1>
                <p class="mt-1 text-sm text-slate-600">Website and portal Small Business / Corporate enrollments. Assign a salesperson for commissions.</p>
            </div>
            <a href="{{ route('admin.organization-enrollment-requests.create') }}" class="inline-flex items-center justify-center rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white">Create lead</a>
            <x-listing-search
                :action="route('admin.organization-enrollment-requests.index')"
                :value="$search ?? ''"
                placeholder="Search reference, company, contact…"
                :preserve="['status' => $status ?? null, 'segment' => $segment ?? null]"
            />
        </div>

        <div class="hero-portal-panel overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <x-listing-sort-th label="Reference" column="reference" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Company" column="company" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Segment" column="segment" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Contact" column="contact" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Payment" column="payment" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Status" column="status" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <th class="px-4 py-3">Salesperson</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($rows as $row)
                            <tr>
                                <td class="px-4 py-3 font-mono text-xs">
                                    <a href="{{ route('admin.organization-enrollment-requests.show', $row) }}" class="font-semibold text-hero-primary hover:underline">
                                        {{ $row->reference }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 font-medium text-slate-900">
                                    <a href="{{ route('admin.organization-enrollment-requests.show', $row) }}" class="font-semibold text-hero-primary hover:underline">
                                        {{ $row->company_name }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 capitalize">{{ str_replace('_', ' ', $row->segment) }}</td>
                                <td class="px-4 py-3">
                                    <div>{{ $row->contact_name }}</div>
                                    <div class="text-xs text-slate-500">{{ $row->contact_email }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-800">
                                        @if ($row->payment_preference === 'wire')
                                            Wire / Check
                                        @elseif ($row->payment_preference === 'card')
                                            Card
                                        @else
                                            —
                                        @endif
                                    </div>
                                    <div class="capitalize text-xs text-slate-500">{{ str_replace('_', ' ', (string) $row->payment_status) }}</div>
                                    <div class="text-xs text-slate-500">${{ number_format((float) $row->total_amount, 2) }}</div>
                                </td>
                                <td class="px-4 py-3 capitalize">{{ str_replace('_', ' ', $row->status) }}</td>
                                <td class="px-4 py-3">{{ $row->partner?->name ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-500">No organization enrollment leads yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex flex-col gap-3 border-t border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                <x-listing-per-page :default="$perPageDefault ?? 25" :paginator="$rows" />
                @if($rows->hasPages())
                    <div>{{ $rows->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-portal-layout>
