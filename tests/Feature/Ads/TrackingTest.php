<?php

namespace Tests\Feature\Ads;

use App\Ads\Tracking\TrackingSettings;
use App\Filament\Ads\Pages\TrackingSetup;
use App\Models\AdSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Pixels are configured by ID only; the site prints IDs, a consent banner and the matching CSP hosts. */
class TrackingTest extends TestCase
{
    use RefreshDatabase;

    private function enable(array $overrides = []): void
    {
        app(TrackingSettings::class)->save(array_replace_recursive([
            'meta' => ['enabled' => true, 'id' => '123456789012345', 'lead_event' => 'Lead'],
            'tiktok' => ['enabled' => true, 'id' => 'C1A2B3C4D5E6F7G8H9I0', 'lead_event' => 'SubmitForm'],
            'consent' => ['mode' => 'banner'],
        ], $overrides));
        $this->app->forgetScopedInstances();
    }

    public function test_nothing_is_printed_while_no_platform_is_on(): void
    {
        $this->importReference();
        $html = $this->get('/en')->assertOk()->getContent();
        $this->assertStringNotContainsString('tracking-config', $html);
        $this->assertStringNotContainsString('connect.facebook.net', (string) $this->get('/en')->headers->get('Content-Security-Policy'));
    }

    public function test_enabled_pixels_print_ids_banner_and_csp_hosts(): void
    {
        $this->importReference();
        $this->enable();
        $response = $this->get('/en')->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('id="tracking-config"', $html);
        $this->assertStringContainsString('"123456789012345"', $html);
        $this->assertStringContainsString('id="consent"', $html);
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://connect.facebook.net', $csp);
        $this->assertStringContainsString('https://analytics.tiktok.com', $csp);
        $this->assertStringNotContainsString('googletagmanager', $csp); // only enabled platforms
    }

    public function test_banner_is_left_out_when_consent_mode_is_off(): void
    {
        $this->importReference();
        $this->enable(['consent' => ['mode' => 'off']]);
        $this->get('/en')->assertOk()->assertDontSee('id="consent"', false);
    }

    public function test_ids_are_validated_and_script_cannot_be_injected(): void
    {
        $this->expectException(ValidationException::class);
        app(TrackingSettings::class)->save(['meta' => ['enabled' => true, 'id' => '123"></script><script>alert(1)</script>']]);
    }

    public function test_unknown_events_fall_back_to_the_platform_default(): void
    {
        $clean = app(TrackingSettings::class)->normalise(['meta' => ['lead_event' => 'alert(1)']]);
        $this->assertSame('Lead', $clean['meta']['lead_event']);
    }

    public function test_tokens_are_stored_encrypted_and_kept_when_left_empty(): void
    {
        $settings = app(TrackingSettings::class);
        $settings->save(['meta' => ['enabled' => true, 'id' => '123456789012345', 'server_enabled' => true]], ['meta_capi_token' => 'EAAB-secret-token']);
        $raw = DB::table('ad_settings')->where('key', 'tracking_secrets')->value('value');
        $this->assertStringNotContainsString('EAAB-secret-token', (string) $raw);
        $this->assertSame('EAAB-secret-token', $settings->secret('meta_capi_token'));

        $settings->save(['meta' => ['enabled' => true, 'id' => '123456789012345']], ['meta_capi_token' => '']);
        $this->assertSame('EAAB-secret-token', $settings->secret('meta_capi_token'));

        $settings->save(['meta' => ['enabled' => true, 'id' => '123456789012345']], [], ['meta_capi_token']);
        $this->assertNull($settings->secret('meta_capi_token'));
        $this->assertSame([], AdSetting::read('tracking_secrets'));
    }

    public function test_media_buyer_saves_pixels_from_the_dashboard_form(): void
    {
        $this->actingAs(User::factory()->mediaBuyer()->create());
        Filament::setCurrentPanel(Filament::getPanel('ads'));

        Livewire::test(TrackingSetup::class)
            ->set('data.ga4.enabled', true)
            ->set('data.ga4.id', 'G-AB12CD34EF')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertArrayHasKey('ga4', app(TrackingSettings::class)->active());

        Livewire::test(TrackingSetup::class)
            ->set('data.gtm.enabled', true)
            ->set('data.gtm.id', 'not-a-container')
            ->call('save')
            ->assertHasErrors(['data.gtm.id']);
    }

    public function test_tracking_page_is_closed_to_editors(): void
    {
        $this->actingAs($this->editor())->get('/ads/tracking')->assertForbidden();
        $this->actingAs(User::factory()->mediaBuyer()->create())->get('/ads/tracking')->assertOk();
    }
}
