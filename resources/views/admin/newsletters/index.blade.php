<x-portal-layout>
    <div class="space-y-6">
        <div class="hero-dispatch-hero">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="hero-dispatch-hero__eyebrow">Admin · Communications</div>
                    <h1 class="hero-dispatch-hero__title">Newsletters</h1>
                    <p class="hero-dispatch-hero__lead">
                        Create targeted email campaigns for active, inactive, and historical members. Preview, test, then send — with unsubscribe and campaign history.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @role('admin')
                        <a href="{{ route('admin.newsletters.create') }}"
                           class="rounded-xl border border-white/40 bg-white px-4 py-2.5 text-sm font-semibold text-slate-900 shadow-sm hover:bg-slate-50">
                            Add newsletter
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

        <div class="hero-portal-panel overflow-hidden">
            <div class="hero-panel-header flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-4 sm:px-6">
                <div>
                    <div class="text-sm font-semibold text-slate-900">Campaigns</div>
                    <div class="text-xs text-slate-500">Draft, preview, and send email campaigns to members.</div>
                </div>
                @role('admin')
                    <a href="{{ route('admin.newsletters.create') }}"
                       class="inline-flex items-center gap-2 rounded-xl bg-[color:var(--hero-primary)] px-4 py-2.5 text-sm font-semibold text-white hover:opacity-95">
                        <i class="fa-solid fa-plus text-xs" aria-hidden="true"></i>
                        Add newsletter
                    </a>
                @endrole
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50/80 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <x-listing-sort-th class="px-4 py-3 sm:px-6" label="Campaign" column="name" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Audience" column="audience" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th label="Status" column="status" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" />
                            <x-listing-sort-th class="text-right" label="Recipients" column="recipients" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                            <x-listing-sort-th class="text-right" label="Sent" column="sent" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                            <x-listing-sort-th class="px-4 py-3 sm:px-6" label="Updated" column="updated_at" :sort="$listingSort['sort'] ?? null" :direction="$listingSort['direction'] ?? 'desc'" default-direction="desc" />
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse ($campaigns as $campaign)
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3 sm:px-6">
                                    <a href="{{ route('admin.newsletters.show', $campaign) }}" class="font-semibold text-[color:var(--hero-primary)] hover:underline">
                                        {{ $campaign->name }}
                                    </a>
                                    <div class="mt-0.5 text-xs text-slate-500 truncate max-w-xs">{{ $campaign->subject }}</div>
                                </td>
                                <td class="px-4 py-3 text-slate-700">
                                    <div>{{ $campaign->audienceLabel() }}</div>
                                    <div class="text-xs text-slate-500 uppercase">{{ $campaign->locale }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span @class([
                                        'inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                        'bg-slate-100 text-slate-700' => $campaign->status === 'draft',
                                        'bg-amber-100 text-amber-800' => $campaign->status === 'sending',
                                        'bg-emerald-100 text-emerald-800' => $campaign->status === 'sent',
                                        'bg-rose-100 text-rose-800' => $campaign->status === 'failed',
                                    ])>{{ $campaign->statusLabel() }}</span>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($campaign->recipient_count) }}</td>
                                <td class="px-4 py-3 text-right tabular-nums text-slate-700">{{ number_format($campaign->sent_count) }}</td>
                                <td class="px-4 py-3 sm:px-6 text-slate-500 whitespace-nowrap">
                                    {{ optional($campaign->sent_at ?? $campaign->updated_at)->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-slate-500 sm:px-6">
                                    No campaigns yet.
                                    @role('admin')
                                        <a href="{{ route('admin.newsletters.create') }}" class="font-semibold text-[color:var(--hero-primary)] hover:underline">Add newsletter</a>.
                                    @endrole
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="flex flex-col gap-3 border-t border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <x-listing-per-page :default="$perPageDefault ?? 25" :paginator="$campaigns" />
                @if ($campaigns->hasPages())
                    <div>{{ $campaigns->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</x-portal-layout>
