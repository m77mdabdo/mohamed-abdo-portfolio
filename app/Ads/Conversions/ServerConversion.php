<?php

namespace App\Ads\Conversions;

use App\Ads\Tracking\Platform;
use App\Models\ContactMessage;

/** One platform's server-side conversion API. */
interface ServerConversion
{
    public function platform(): Platform;

    /**
     * Sends the lead. Returns ['ok' => bool, 'error' => ?string]; never throws for API errors.
     *
     * @param  array<string, mixed>  $settings  the platform's tracking settings
     * @return array{ok: bool, error: ?string}
     */
    public function send(ContactMessage $lead, LeadContext $context, array $settings, string $token): array;
}
