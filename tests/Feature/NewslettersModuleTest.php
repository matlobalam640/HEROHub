<?php

namespace Tests\Feature;

use App\Mail\Newsletter\NewsletterCampaignMail;
use App\Models\HistoricalMember;
use App\Models\Membership;
use App\Models\NewsletterCampaign;
use App\Models\NewsletterUnsubscribe;
use App\Models\Plan;
use App\Models\User;
use App\Services\NewsletterAudienceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class NewslettersModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create(['email' => 'admin.news@example.com']);
        $user->assignRole('admin');

        return $user;
    }

    public function test_admin_can_view_newsletters_index_and_create_form(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.newsletters.index'))
            ->assertOk()
            ->assertSee('Newsletters')
            ->assertSee('Add newsletter')
            ->assertSee('bg-hero-primary', false)
            ->assertSee(route('admin.newsletters.create'), false);

        $this->actingAs($admin)
            ->get(route('admin.newsletters.create'))
            ->assertOk()
            ->assertSee('New campaign')
            ->assertSee('Historical members');
    }

    public function test_audience_resolver_includes_historical_and_excludes_unsubscribed(): void
    {
        HistoricalMember::create([
            'identity_key' => hash('sha256', 'hist:a'),
            'full_name' => 'Hist A',
            'email' => 'hist.a@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'none',
            'source' => 'quickbooks',
            'last_plan_code' => 'HR-02',
        ]);
        HistoricalMember::create([
            'identity_key' => hash('sha256', 'hist:b'),
            'full_name' => 'Hist B',
            'email' => 'hist.b@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'none',
            'source' => 'quickbooks',
            'last_plan_code' => 'HR-02C',
        ]);
        NewsletterUnsubscribe::create([
            'email' => 'hist.b@example.com',
            'unsubscribed_at' => now(),
        ]);

        $rows = app(NewsletterAudienceService::class)->resolve(NewsletterCampaign::AUDIENCE_HISTORICAL_ALL);
        $emails = collect($rows)->pluck('email')->all();

        $this->assertContains('hist.a@example.com', $emails);
        $this->assertNotContains('hist.b@example.com', $emails);
    }

    public function test_audience_filters_active_retail_local(): void
    {
        $planLocal = Plan::create([
            'code' => 'HR-02-TEST',
            'name' => 'Local',
            'category' => 'retail',
            'tier' => 'local',
            'billing_interval' => 'yearly',
            'price' => 250,
            'currency' => 'USD',
            'active' => true,
        ]);
        $planVip = Plan::create([
            'code' => 'HR-02C-TEST',
            'name' => 'VIP',
            'category' => 'retail',
            'tier' => 'vip',
            'billing_interval' => 'yearly',
            'price' => 500,
            'currency' => 'USD',
            'active' => true,
        ]);

        $localUser = User::factory()->create(['email' => 'local.active@example.com']);
        $localUser->assignRole('customer');
        Membership::create([
            'membership_number' => 'HERO-NL-LOCAL',
            'account_user_id' => $localUser->id,
            'plan_id' => $planLocal->id,
            'status' => Membership::STATUS_ACTIVE,
        ]);

        $vipUser = User::factory()->create(['email' => 'vip.active@example.com']);
        $vipUser->assignRole('customer');
        Membership::create([
            'membership_number' => 'HERO-NL-VIP',
            'account_user_id' => $vipUser->id,
            'plan_id' => $planVip->id,
            'status' => Membership::STATUS_ACTIVE,
        ]);

        $rows = app(NewsletterAudienceService::class)->resolve(NewsletterCampaign::AUDIENCE_ACTIVE_RETAIL_LOCAL);
        $emails = collect($rows)->pluck('email')->all();

        $this->assertContains('local.active@example.com', $emails);
        $this->assertNotContains('vip.active@example.com', $emails);
    }

    public function test_create_test_and_send_campaign_to_historical_audience(): void
    {
        Mail::fake();
        $admin = $this->admin();

        HistoricalMember::create([
            'identity_key' => hash('sha256', 'hist:send'),
            'full_name' => 'Send Target',
            'email' => 'send.me@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'none',
            'source' => 'quickbooks',
            'last_plan_code' => 'HR-02',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.newsletters.store'), [
            'name' => 'Welcome back EN',
            'subject' => 'Welcome back to HERO',
            'locale' => 'en',
            'template_key' => 'welcome_back',
            'audience' => NewsletterCampaign::AUDIENCE_HISTORICAL_ALL,
        ]);

        $campaign = NewsletterCampaign::query()->first();
        $this->assertNotNull($campaign);
        $response->assertRedirect(route('admin.newsletters.show', $campaign));
        $this->assertSame('draft', $campaign->status);
        $this->assertNotEmpty($campaign->html_body);

        $this->actingAs($admin)
            ->post(route('admin.newsletters.test', $campaign), [
                'test_email' => 'tester@example.com',
            ])
            ->assertRedirect();

        Mail::assertSent(NewsletterCampaignMail::class, function (NewsletterCampaignMail $mail) {
            return $mail->hasTo('tester@example.com')
                && str_contains($mail->subjectLine, '[TEST]')
                && ! str_contains($mail->htmlBody, 'data:image')
                && str_contains($mail->htmlBody, 'brand/newsletter-hero-logo.png')
                && str_contains($mail->htmlBody, 'brand/newsletter-halo-logo.png');
        });

        $this->actingAs($admin)
            ->post(route('admin.newsletters.send', $campaign), [
                'confirm' => '1',
            ])
            ->assertRedirect(route('admin.newsletters.show', $campaign));

        $campaign->refresh();
        $this->assertSame(NewsletterCampaign::STATUS_SENT, $campaign->status);
        $this->assertSame(1, $campaign->sent_count);
        $this->assertSame(1, $campaign->recipient_count);

        Mail::assertSent(NewsletterCampaignMail::class, function (NewsletterCampaignMail $mail) {
            return $mail->hasTo('send.me@example.com')
                && $mail->subjectLine === 'Welcome back to HERO'
                && str_contains($mail->htmlBody, 'Unsubscribe')
                && ! str_contains($mail->htmlBody, 'data:image')
                && str_contains($mail->htmlBody, 'brand/newsletter-hero-logo.png');
        });
    }

    public function test_legacy_data_uri_logos_are_rewritten_for_email_clients(): void
    {
        Mail::fake();
        $admin = $this->admin();

        $campaign = NewsletterCampaign::create([
            'name' => 'Legacy logos',
            'subject' => 'Legacy body',
            'locale' => 'en',
            'template_key' => 'welcome_back',
            'audience' => NewsletterCampaign::AUDIENCE_HISTORICAL_ALL,
            'status' => NewsletterCampaign::STATUS_DRAFT,
            'html_body' => '<html><body>'
                .'<img alt="HERO Client Rescue S.A." src="data:image/png;base64,aaa">'
                .'<img alt="HALO Air Solutions" src="data:image/png;base64,bbb">'
                .'</body></html>',
            'created_by' => $admin->id,
            'recipient_count' => 0,
            'sent_count' => 0,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.newsletters.test', $campaign), [
                'test_email' => 'legacy@example.com',
            ])
            ->assertRedirect();

        Mail::assertSent(NewsletterCampaignMail::class, function (NewsletterCampaignMail $mail) {
            return $mail->hasTo('legacy@example.com')
                && ! str_contains($mail->htmlBody, 'data:image')
                && str_contains($mail->htmlBody, 'brand/newsletter-hero-logo.png')
                && str_contains($mail->htmlBody, 'brand/newsletter-halo-logo.png');
        });
    }

    public function test_signed_unsubscribe_route_records_email(): void
    {
        $url = URL::temporarySignedRoute(
            'newsletters.unsubscribe',
            now()->addDay(),
            ['email' => 'leave.me@example.com']
        );

        $this->get($url)
            ->assertOk()
            ->assertSee('unsubscribed', false);

        $this->assertDatabaseHas('newsletter_unsubscribes', [
            'email' => 'leave.me@example.com',
        ]);
    }

    public function test_dispatch_can_view_but_not_create(): void
    {
        $dispatch = User::factory()->create(['email' => 'dispatch.news@example.com']);
        $dispatch->assignRole('dispatch');

        $this->actingAs($dispatch)
            ->get(route('admin.newsletters.index'))
            ->assertOk();

        $this->actingAs($dispatch)
            ->get(route('admin.newsletters.create'))
            ->assertForbidden();
    }

    public function test_sidebar_includes_newsletters_link_for_admin(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.newsletters.index'))
            ->assertOk()
            ->assertSee(route('admin.newsletters.index'), false);
    }

    public function test_historical_members_send_newsletter_uses_selected_ids(): void
    {
        Mail::fake();
        $admin = $this->admin();

        $keep = HistoricalMember::create([
            'identity_key' => hash('sha256', 'hist:keep'),
            'full_name' => 'Keep Me',
            'email' => 'keep.me@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'none',
            'source' => 'quickbooks',
            'last_plan_code' => 'HR-02',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
        ]);
        HistoricalMember::create([
            'identity_key' => hash('sha256', 'hist:skip'),
            'full_name' => 'Skip Me',
            'email' => 'skip.me@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'none',
            'source' => 'quickbooks',
            'last_plan_code' => 'HR-02C',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_VIP,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.historical-members.index'))
            ->assertOk()
            ->assertSee('Send Newsletter', false);

        $response = $this->actingAs($admin)->post(route('admin.historical-members.newsletter'), [
            'selection_mode' => 'ids',
            'ids' => [$keep->id],
        ]);

        $campaign = NewsletterCampaign::query()->first();
        $this->assertNotNull($campaign);
        $response->assertRedirect(route('admin.newsletters.show', $campaign));
        $this->assertSame(NewsletterCampaign::AUDIENCE_MANUAL_SELECTION, $campaign->audience);
        $this->assertSame(1, $campaign->recipient_count);
        $this->assertSame(1, $campaign->recipients()->where('email', 'keep.me@example.com')->count());
        $this->assertSame(0, $campaign->recipients()->where('email', 'skip.me@example.com')->count());

        $this->actingAs($admin)
            ->get(route('admin.newsletters.show', $campaign))
            ->assertOk()
            ->assertSee('Email preview')
            ->assertSee('Edit HTML')
            ->assertSee('name="html_body"', false)
            ->assertDontSee('Selected recipients')
            ->assertDontSee('Sample recipients')
            ->assertDontSee('Audience now')
            ->assertDontSee('keep.me@example.com');

        $this->actingAs($admin)
            ->get(route('admin.historical-members.index'))
            ->assertOk()
            ->assertDontSee('Newsletter sent');

        $this->actingAs($admin)
            ->post(route('admin.newsletters.template', $campaign), [
                'template_key' => 'welcome_back',
                'locale' => 'fr',
                'subject' => 'HERO vous attend',
                'name' => 'Selected FR',
            ])
            ->assertRedirect();

        $campaign->refresh();
        $this->assertSame('fr', $campaign->locale);
        $this->assertSame('HERO vous attend', $campaign->subject);

        $this->actingAs($admin)
            ->post(route('admin.newsletters.send', $campaign), ['confirm' => '1'])
            ->assertRedirect(route('admin.newsletters.show', $campaign));

        Mail::assertSent(NewsletterCampaignMail::class, function (NewsletterCampaignMail $mail) {
            return $mail->hasTo('keep.me@example.com')
                && $mail->subjectLine === 'HERO vous attend';
        });
        Mail::assertNotSent(NewsletterCampaignMail::class, function (NewsletterCampaignMail $mail) {
            return $mail->hasTo('skip.me@example.com');
        });

        $this->actingAs($admin)
            ->get(route('admin.historical-members.index'))
            ->assertOk()
            ->assertSee('Newsletter sent')
            ->assertSee('Keep Me');

        $this->actingAs($admin)
            ->get(route('admin.historical-members.show', $keep))
            ->assertOk()
            ->assertSee('Newsletter sent');
    }

    public function test_historical_members_send_newsletter_filtered_selection(): void
    {
        $admin = $this->admin();

        HistoricalMember::create([
            'identity_key' => hash('sha256', 'hist:vip1'),
            'full_name' => 'Vip One',
            'email' => 'vip.one@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'none',
            'source' => 'quickbooks',
            'last_plan_code' => 'HR-02C',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_VIP,
        ]);
        HistoricalMember::create([
            'identity_key' => hash('sha256', 'hist:local1'),
            'full_name' => 'Local One',
            'email' => 'local.one@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'none',
            'source' => 'quickbooks',
            'last_plan_code' => 'HR-02',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.historical-members.newsletter'), [
            'selection_mode' => 'filtered',
            'category' => HistoricalMember::CATEGORY_RETAIL_VIP,
        ]);

        $campaign = NewsletterCampaign::query()->first();
        $this->assertNotNull($campaign);
        $response->assertRedirect(route('admin.newsletters.show', $campaign));
        $this->assertSame(1, $campaign->recipient_count);
        $this->assertDatabaseHas('newsletter_campaign_recipients', [
            'newsletter_campaign_id' => $campaign->id,
            'email' => 'vip.one@example.com',
        ]);
        $this->assertDatabaseMissing('newsletter_campaign_recipients', [
            'newsletter_campaign_id' => $campaign->id,
            'email' => 'local.one@example.com',
        ]);
    }

    public function test_filtered_newsletter_includes_members_beyond_list_page_size(): void
    {
        $admin = $this->admin();

        for ($i = 1; $i <= 45; $i++) {
            HistoricalMember::create([
                'identity_key' => hash('sha256', 'hist:bulk:'.$i),
                'full_name' => 'Bulk '.$i,
                'email' => sprintf('bulk.%02d@example.com', $i),
                'status' => HistoricalMember::STATUS_INACTIVE,
                'portal_match' => 'none',
                'source' => 'quickbooks',
                'last_plan_code' => 'HR-02C',
                'last_category' => HistoricalMember::CATEGORY_RETAIL_VIP,
            ]);
        }

        HistoricalMember::create([
            'identity_key' => hash('sha256', 'hist:other'),
            'full_name' => 'Other Local',
            'email' => 'other.local@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'none',
            'source' => 'quickbooks',
            'last_plan_code' => 'HR-02',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.historical-members.index', [
                'category' => HistoricalMember::CATEGORY_RETAIL_VIP,
            ]))
            ->assertOk()
            ->assertSee('Select all 45 matching filter', false)
            ->assertSee('historicalMemberSelection', false);

        $response = $this->actingAs($admin)->post(route('admin.historical-members.newsletter'), [
            'selection_mode' => 'filtered',
            'category' => HistoricalMember::CATEGORY_RETAIL_VIP,
        ]);

        $campaign = NewsletterCampaign::query()->latest('id')->first();
        $this->assertNotNull($campaign);
        $response->assertRedirect(route('admin.newsletters.show', $campaign));
        $this->assertSame(45, $campaign->recipient_count);
        $this->assertDatabaseMissing('newsletter_campaign_recipients', [
            'newsletter_campaign_id' => $campaign->id,
            'email' => 'other.local@example.com',
        ]);
    }

    public function test_admin_can_edit_campaign_html_and_reload_template_via_ajax(): void
    {
        $admin = $this->admin();

        $campaign = NewsletterCampaign::query()->create([
            'name' => 'Editable draft',
            'subject' => 'Original subject',
            'locale' => 'en',
            'template_key' => 'welcome_back',
            'audience' => NewsletterCampaign::AUDIENCE_MANUAL_SELECTION,
            'html_body' => '<html><body><p>Original</p></body></html>',
            'status' => NewsletterCampaign::STATUS_DRAFT,
            'recipient_count' => 0,
            'created_by' => $admin->id,
        ]);

        $customHtml = '<html><body><p>Custom edit before send</p></body></html>';

        $this->actingAs($admin)
            ->postJson(route('admin.newsletters.template', $campaign), [
                'template_key' => 'welcome_back',
                'locale' => 'en',
                'subject' => 'Custom subject',
                'name' => 'Editable draft',
                'html_body' => $customHtml,
                'reload_from_file' => false,
            ])
            ->assertOk()
            ->assertJsonPath('subject', 'Custom subject')
            ->assertJsonPath('html_body', $customHtml);

        $campaign->refresh();
        $this->assertSame($customHtml, $campaign->html_body);
        $this->assertSame('Custom subject', $campaign->subject);

        $this->actingAs($admin)
            ->postJson(route('admin.newsletters.template', $campaign), [
                'template_key' => 'welcome_back',
                'locale' => 'fr',
                'reload_from_file' => true,
            ])
            ->assertOk()
            ->assertJsonPath('locale', 'fr');

        $campaign->refresh();
        $this->assertSame('fr', $campaign->locale);
        $this->assertNotSame($customHtml, $campaign->html_body);
        $this->assertStringContainsString('HERO', $campaign->html_body);
        $this->assertSame(
            'HERO vous attend — plus fort que jamais, prêt à vous protéger.',
            $campaign->subject
        );
    }
}
