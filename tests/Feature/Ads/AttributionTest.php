<?php

namespace Tests\Feature\Ads;

use App\Ads\Attribution\AttributionTracker;
use App\Ads\Tracking\TrackingSettings;
use App\Jobs\NotifyOwnerOfMessage;
use App\Jobs\OptimizeImage;
use App\Models\Campaign;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Campaign source is remembered in a cookie, counted as a visit and saved on each lead. */
class AttributionTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile Safari/604.1';

    private function payload(array $extra = []): array
    {
        return array_replace(['name' => 'Sara', 'email' => 'sara@example.com', 'message' => 'Hi', 'submission_key' => (string) Str::uuid()], $extra);
    }

    public function test_utm_visit_sets_cookie_counts_once_and_lead_keeps_the_source(): void
    {
        $this->importReference();
        $campaign = Campaign::query()->create(['name' => 'Spring', 'platform' => 'meta', 'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'spring_26']);

        $response = $this->withHeader('User-Agent', self::UA)
            ->get('/en?utm_source=Facebook&utm_medium=cpc&utm_campaign=spring_26&utm_content=video_a&fbclid=IwAR123')->assertOk();
        $cookie = $response->getCookie(AttributionTracker::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertNotNull($response->getCookie('_fbc', false));
        $this->assertStringStartsWith('fb.1.', $response->getCookie('_fbc', false)->getValue());
        $this->assertSame(1, (int) DB::table('ad_daily_stats')->where('campaign', 'spring_26')->sum('visits'));

        $this->withHeader('User-Agent', self::UA)->withCookie(AttributionTracker::COOKIE, $cookie->getValue())
            ->withCredentials()->postJson('/en/contact-message', $this->payload())->assertOk()->assertJson(['ok' => true, 'created' => true]);

        $lead = ContactMessage::query()->sole();
        $this->assertSame('facebook', $lead->utm_source);
        $this->assertSame('cpc', $lead->utm_medium);
        $this->assertSame('spring_26', $lead->utm_campaign);
        $this->assertSame('video_a', $lead->utm_content);
        $this->assertSame('fbclid', $lead->click_id_type);
        $this->assertSame($campaign->id, $lead->campaign_id);
        $this->assertSame('/en', $lead->landing_path);
        $this->assertSame('new', $lead->refresh()->lead_stage->value);
    }

    public function test_direct_visits_do_not_overwrite_a_campaign_and_bots_are_ignored(): void
    {
        $this->importReference();
        $this->withHeader('User-Agent', 'facebookexternalhit/1.1')->get('/en?utm_campaign=x')->assertOk();
        $this->assertSame(0, (int) DB::table('ad_daily_stats')->sum('visits'));

        $first = $this->withHeader('User-Agent', self::UA)->get('/en?utm_source=google&utm_campaign=brand')->getCookie(AttributionTracker::COOKIE);
        $direct = $this->withHeader('User-Agent', self::UA)->withCookie(AttributionTracker::COOKIE, $first->getValue())->get('/en/about');
        $this->assertNull($direct->getCookie(AttributionTracker::COOKIE, false)); // nothing new: cookie untouched
    }

    public function test_click_id_alone_is_attributed_to_its_platform(): void
    {
        $this->importReference();
        $cookie = $this->withHeader('User-Agent', self::UA)->get('/ar?gclid=abc123')->getCookie(AttributionTracker::COOKIE);
        $this->withHeader('User-Agent', self::UA)->withCookie(AttributionTracker::COOKIE, $cookie->getValue())
            ->withCredentials()->postJson('/ar/contact-message', $this->payload())->assertOk();
        $lead = ContactMessage::query()->sole();
        $this->assertSame('google', $lead->utm_source);
        $this->assertSame('cpc', $lead->utm_medium);
        $this->assertSame('gclid', $lead->click_id_type);
    }

    public function test_forged_cookie_values_are_ignored(): void
    {
        $this->importReference();
        // an unencrypted cookie is not accepted by Laravel's cookie encryption
        $this->withHeader('User-Agent', self::UA)->withUnencryptedCookie(AttributionTracker::COOKIE, json_encode(['s' => '<script>', 'c' => 'x']))
            ->withCredentials()->postJson('/en/contact-message', $this->payload())->assertOk();
        $this->assertNotSame('<script>', ContactMessage::query()->sole()->utm_source);
    }

    public function test_server_side_conversion_is_sent_with_hashed_data_and_shared_event_id(): void
    {
        $this->importReference();
        Queue::fake([NotifyOwnerOfMessage::class, OptimizeImage::class]); // server-side conversions run for real (HTTP is faked)
        Http::fake([
            'graph.facebook.com/*' => Http::response(['events_received' => 1]),
            'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK']),
        ]);
        app(TrackingSettings::class)->save([
            'meta' => ['enabled' => true, 'id' => '123456789012345', 'server_enabled' => true, 'test_code' => 'TEST123'],
            'tiktok' => ['enabled' => true, 'id' => 'C1A2B3C4D5E6F7G8H9I0', 'server_enabled' => true],
            'consent' => ['mode' => 'banner'],
        ], ['meta_capi_token' => 'meta-token', 'tiktok_access_token' => 'tt-token']);
        $this->app->forgetScopedInstances();

        $payload = $this->payload(['phone' => '+966 50 123 4567']);
        $this->withHeader('User-Agent', self::UA)->withUnencryptedCookie('ma_consent', 'granted')->withUnencryptedCookie('_fbp', 'fb.1.1700000000000.123')
            ->withCredentials()->postJson('/en/contact-message', $payload)->assertOk();

        $lead = ContactMessage::query()->sole();
        Http::assertSent(function ($request) use ($payload) {
            if (! str_contains($request->url(), 'graph.facebook.com')) {
                return false;
            }
            $event = json_decode($request['data'], true)[0];

            return $event['event_id'] === $payload['submission_key']
                && $event['event_name'] === 'Lead'
                && $event['user_data']['em'][0] === hash('sha256', 'sara@example.com')
                && $event['user_data']['ph'][0] === hash('sha256', '966501234567')
                && $event['user_data']['fbp'] === 'fb.1.1700000000000.123'
                && $request['test_event_code'] === 'TEST123'
                && $request['access_token'] === 'meta-token';
        });
        Http::assertSent(fn ($request) => str_contains($request->url(), 'business-api.tiktok.com') && $request->header('Access-Token')[0] === 'tt-token'
            && $request['data'][0]['event_id'] === $payload['submission_key']);
        $this->assertTrue($lead->server_events['meta']['ok']);
        $this->assertTrue($lead->server_events['tiktok']['ok']);
        $this->assertStringNotContainsString('127.0.0.1', json_encode($lead->getAttributes())); // raw IP never stored
    }

    public function test_server_side_conversion_waits_for_consent_and_api_errors_never_lose_the_lead(): void
    {
        $this->importReference();
        Queue::fake([NotifyOwnerOfMessage::class, OptimizeImage::class]);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid token']], 400)]);
        app(TrackingSettings::class)->save(['meta' => ['enabled' => true, 'id' => '123456789012345', 'server_enabled' => true], 'consent' => ['mode' => 'banner']], ['meta_capi_token' => 'bad']);
        $this->app->forgetScopedInstances();

        $this->withHeader('User-Agent', self::UA)->withCredentials()->postJson('/en/contact-message', $this->payload())->assertOk();
        $this->assertStringContainsString('cookies', ContactMessage::query()->sole()->server_events['meta']['error']);
        Http::assertNothingSent();

        $this->withHeader('User-Agent', self::UA)->withUnencryptedCookie('ma_consent', 'granted')->withCredentials()->postJson('/en/contact-message', $this->payload(['email' => 'b@example.com']))->assertOk();
        $second = ContactMessage::query()->where('email', 'b@example.com')->sole();
        $this->assertFalse($second->server_events['meta']['ok']);
        $this->assertSame('Invalid token', $second->server_events['meta']['error']);
    }

    public function test_phone_is_validated(): void
    {
        $this->importReference();
        $this->withCredentials()->postJson('/en/contact-message', $this->payload(['phone' => 'call me <b>']))->assertJsonValidationErrors(['phone']);
        $this->withCredentials()->postJson('/en/contact-message', $this->payload(['require_phone' => '1']))->assertJsonValidationErrors(['phone']);
    }
}
