<?php

namespace App\Models;

use App\Ads\Enums\LeadStage;
use App\Enums\MessageStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property MessageStatus $status
 * @property LeadStage|null $lead_stage null only on a new instance before it is reloaded (the column defaults to "new")
 * @property array<string, array{ok: bool, error: ?string, at?: string}>|null $server_events
 *
 * A message sent from the contact form. Private: never exported to the repository or public pages. */
class ContactMessage extends Model
{
    protected $guarded = ['id', 'status', 'notification_status', 'notification_error', 'notified_at', 'lead_stage', 'lead_value', 'lead_notes', 'server_events'];

    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'notified_at' => 'datetime',
            'lead_stage' => LeadStage::class,
            'lead_value' => 'decimal:2',
            'server_events' => 'array',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<LandingPage, $this> */
    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class);
    }
}
