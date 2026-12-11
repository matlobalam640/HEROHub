@php
    $pageIds = $rows->getCollection()
        ->filter(fn ($row) => filled($row->email))
        ->pluck('id')
        ->values()
        ->all();
    $filterKey = http_build_query([
        'q' => $filters['q'] ?? '',
        'category' => $filters['category'] ?? '',
        'plan_code' => $filters['plan_code'] ?? '',
        'status' => $filters['status'] ?? '',
        'has_email' => $filters['has_email'] ?? '',
    ]);
    $hasMoreThanPage = (int) $filteredEmailCount > count($pageIds);
@endphp
<x-portal-layout>
    <div
        class="space-y-6"
        @role('admin')
            x-data="historicalMemberSelection({
                pageIds: @js($pageIds),
                filteredEmailCount: {{ (int) $filteredEmailCount }},
                filterKey: @js($filterKey),
                selectAllFromUrl: @js(request()->boolean('select_all')),
            })"
        @endrole
    >
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Admin · Customers</div>
                    <h1 class="hero-dispatch-hero__title">Historical members</h1>
                    <p class="hero-dispatch-hero__lead">
                        Previous HERO members imported from QuickBooks (email required). Listed as inactive without overriding active portal memberships.
                        <strong>Reactivated</strong> means that same email already has an <em>active</em> membership on this portal.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @role('admin')
                        <a href="{{ route('admin.historical-members.import') }}"
                           class="rounded-xl border border-white/30 bg-white/10 px-4 py-2.5 text-sm font-semibold text-white hover:bg-white/20">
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

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                {{ $errors->first() }}
            </div>
        @endif

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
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
                <div class="mt-1 text-[11px] leading-snug text-slate-500">Email already has an active portal membership</div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-500">Linked portal account</div>
                <div class="mt-1 text-xl font-bold text-slate-900">{{ number_format($stats['linked_existing']) }}</div>
                <div class="mt-1 text-[11px] leading-snug text-slate-500">Matched by email (active or not)</div>
            </div>
        </div>

        <div class="hero-portal-panel overflow-hidden">
            <div class="border-b border-slate-100 px-4 py-4 sm:px-6">
                <form method="GET" action="{{ route('admin.historical-members.index') }}" class="flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-end lg:justify-between">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 flex-1">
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
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if (! empty($listingSort['sort']))
                            <input type="hidden" name="sort" value="{{ $listingSort['sort'] }}">
                        @endif
                        @if (! empty($listingSort['direction']))
                            <input type="hidden" name="direction" value="{{ $listingSort['direction'] }}">
                        @endif
                        @if (request()->filled('per_page'))
                            <input type="hidden" name="per_page" value="{{ request('per_page') }}">
                        @endif
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search name, email, phone, company…"
                               class="min-w-[14rem] flex-1 rounded-xl border border-slate-200 px-3 py-2 text-sm">
                        <button type="submit" class="rounded-xl bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-200">Filter</button>
                        <a href="{{ route('admin.historical-members.index') }}" class="rounded-xl px-3 py-2 text-sm font-semibold text-slate-600 hover:text-hero-primary">Reset</a>
                    </div>
                </form>
            </div>

            @role('admin')
                <div class="flex flex-col gap-3 border-b border-slate-100 bg-slate-50/80 px-4 py-3 sm:px-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="text-sm text-slate-700">
                            <span x-show="canSend" x-cloak>
                                <strong class="tabular-nums" x-text="countLabel"></strong>
                                <span x-text="selectFiltered ? 'matching filter (all pages, with email)' : 'selected on this page'"></span>
                            </span>
                            <span x-show="!canSend">
                                Use filters, then select the whole matching list (not just this page) before sending a newsletter.
                            </span>
                            <button type="button" class="ml-2 text-xs font-semibold text-slate-500 hover:underline" x-show="canSend" x-cloak @click="clearSelection()">Clear</button>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($filteredEmailCount > 0)
                                <button
                                    type="button"
                                    class="rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 hover:bg-slate-50"
                                    @click="chooseFiltered()"
                                    :class="selectFiltered ? 'ring-2 ring-[color:var(--hero-primary)] border-[color:var(--hero-primary)]' : ''"
                                >
                                    Select all {{ number_format($filteredEmailCount) }} matching filter
                                </button>
                            @endif
                            <form method="POST" action="{{ route('admin.historical-members.newsletter') }}" class="shrink-0">
                                @csrf
                                <input type="hidden" name="selection_mode" :value="selectFiltered ? 'filtered' : 'ids'">
                                <template x-for="id in selected" :key="id">
                                    <input type="hidden" name="ids[]" :value="id">
                                </template>
                                <input type="hidden" name="q" value="{{ $filters['q'] ?? '' }}">
                                <input type="hidden" name="category" value="{{ $filters['category'] ?? '' }}">
                                <input type="hidden" name="plan_code" value="{{ $filters['plan_code'] ?? '' }}">
                                <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}">
                                <input type="hidden" name="has_email" value="{{ $filters['has_email'] ?? '' }}">
                                <button type="submit"
                                        class="rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:opacity-95 disabled:cursor-not-allowed disabled:opacity-40"
                                        :disabled="!canSend">
                                    Send Newsletter
                                </button>
                            </form>
                        </div>
                    </div>

                    <div
                        x-show="showSelectAllBanner"
                        x-cloak
                        class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-950"
                    >
                        All
                        <strong class="tabular-nums" x-text="pageIds.length"></strong>
                        members on this page are selected.
                        @if ($hasMoreThanPage)
                            <button type="button" class="font-semibold text-[color:var(--hero-primary)] hover:underline" @click="chooseFiltered()">
                                Select all {{ number_format($filteredEmailCount) }} matching your filters across every page
                            </button>
                            instead.
                        @endif
                    </div>

                    <div
                        x-show="selectFiltered"
                        x-cloak
                        class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-950"
                    >
                        Entire filtered list selected
                        (<strong class="tabular-nums">{{ number_format($filteredEmailCount) }}</strong> with email).
                        Pagination will not shrink this selection — Send Newsletter includes every matching member.
                    </div>
                </div>
            @endrole

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            @role('admin')
                                <th class="px-4 py-3 w-10">
                                    <input type="checkbox"
                                           class="rounded border-slate-300"
                                           :checked="pageFullySelected"
                                           :indeterminate="pagePartiallySelected"
                                           @change="togglePage($event.target.checked)"
                                           aria-label="Select all on this page">
                                </th>
                            @endrole
                            <th class="px-4 py-3 w-14">#</th>
                            <x-listing-sort-th label="Member" column="name" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Previous plan" column="plan" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Category" column="category" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Last purchase" column="last_purchase" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                            <x-listing-sort-th label="Status" column="status" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <th class="px-4 py-3">Portal link</th>
                            @role('admin')
                                <th class="px-4 py-3 text-right">Actions</th>
                            @endrole
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($rows as $row)
                            <tr class="hover:bg-slate-50/60">
                                @role('admin')
                                    <td class="px-4 py-3">
                                        @if ($row->email)
                                            <input type="checkbox"
                                                   class="rounded border-slate-300"
                                                   value="{{ $row->id }}"
                                                   :checked="isSelected({{ (int) $row->id }})"
                                                   @change="toggleId({{ (int) $row->id }}, $event.target.checked)">
                                        @else
                                            <span class="sr-only">No email</span>
                                        @endif
                                    </td>
                                @endrole
                                <td class="px-4 py-3 tabular-nums text-slate-500">
                                    {{ $rows->firstItem() + $loop->index }}
                                </td>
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
                                    @if ($row->newsletter_sent)
                                        <div class="mt-1">
                                            <span class="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-800">Newsletter sent</span>
                                        </div>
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
                                @role('admin')
                                    <td class="px-4 py-3 text-right">
                                        <form method="POST"
                                              action="{{ route('admin.historical-members.destroy', $row) }}"
                                              class="inline"
                                              data-swal-confirm="Delete {{ $row->full_name ?: ($row->email ?: 'this historical member') }}? Purchase history for this record will also be removed. This cannot be undone."
                                              data-swal-title="Delete historical member?"
                                              data-swal-confirm-text="Yes, delete"
                                              data-swal-cancel-text="Cancel">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                                Delete
                                            </button>
                                        </form>
                                    </td>
                                @endrole
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ auth()->user()?->hasRole('admin') ? 9 : 7 }}" class="px-4 py-10 text-center text-slate-500">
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
            <div class="flex flex-col gap-3 border-t border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                <x-listing-per-page :default="$perPageDefault ?? 40" :paginator="$rows" />
                @if ($rows->hasPages())
                    <div>{{ $rows->links() }}</div>
                @endif
            </div>
        </div>
    </div>

    @role('admin')
        <script>
            function historicalMemberSelection(config) {
                const storageKey = 'hm_select_filtered:' + (config.filterKey || '');

                return {
                    selected: [],
                    selectFiltered: false,
                    pageIds: config.pageIds || [],
                    filteredEmailCount: config.filteredEmailCount || 0,
                    filterKey: config.filterKey || '',

                    init() {
                        const fromUrl = !!config.selectAllFromUrl;
                        let fromStorage = false;
                        try {
                            fromStorage = sessionStorage.getItem(storageKey) === '1';
                        } catch (e) {}

                        if (fromUrl || fromStorage) {
                            this.chooseFiltered({ persistUrl: fromUrl });
                        }
                    },

                    get countLabel() {
                        return this.selectFiltered ? this.filteredEmailCount : this.selected.length;
                    },

                    get canSend() {
                        return this.selectFiltered ? this.filteredEmailCount > 0 : this.selected.length > 0;
                    },

                    get pageFullySelected() {
                        if (this.pageIds.length === 0) {
                            return false;
                        }
                        if (this.selectFiltered) {
                            return true;
                        }
                        return this.pageIds.every((id) => this.selected.includes(id));
                    },

                    get pagePartiallySelected() {
                        if (this.selectFiltered || this.pageIds.length === 0) {
                            return false;
                        }
                        const n = this.pageIds.filter((id) => this.selected.includes(id)).length;
                        return n > 0 && n < this.pageIds.length;
                    },

                    get showSelectAllBanner() {
                        return !this.selectFiltered
                            && this.pageIds.length > 0
                            && this.pageFullySelected
                            && this.filteredEmailCount > this.pageIds.length;
                    },

                    isSelected(id) {
                        return this.selectFiltered || this.selected.includes(Number(id));
                    },

                    togglePage(checked) {
                        if (!checked) {
                            this.clearSelection();
                            return;
                        }
                        this.selectFiltered = false;
                        this.selected = [...this.pageIds];
                        this.persist(false);
                    },

                    toggleId(id, checked) {
                        this.selectFiltered = false;
                        id = Number(id);
                        if (checked) {
                            if (!this.selected.includes(id)) {
                                this.selected.push(id);
                            }
                        } else {
                            this.selected = this.selected.filter((x) => x !== id);
                        }
                        this.persist(false);
                    },

                    chooseFiltered(opts = {}) {
                        if (this.filteredEmailCount <= 0) {
                            return;
                        }
                        this.selectFiltered = true;
                        this.selected = [...this.pageIds];
                        this.persist(opts.persistUrl !== false);
                    },

                    clearSelection() {
                        this.selectFiltered = false;
                        this.selected = [];
                        this.persist(false);
                    },

                    persist(withUrl) {
                        try {
                            if (this.selectFiltered) {
                                sessionStorage.setItem(storageKey, '1');
                            } else {
                                sessionStorage.removeItem(storageKey);
                            }
                        } catch (e) {}

                        try {
                            const url = new URL(window.location.href);
                            if (withUrl && this.selectFiltered) {
                                url.searchParams.set('select_all', '1');
                            } else {
                                url.searchParams.delete('select_all');
                            }
                            history.replaceState({}, '', url);
                        } catch (e) {}
                    },
                };
            }
        </script>
    @endrole
</x-portal-layout>
