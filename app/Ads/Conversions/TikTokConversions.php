<?php

namespace App\Ads\Conversions;

use App\Ads\Tracking\Platform;
use App\Models\ContactMessage;
use Illuminate\Support\Facades\Http;
use Throwable;

/** TikTok Events API (web events). */
final class TikTokConversions implements ServerConversion
{
    public function platform(): Platform
    {
        return Platform::TikTok;
    }

    public function send(ContactMessage $lead, LeadContext $context, array $settings, string $token): array
    {
        $body = array_filter([
            'event_source' => 'web',
            'event_source_id' => $settings['id'],
            'test_event_code' => $settings['test_code'] ?: null,
            'data' => [[
                'event' => $settings['lead_event'] ?: 'SubmitForm',
                'event_time' => $lead->created_at?->getTimestamp() ?? time(),
                'event_id' => (string) $lead->submission_key,
                'user' => array_filter([
                    'email' => Hash::email($lead->email),
                    'phone' => Hash::phone($lead->phone),
                    'ip' => $context->ip,
                    'user_agent' => $context->userAgent,
                    'ttclid' => $context->ttclid,
                    'ttp' => $context->ttp,
                ]),
                'page' => array_filter(['url' => $context->pageUrl]),
            ]],
        ]);

        try {
            $response = Http::withHeaders(['Access-Token' => $token])->acceptJson()->timeout(8)->retry(2, 300, throw: false)
                ->post((string) config('services.tiktok_events.endpoint'), $body);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
        if ($response->successful() && (int) $response->json('code', -1) === 0) {
            return ['ok' => true, 'error' => null];
        }

        return ['ok' => false, 'error' => mb_substr((string) ($response->json('message') ?? 'HTTP '.$response->status()), 0, 300)];
    }
}
