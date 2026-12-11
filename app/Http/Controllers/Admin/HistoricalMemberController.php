<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HistoricalMember;
use App\Models\NewsletterCampaignRecipient;
use App\Services\HistoricalMemberImportService;
use App\Services\NewsletterCampaignService;
use App\Support\ListingPerPage;
use App\Support\ListingSort;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HistoricalMemberController extends Controller
{
    public function __construct(
        private readonly HistoricalMemberImportService $importService,
        private readonly NewsletterCampaignService $newsletters,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $filters = $this->filtersFromRequest($request);

        $query = HistoricalMember::query()
            ->filter($filters)
            ->with('matchedUser');

        $filteredEmailCount = (clone $query)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->count();

        $listingSort = ListingSort::apply($query, $request, [
            'name' => 'full_name',
            'email' => 'email',
            'plan' => 'last_plan_code',
            'category' => 'last_category',
            'last_purchase' => 'last_purchase_on',
            'status' => 'status',
            'id' => 'id',
        ], 'last_purchase', 'desc', 'id');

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
            'linked_existing' => HistoricalMember::query()->where('portal_match', 'linked_existing')->count(),
        ];

        $perPage = ListingPerPage::resolve($request, 40);
        $rows = $query->paginate($perPage)->withQueryString();
        $newsletterSentEmails = NewsletterCampaignRecipient::sentEmailLookup(
            collect($rows->items())->pluck('email')
        );
        $rows->getCollection()->transform(function (HistoricalMember $row) use ($newsletterSentEmails) {
            $email = Str::lower(trim((string) $row->email));
            $row->setAttribute(
                'newsletter_sent',
                $email !== '' && isset($newsletterSentEmails[$email])
            );

            return $row;
        });

        return view('admin.historical-members.index', [
            'rows' => $rows,
            'filters' => $filters,
            'filteredEmailCount' => $filteredEmailCount,
            'planCodes' => $planCodes,
            'stats' => $stats,
            'listingSort' => $listingSort,
            'perPageDefault' => 40,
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

    public function composeNewsletter(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $validated = $request->validate([
            'selection_mode' => ['required', 'in:ids,filtered'],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer', 'exists:historical_members,id'],
            'q' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:64'],
            'plan_code' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', 'string', 'max:40'],
            'has_email' => ['nullable', 'string', 'max:10'],
        ]);

        $query = HistoricalMember::query()
            ->whereNotNull('email')
            ->where('email', '!=', '');

        if ($validated['selection_mode'] === 'filtered') {
            $query->filter($this->filtersFromRequest($request));
        } else {
            $ids = $validated['ids'] ?? [];
            if ($ids === []) {
                return back()->withErrors(['ids' => 'Select at least one historical member with an email.']);
            }
            $query->whereIn('id', $ids);
        }

        $rows = [];
        foreach ($query->orderBy('id')->cursor() as $member) {
            /** @var HistoricalMember $member */
            $email = Str::lower(trim((string) $member->email));
            if ($email === '') {
                continue;
            }
            $rows[] = [
                'email' => $email,
                'name' => $member->full_name,
                'source' => 'historical',
            ];
        }

        try {
            $campaign = $this->newsletters->createDraftFromSelection(
                name: 'Historical members · '.now()->timezone(config('app.timezone'))->format('M j, Y g:i A'),
                rows: $rows,
                createdBy: (int) $request->user()->id,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['ids' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.newsletters.show', $campaign)
            ->with('status', 'Select a newsletter template, preview, then send to your '.$campaign->recipient_count.' selected members.');
    }

    /**
     * @return array{q: string, category: string, plan_code: string, status: string, has_email: string}
     */
    private function filtersFromRequest(Request $request): array
    {
        return [
            'q' => $request->string('q')->toString(),
            'category' => $request->string('category')->toString(),
            'plan_code' => $request->string('plan_code')->toString(),
            'status' => $request->string('status')->toString(),
            'has_email' => $request->string('has_email')->toString(),
        ];
    }

    public function show(Request $request, HistoricalMember $historicalMember): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $historicalMember->load(['purchases', 'matchedUser.latestMembership.plan']);

        $newsletterSent = NewsletterCampaignRecipient::sentEmailLookup([$historicalMember->email]) !== [];

        return view('admin.historical-members.show', [
            'member' => $historicalMember,
            'hasActivePortalMembership' => $historicalMember->hasPortalActiveMembership(),
            'newsletterSent' => $newsletterSent,
        ]);
    }

    public function destroy(Request $request, HistoricalMember $historicalMember): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $label = $historicalMember->full_name ?: ($historicalMember->email ?: 'Historical member #'.$historicalMember->id);
        $fromShow = $request->boolean('from_show');
        $historicalMember->delete();

        return ($fromShow
            ? redirect()->route('admin.historical-members.index')
            : back()
        )->with('status', $label.' was deleted from historical members.');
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
            '%s Created %d, updated %d, new purchases %d, linked to existing portal users %d, skipped no-email rows %d, removed prior no-email members %d (batch %s).',
            $prefix,
            $result['imported'],
            $result['updated'],
            $result['purchases'],
            $result['linked_existing'],
            $result['skipped_no_email'] ?? 0,
            $result['removed_no_email'] ?? 0,
            $result['batch']
        );

        return redirect()
            ->route('admin.historical-members.index')
            ->with('status', $message);
    }
}
