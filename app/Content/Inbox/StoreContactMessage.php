<?php

namespace App\Content\Inbox;

use App\Ads\Attribution\Touch;
use App\Ads\Conversions\LeadContext;
use App\Jobs\NotifyOwnerOfMessage;
use App\Jobs\SendServerConversions;
use App\Models\Campaign;
use App\Models\ContactMessage;
use App\Models\LandingPage;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Saves a contact message first, then queues the e-mail notice. The notice can fail (no mail server,
 * wrong password) without losing the message. The same form submission (submission_key) is stored once,
 * so double clicks and retries never create duplicates. Where the visitor came from (campaign, landing page,
 * UTM tags) is saved with the message, and ad platforms are told about the lead from the server afterwards.
 */
final class StoreContactMessage
{
    /** @return array{message: ContactMessage, created: bool} */
    public function handle(array $data, string $locale, ?string $ip, ?string $userAgent, ?Touch $touch = null, ?LeadContext $context = null): array
    {
        $existing = ContactMessage::query()->where('submission_key', $data['submission_key'])->first();
        if ($existing) {
            return ['message' => $existing, 'created' => false];
        }

        try {
            $message = ContactMessage::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'project_type' => $data['project_type'] ?? null,
                'message' => $data['message'] ?? null,
                'phone' => $data['phone'] ?? null,
                'locale' => $locale,
                ...$this->attribution($touch, isset($data['landing_page']) ? (int) $data['landing_page'] : null),
                'submission_key' => $data['submission_key'],
                'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return ['message' => ContactMessage::query()->where('submission_key', $data['submission_key'])->firstOrFail(), 'created' => false];
        }

        // Runs right after the visitor's response is sent: no background worker is needed on simple hosting.
        NotifyOwnerOfMessage::dispatchAfterResponse($message->id);
        if ($context !== null) {
            SendServerConversions::dispatchAfterResponse($message->id, $context->toArray());
        }

        return ['message' => $message, 'created' => true];
    }

    /** @return array<string, mixed> */
    private function attribution(?Touch $touch, ?int $landingPageId): array
    {
        $landing = $landingPageId ? LandingPage::query()->find($landingPageId, ['id', 'campaign_id']) : null;
        $columns = ($touch ?? new Touch)->leadColumns();
        $campaignId = $touch?->campaign !== null ? Campaign::query()->where('utm_campaign', $touch->campaign)->value('id') : null;

        return $columns + [
            'landing_page_id' => $landing?->id,
            'campaign_id' => $campaignId ?? $landing?->campaign_id,
        ];
    }
}
