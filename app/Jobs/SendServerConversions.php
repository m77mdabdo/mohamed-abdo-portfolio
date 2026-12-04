<?php

namespace App\Jobs;

use App\Ads\Conversions\LeadContext;
use App\Ads\Conversions\MetaConversions;
use App\Ads\Conversions\ServerConversion;
use App\Ads\Conversions\TikTokConversions;
use App\Ads\Tracking\TrackingSettings;
use App\Models\ContactMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Reports a new lead to ad platforms from the server (Meta Conversions API, TikTok Events API).
 * Runs after the visitor's response. Skipped without consent (when the cookie banner is on), for platforms that
 * are off or have no token. The outcome per platform is saved on the lead so the media buyer can see it.
 */
class SendServerConversions implements ShouldQueue
{
    use Queueable;

    /** @param array<string, mixed> $context */
    public function __construct(public int $messageId, public array $context) {}

    public function handle(TrackingSettings $tracking): void
    {
        $lead = ContactMessage::query()->find($this->messageId);
        if (! $lead) {
            return;
        }
        $context = LeadContext::fromArray($this->context);
        $active = $tracking->active();
        $results = (array) ($lead->server_events ?? []);

        /** @var array<int, ServerConversion> $apis */
        $apis = [app(MetaConversions::class), app(TikTokConversions::class)];
        foreach ($apis as $api) {
            $key = $api->platform()->value;
            $settings = $active[$key] ?? null;
            if (! $settings || ! $settings['server_enabled']) {
                continue;
            }
            $token = $tracking->secret($key === 'meta' ? 'meta_capi_token' : 'tiktok_access_token');
            if ($token === null) {
                $results[$key] = ['ok' => false, 'error' => 'no access token', 'at' => now()->toIso8601String()];

                continue;
            }
            if (! $context->consented) {
                $results[$key] = ['ok' => false, 'error' => 'skipped: visitor did not accept cookies', 'at' => now()->toIso8601String()];

                continue;
            }
            $results[$key] = $api->send($lead, $context, $settings, $token) + ['at' => now()->toIso8601String()];
        }

        if ($results) {
            $lead->forceFill(['server_events' => $results])->save();
        }
    }
}
