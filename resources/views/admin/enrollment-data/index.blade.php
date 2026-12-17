@php
    $tabs = [
        'attention' => 'Needs attention',
        'walk_in' => 'Walk-in',
        'household' => 'Household',
        'org' => 'Org leads',
        'forms' => 'Submitted forms',
    ];
    $kindLabels = [
        'walk_in' => 'Walk-in',
        'household' => 'Household',
        'org' => 'Org lead',
        'coverage_pending' => 'Coverage form due',
        'coverage_form' => 'Coverage form',
        'company_form' => 'Company form',
    ];
@endphp
<x-portal-layout>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold text-slate-900">Enrollment data</h1>
                <p class="mt-1 text-sm text-slate-600">
                    Browse walk-in, household, and org enrollments, plus submitted coverage / company enrollment forms.
                </p>
            </div>
            <x-listing-search
                :action="route('admin.enrollment-data.index')"
                :value="$search ?? ''"
                placeholder="Search name, email, reference…"
                :preserve="['type' => $type ?? 'attention']"
            />
        </div>

        <div class="flex flex-wrap gap-2">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('admin.enrollment-data.index', array_filter(['type' => $key, 'q' => $search ?: null])) }}"
                   @class([
                       'inline-flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold ring-1',
                       'bg-hero-primary text-white ring-hero-primary' => ($type ?? '') === $key,
                       'bg-white text-slate-700 ring-slate-200 hover:bg-slate-50' => ($type ?? '') !== $key,
                   ])>
                    {{ $label }}
                    @if (($counts[$key] ?? null) !== null)
                        <span @class([
                            'rounded-full px-1.5 py-0.5 text-xs tabular-nums',
                            'bg-white/20 text-white' => ($type ?? '') === $key,
                            'bg-slate-100 text-slate-600' => ($type ?? '') !== $key,
                        ])>{{ $counts[$key] }}</span>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="hero-portal-panel overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Type</th>
                            <th class="px-4 py-3">Reference</th>
                            <th class="px-4 py-3">Party</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Detail</th>
                            <th class="px-4 py-3">Amount</th>
                            <th class="px-4 py-3">Updated</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @php
                            $list = $attentionRows ?? ($rows ?? collect());
                        @endphp
                        @forelse ($list as $row)
                            <tr>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700">
                                        {{ $kindLabels[$row['kind']] ?? $row['kind'] }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">
                                    @if (! empty($row['url']))
                                        <a href="{{ $row['url'] }}" class="font-semibold text-hero-primary hover:underline">{{ $row['reference'] }}</a>
                                    @else
                                        {{ $row['reference'] }}
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-slate-900">{{ $row['party'] }}</div>
                                    @if (! empty($row['email']))
                                        <div class="text-xs text-slate-500">{{ $row['email'] }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 capitalize">{{ str_replace('_', ' ', (string) $row['status']) }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $row['detail'] ?? '—' }}</td>
                                <td class="px-4 py-3 tabular-nums">
                                    @if ($row['amount'] !== null && $row['amount'] !== '')
                                        ${{ number_format((float) $row['amount'], 2) }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    {{ optional($row['updated_at'])->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-500">No enrollment records in this view.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($rows ?? null)
                <div class="flex flex-col gap-3 border-t border-slate-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <x-listing-per-page :default="$perPageDefault ?? 25" :paginator="$rows" />
                    @if ($rows->hasPages())
                        <div>{{ $rows->links() }}</div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-portal-layout>
