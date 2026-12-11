<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsletterCampaign;
use App\Services\NewsletterAudienceService;
use App\Services\NewsletterCampaignService;
use App\Services\NewsletterTemplateService;
use App\Support\ListingPerPage;
use App\Support\ListingSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NewsletterController extends Controller
{
    public function __construct(
        private readonly NewsletterCampaignService $campaigns,
        private readonly NewsletterAudienceService $audiences,
        private readonly NewsletterTemplateService $templates,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $campaignsQuery = NewsletterCampaign::query()->with('creator');

        $listingSort = ListingSort::apply($campaignsQuery, $request, [
            'name' => 'name',
            'audience' => 'audience',
            'status' => 'status',
            'recipients' => 'recipient_count',
            'sent' => 'sent_count',
            'updated_at' => 'updated_at',
            'id' => 'id',
        ], 'id', 'desc');

        $perPage = ListingPerPage::resolve($request, 25);
        $campaigns = $campaignsQuery->paginate($perPage)->withQueryString();

        return view('admin.newsletters.index', [
            'campaigns' => $campaigns,
            'listingSort' => $listingSort,
            'perPageDefault' => 25,
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $templateKey = 'welcome_back';
        $locale = $request->string('locale')->toString() ?: 'en';

        return view('admin.newsletters.create', [
            'audienceOptions' => NewsletterCampaign::audienceOptions(),
            'templates' => $this->templates->templates(),
            'planCodes' => $this->audiences->historicalPlanCodes(),
            'defaultSubject' => $this->templates->defaultSubject($templateKey, $locale),
            'audiencePreview' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $validated = $this->validateCampaign($request);
        $templates = $this->templates->templates();
        $locale = str_starts_with(strtolower($validated['locale']), 'fr') ? 'fr' : 'en';

        $campaign = NewsletterCampaign::query()->create([
            'name' => $validated['name'],
            'subject' => $validated['subject'] ?: $this->templates->defaultSubject($validated['template_key'], $locale),
            'locale' => $locale,
            'template_key' => $validated['template_key'],
            'audience' => $validated['audience'],
            'previous_plan_code' => $validated['audience'] === NewsletterCampaign::AUDIENCE_HISTORICAL_PREVIOUS_PLAN
                ? ($validated['previous_plan_code'] ?? null)
                : null,
            'html_body' => $this->templates->loadHtml($validated['template_key'], $locale),
            'status' => NewsletterCampaign::STATUS_DRAFT,
            'created_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('admin.newsletters.show', $campaign)
            ->with('status', 'Draft campaign created. Preview, send a test, then send to the audience.');
    }

    public function show(Request $request, NewsletterCampaign $newsletter): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $newsletter->load('creator');

        if ($newsletter->usesManualRecipients()) {
            $audienceCount = (int) $newsletter->recipient_count;
            $audienceSample = $newsletter->recipients()
                ->orderBy('id')
                ->limit(12)
                ->get(['email', 'name', 'source'])
                ->map(fn ($r) => [
                    'email' => $r->email,
                    'name' => $r->name,
                    'source' => $r->source,
                ])
                ->all();
        } else {
            $preview = $this->campaigns->previewAudience($newsletter->audience, $newsletter->previous_plan_code);
            $audienceCount = $preview['count'];
            $audienceSample = $preview['sample'];
        }

        $recipientsPerPage = ListingPerPage::resolve($request, 50);
        $recipients = $newsletter->recipients()
            ->orderBy('id')
            ->paginate($recipientsPerPage, ['*'], 'recipients_page')
            ->withQueryString();

        return view('admin.newsletters.show', [
            'campaign' => $newsletter,
            'audienceCount' => $audienceCount,
            'audienceSample' => $audienceSample,
            'recipients' => $recipients,
            'templates' => $this->templates->templates(),
            'canManage' => $request->user()?->hasRole('admin') ?? false,
            'recipientsPerPageDefault' => 50,
        ]);
    }

    public function applyTemplate(Request $request, NewsletterCampaign $newsletter): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);
        abort_unless($newsletter->status === NewsletterCampaign::STATUS_DRAFT, 422);

        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'locale' => ['required', 'in:en,fr'],
            'template_key' => ['required', Rule::in(array_keys($this->templates->templates()))],
            'html_body' => ['nullable', 'string', 'max:500000'],
            'reload_from_file' => ['sometimes', 'boolean'],
        ]);

        $reloadFromFile = $request->boolean('reload_from_file', true);

        $campaign = $this->campaigns->applyTemplate(
            $newsletter,
            $validated['template_key'],
            $validated['locale'],
            $validated['subject'] ?? null,
            $validated['name'] ?? null,
            $validated['html_body'] ?? null,
            $reloadFromFile,
        );

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'ok',
                'message' => $reloadFromFile
                    ? 'Template loaded. Preview updated.'
                    : 'Edits saved. Preview updated.',
                'html_body' => $campaign->html_body,
                'subject' => $campaign->subject,
                'name' => $campaign->name,
                'locale' => $campaign->locale,
                'template_key' => $campaign->template_key,
                'preview_url' => route('admin.newsletters.preview', $campaign),
            ]);
        }

        return back()->with(
            'status',
            $reloadFromFile
                ? 'Template applied. Preview below, send a test, then send to the selected members.'
                : 'Template edits saved. Preview below, send a test, then send to the selected members.'
        );
    }

    public function previewHtml(Request $request, NewsletterCampaign $newsletter): Response
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $html = $this->templates->injectUnsubscribe(
            $this->campaigns->resolveHtml($newsletter),
            $request->user()->email ?: 'preview@example.com'
        );

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function audienceCount(Request $request): View|RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $validated = $request->validate([
            'audience' => ['required', Rule::in(array_keys(NewsletterCampaign::audienceOptions()))],
            'previous_plan_code' => ['nullable', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'locale' => ['nullable', 'in:en,fr'],
            'template_key' => ['nullable', Rule::in(array_keys($this->templates->templates()))],
        ]);

        $preview = $this->campaigns->previewAudience(
            $validated['audience'],
            $validated['previous_plan_code'] ?? null
        );

        return view('admin.newsletters.create', [
            'audienceOptions' => NewsletterCampaign::audienceOptions(),
            'templates' => $this->templates->templates(),
            'planCodes' => $this->audiences->historicalPlanCodes(),
            'defaultSubject' => $this->templates->defaultSubject(
                $validated['template_key'] ?? 'welcome_back',
                $validated['locale'] ?? 'en'
            ),
            'audiencePreview' => $preview,
            'old' => $validated,
        ]);
    }

    public function sendTest(Request $request, NewsletterCampaign $newsletter): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);
        abort_unless($newsletter->status === NewsletterCampaign::STATUS_DRAFT, 422);

        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:255'],
        ]);

        $this->campaigns->sendTest($newsletter, $validated['test_email']);

        return back()->with('status', 'Test email queued to '.$validated['test_email'].'.');
    }

    public function send(Request $request, NewsletterCampaign $newsletter): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $request->validate([
            'confirm' => ['accepted'],
        ]);

        try {
            $sent = $this->campaigns->send($newsletter);
        } catch (\Throwable $e) {
            return back()->withErrors(['confirm' => $e->getMessage()]);
        }

        return redirect()
            ->route('admin.newsletters.show', $sent)
            ->with('status', sprintf(
                'Campaign finished: %d sent, %d failed, %d skipped (unsubscribed).',
                $sent->sent_count,
                $sent->failed_count,
                $sent->skipped_unsubscribed
            ));
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCampaign(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'locale' => ['required', 'in:en,fr'],
            'template_key' => ['required', Rule::in(array_keys($this->templates->templates()))],
            'audience' => [
                'required',
                Rule::in(array_keys(array_filter(
                    NewsletterCampaign::audienceOptions(),
                    fn ($label, $key) => $key !== NewsletterCampaign::AUDIENCE_MANUAL_SELECTION,
                    ARRAY_FILTER_USE_BOTH
                ))),
            ],
            'previous_plan_code' => [
                Rule::requiredIf(fn () => $request->input('audience') === NewsletterCampaign::AUDIENCE_HISTORICAL_PREVIOUS_PLAN),
                'nullable',
                'string',
                'max:40',
            ],
        ]);
    }
}
