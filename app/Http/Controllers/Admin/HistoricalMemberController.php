<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HistoricalMember;
use App\Services\HistoricalMemberImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HistoricalMemberController extends Controller
{
    public function __construct(
        private readonly HistoricalMemberImportService $importService,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $filters = [
            'q' => $request->string('q')->toString(),
            'category' => $request->string('category')->toString(),
            'plan_code' => $request->string('plan_code')->toString(),
            'status' => $request->string('status')->toString(),
            'has_email' => $request->string('has_email')->toString(),
        ];

        $query = HistoricalMember::query()
            ->filter($filters)
            ->with('matchedUser')
            ->orderByDesc('last_purchase_on')
            ->orderBy('full_name');

        $planCodes = HistoricalMember::query()
            ->whereNotNull('last_plan_code')
            ->where('last_plan_code', '!=', '')
            ->distinct()
            ->orderBy('last_plan_code')
            ->pluck('last_plan_code');

        $stats = [
            'total' => HistoricalMember::query()->count(),
            'inactive' => HistoricalMember::query()->where('status', HistoricalMember::STATUS_INACTIVE)->count(),
            'reactivated' => HistoricalMember::query()->where('status', HistoricalMember::STATUS_REACTIVATED)->count(),
            'with_email' => HistoricalMember::query()->whereNotNull('email')->where('email', '!=', '')->count(),
            'without_email' => HistoricalMember::query()->where(function ($q) {
                $q->whereNull('email')->orWhere('email', '');
            })->count(),
        ];

        return view('admin.historical-members.index', [
            'rows' => $query->paginate(40)->withQueryString(),
            'filters' => $filters,
            'planCodes' => $planCodes,
            'stats' => $stats,
            'categories' => [
                'all' => 'All categories',
                HistoricalMember::CATEGORY_RETAIL_LOCAL => 'Retail – Local',
                HistoricalMember::CATEGORY_RETAIL_VIP => 'Retail – VIP',
                HistoricalMember::CATEGORY_SMALL_BUSINESS => 'Small Business',
                HistoricalMember::CATEGORY_CORPORATE => 'Corporate',
                HistoricalMember::CATEGORY_OTHER => 'Other',
            ],
        ]);
    }

    public function show(Request $request, HistoricalMember $historicalMember): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $historicalMember->load(['purchases', 'matchedUser.latestMembership.plan']);

        return view('admin.historical-members.show', [
            'member' => $historicalMember,
            'hasActivePortalMembership' => $historicalMember->hasPortalActiveMembership(),
        ]);
    }

    public function importForm(Request $request): View
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $defaultPath = database_path('data/quickbooks_sales_by_member_detail.csv');

        return view('admin.historical-members.import', [
            'bundledAvailable' => is_readable($defaultPath),
            'bundledPath' => $defaultPath,
            'total' => HistoricalMember::query()->count(),
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $validated = $request->validate([
            'source' => ['required', 'in:bundled,upload'],
            'csv' => ['nullable', 'file', 'mimes:csv,txt', 'max:20480'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        $dryRun = $request->boolean('dry_run');
        $path = null;

        if ($validated['source'] === 'bundled') {
            $path = database_path('data/quickbooks_sales_by_member_detail.csv');
            if (! is_readable($path)) {
                return back()->withErrors(['source' => 'Bundled QuickBooks CSV is missing on this server.']);
            }
        } else {
            if (! $request->hasFile('csv')) {
                return back()->withErrors(['csv' => 'Please upload a QuickBooks Sales by Member Detail CSV.']);
            }
            $path = $request->file('csv')->getRealPath();
        }

        $result = $this->importService->importFromQuickBooksCsv((string) $path, dryRun: $dryRun);
        if (! $dryRun && $result['errors'] === []) {
            $this->importService->syncReactivationStatuses();
        }

        if ($result['errors'] !== []) {
            return back()->withErrors(['csv' => implode(' ', $result['errors'])]);
        }

        $prefix = $dryRun ? 'Dry run complete.' : 'Import complete.';
        $message = sprintf(
            '%s Created %d, updated %d, new purchases %d, linked to existing portal users %d (batch %s).',
            $prefix,
            $result['imported'],
            $result['updated'],
            $result['purchases'],
            $result['linked_existing'],
            $result['batch']
        );

        return redirect()
            ->route('admin.historical-members.index')
            ->with('status', $message);
    }
}
