<?php

namespace Tests\Feature\Ads;

use App\Ads\Enums\LeadStage;
use App\Ads\Landing\LandingDraftWriter;
use App\Ads\Reports\AdReports;
use App\Ads\Reports\LeadsCsv;
use App\Enums\Role;
use App\Filament\Ads\Resources\Campaigns\Pages\CreateCampaign;
use App\Filament\Ads\Resources\Leads\Pages\ManageLeads;
use App\Filament\Ads\Resources\TrackingLinks\Pages\ManageTrackingLinks;
use App\Filament\Ads\Widgets\AdsStats;
use App\Filament\Ads\Widgets\PerformanceTables;
use App\Filament\Ads\Widgets\VisitsLeadsChart;
use App\Models\Campaign;
use App\Models\ContactMessage;
use App\Models\TrackingLink;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Campaigns, UTM links, the leads pipeline, CSV export and the performance numbers. */
class CampaignsAndLeadsTest extends TestCase
{
    use RefreshDatabase;

    private function asBuyer(): User
    {
        $buyer = User::factory()->mediaBuyer()->create();
        $this->actingAs($buyer);
        Filament::setCurrentPanel(Filament::getPanel('ads'));

        return $buyer;
    }

    private function campaign(array $attrs = []): Campaign
    {
        return Campaign::query()->create($attrs + ['name' => 'Ramadan leads', 'platform' => 'meta', 'status' => 'active',
            'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'ramadan_26', 'currency' => 'USD', 'target_cpl' => 10]);
    }

    private function lead(array $attrs = []): ContactMessage
    {
        $lead = ContactMessage::query()->create($attrs + ['name' => 'Lead', 'email' => Str::random(6).'@example.com', 'locale' => 'en', 'submission_key' => (string) Str::uuid()]);
        if (isset($attrs['lead_stage'])) {
            $lead->forceFill(['lead_stage' => $attrs['lead_stage']])->save();
        }

        return $lead->refresh();
    }

    public function test_media_buyer_creates_a_campaign_with_unique_utm_tag(): void
    {
        $this->asBuyer();
        Livewire::test(CreateCampaign::class)
            ->fillForm(['name' => 'Black Friday', 'platform' => 'tiktok', 'status' => 'active', 'utm_source' => 'tiktok', 'utm_medium' => 'cpc',
                'utm_campaign' => 'bf_2026', 'budget_type' => 'daily', 'currency' => 'USD'])
            ->call('create')->assertHasNoErrors();
        $this->assertSame('bf_2026', Campaign::query()->sole()->utm_campaign);

        Livewire::test(CreateCampaign::class)
            ->fillForm(['name' => 'Copy', 'platform' => 'tiktok', 'status' => 'draft', 'utm_source' => 'tiktok', 'utm_medium' => 'cpc',
                'utm_campaign' => 'bf_2026', 'budget_type' => 'daily', 'currency' => 'USD'])
            ->call('create')->assertHasFormErrors(['utm_campaign' => 'unique']);

        Livewire::test(CreateCampaign::class)
            ->fillForm(['name' => 'Bad', 'platform' => 'meta', 'status' => 'draft', 'utm_source' => 'Face Book!', 'utm_medium' => 'cpc',
                'utm_campaign' => 'x', 'budget_type' => 'daily', 'currency' => 'USD'])
            ->call('create')->assertHasFormErrors(['utm_source' => 'regex']);
    }

    public function test_link_builder_saves_a_landing_link_with_tags(): void
    {
        $this->importReference();
        $this->asBuyer();
        $campaign = $this->campaign();
        $landing = app(LandingDraftWriter::class)->create(['ar' => 'عرض', 'en' => 'Offer'], 'offer', $campaign->id);

        Livewire::test(ManageTrackingLinks::class)
            ->callAction('create', ['label' => 'Story ad A', 'destination' => 'landing', 'locale' => 'ar', 'landing_page_id' => $landing->id,
                'campaign_id' => $campaign->id, 'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'ramadan_26', 'utm_content' => 'story_a'])
            ->assertHasNoErrors();

        $link = TrackingLink::query()->sole();
        $this->assertSame(url('/ar/lp/offer').'?utm_source=facebook&utm_medium=cpc&utm_campaign=ramadan_26&utm_content=story_a', $link->url());
        $this->assertSame(auth()->id(), $link->created_by);
    }

    public function test_link_builder_rejects_unsafe_tags(): void
    {
        $this->importReference();
        $this->asBuyer();
        Livewire::test(ManageTrackingLinks::class)
            ->callAction('create', ['label' => 'x', 'destination' => 'home', 'locale' => 'en', 'utm_source' => '"><script>', 'utm_medium' => 'cpc', 'utm_campaign' => 'c'])
            ->assertHasActionErrors(['utm_source']);
        $this->assertSame(0, TrackingLink::query()->count());
    }

    public function test_reports_compute_visits_leads_rates_and_cost_per_lead(): void
    {
        $campaign = $this->campaign();
        $other = $this->campaign(['name' => 'Search', 'platform' => 'google', 'utm_source' => 'google', 'utm_campaign' => 'search_26']);
        DB::table('ad_daily_stats')->insert([
            ['date' => now()->toDateString(), 'source' => 'facebook', 'medium' => 'cpc', 'campaign' => 'ramadan_26', 'landing_page_id' => 0, 'visits' => 100],
            ['date' => now()->subDay()->toDateString(), 'source' => 'facebook', 'medium' => 'cpc', 'campaign' => 'ramadan_26', 'landing_page_id' => 0, 'visits' => 100],
            ['date' => now()->toDateString(), 'source' => 'google', 'medium' => 'cpc', 'campaign' => 'search_26', 'landing_page_id' => 0, 'visits' => 50],
        ]);
        foreach (range(1, 4) as $i) {
            $this->lead(['campaign_id' => $campaign->id, 'utm_source' => 'facebook', 'utm_medium' => 'cpc']);
        }
        $this->lead(['campaign_id' => $campaign->id, 'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'lead_stage' => 'won']);
        $this->lead(['campaign_id' => $campaign->id, 'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'lead_stage' => 'spam']); // never counted
        $campaign->spends()->create(['date' => now()->toDateString(), 'amount' => 30, 'impressions' => 10000, 'clicks' => 150]);
        $campaign->spends()->create(['date' => now()->subDay()->toDateString(), 'amount' => 20, 'impressions' => 10000, 'clicks' => 50]);

        $reports = new AdReports;
        $row = $reports->byCampaign(now()->subDays(6), now())[$campaign->id];
        $this->assertSame(200, $row['visits']);
        $this->assertSame(5, $row['leads']);
        $this->assertSame(1, $row['won']);
        $this->assertSame(2.5, $row['cr']);
        $this->assertSame(10.0, $row['cpl']);   // 50 / 5
        $this->assertSame(1.0, $row['ctr']);    // 200 / 20000
        $this->assertSame(0.25, $row['cpc']);   // 50 / 200
        $this->assertSame(50, $reports->byCampaign(now()->subDays(6), now())[$other->id]['visits']);

        $totals = $reports->totals(now()->subDays(6), now());
        $this->assertSame(250, $totals['visits']);
        $this->assertSame(5, $totals['leads']);
        $this->assertSame(['source' => 'facebook', 'medium' => 'cpc', 'visits' => 200, 'leads' => 5, 'cr' => 2.5], $reports->bySource(now()->subDays(6), now())[0]);

        $daily = $reports->daily(now()->subDays(6), now());
        $this->assertCount(7, $daily['labels']);
        $this->assertSame(150, end($daily['visits'])); // both campaigns today
        $this->assertSame(5, array_sum($daily['leads']));
    }

    public function test_dashboard_and_every_ads_screen_open_for_media_buyer(): void
    {
        $this->importReference();
        $this->asBuyer();
        $campaign = $this->campaign();
        $campaign->spends()->create(['date' => now()->toDateString(), 'amount' => 12.5]);
        $landing = app(LandingDraftWriter::class)->create(['ar' => 'عرض', 'en' => 'Offer'], 'offer', $campaign->id);
        app(LandingDraftWriter::class)->duplicateAsVariant($landing);
        $this->lead(['campaign_id' => $campaign->id, 'utm_source' => 'facebook', 'landing_page_id' => $landing->id]);

        foreach (['/ads', '/ads/campaigns', '/ads/campaigns/create', '/ads/campaigns/'.$campaign->id.'/edit', '/ads/tracking-links',
            '/ads/landing-pages', '/ads/landing-pages/'.$landing->id.'/edit', '/ads/leads', '/ads/tracking'] as $url) {
            $this->get($url)->assertOk();
        }
        Livewire::test(PerformanceTables::class)->assertSee('Ramadan leads')->assertSee(__('A/B tests'));
        Livewire::test(AdsStats::class)->assertOk();
        Livewire::test(VisitsLeadsChart::class)->assertOk();
    }

    public function test_media_buyer_moves_leads_through_stages_but_cannot_delete_them(): void
    {
        $buyer = $this->asBuyer();
        $lead = $this->lead();
        $this->assertSame(LeadStage::New, $lead->lead_stage);

        Livewire::test(ManageLeads::class)
            ->callTableAction('stage', $lead, ['lead_stage' => 'qualified', 'lead_value' => 1500, 'lead_notes' => 'Call on Sunday'])
            ->assertHasNoErrors();
        $lead->refresh();
        $this->assertSame(LeadStage::Qualified, $lead->lead_stage);
        $this->assertSame('1500.00', $lead->lead_value);
        $this->assertFalse($buyer->can('delete', $lead));
        $this->assertTrue($this->owner()->can('delete', $lead));
    }

    public function test_csv_export_is_complete_and_safe_against_formula_injection(): void
    {
        $this->lead(['name' => '=HYPERLINK("http://evil")', 'utm_source' => 'facebook']);
        $this->lead(['name' => 'سارة']);
        $this->assertSame("'=cmd", LeadsCsv::cell('=cmd'));
        $this->assertSame("'+1", LeadsCsv::cell('+1'));
        $this->assertSame('ok', LeadsCsv::cell('ok'));

        $response = app(LeadsCsv::class)->download(ContactMessage::query(), 'leads.csv');
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();
        $this->assertStringStartsWith("\xEF\xBB\xBF".implode(',', LeadsCsv::COLUMNS), $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(""http://evil"")"', $csv);
        $this->assertStringContainsString('سارة', $csv);
        $this->assertSame(3, substr_count(trim($csv), "\n") + 1);
    }

    public function test_export_action_downloads_from_the_dashboard(): void
    {
        $this->asBuyer();
        $this->lead();
        Livewire::test(ManageLeads::class)
            ->callAction('export', ['from' => now()->subDays(3)->toDateString(), 'until' => now()->toDateString()])
            ->assertHasNoErrors()
            ->assertFileDownloaded();
    }

    public function test_owner_can_create_media_buyer_accounts_in_the_content_dashboard(): void
    {
        $this->importReference();
        $this->actingAs($this->owner());
        $this->get('/admin/users')->assertOk();
        $this->assertArrayHasKey('media_buyer', Role::options());
    }
}
