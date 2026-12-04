<?php

namespace App\Ads\Conversions;

use App\Ads\Tracking\Platform;
use App\Models\ContactMessage;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Meta Conversions API: https://graph.facebook.com/{version}/{pixel}/events */
final class MetaConversions implements ServerConversion
{
    public function platform(): Platform
    {
        return Platform::Meta;
    }

    public function send(ContactMessage $lead, LeadContext $context, array $settings, string $token): array
    {
        $firstName = explode(' ', trim((string) $lead->name))[0];
        $event = [
            'event_name' => $settings['lead_event'] ?: 'Lead',
            'event_time' => $lead->created_at?->getTimestamp() ?? time(),
            'event_id' => (string) $lead->submission_key, // same ID as the browser pixel: counted once
            'action_source' => 'website',
            'event_source_url' => $context->pageUrl,
            'user_data' => array_filter([
                'em' => array_filter([Hash::email($lead->email)]),
                'ph' => array_filter([Hash::phone($lead->phone)]),
                'fn' => array_filter([Hash::text($firstName)]),
                'client_ip_address' => $context->ip,
                'client_user_agent' => $context->userAgent,
                'fbp' => $context->fbp,
                'fbc' => $context->fbc,
            ]),
        ];
        $body = array_filter([
            'data' => json_encode([array_filter($event, fn ($v) => $v !== null)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'test_event_code' => $settings['test_code'] ?: null,
            'access_token' => $token,
        ]);
        $url = sprintf('https://graph.facebook.com/%s/%s/events', config('services.meta_capi.graph_version'), $settings['id']);

        try {
            $response = Http::asForm()->timeout(8)->retry(2, 300, throw: false)->post($url, $body);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
        if ($response->successful() && (int) $response->json('events_received') >= 1) {
            return ['ok' => true, 'error' => null];
        }

        return ['ok' => false, 'error' => mb_substr((string) ($response->json('error.message') ?? 'HTTP '.$response->status()), 0, 300)];
    }
}
