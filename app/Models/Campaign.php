<?php

namespace App\Models;

use App\Ads\Enums\CampaignPlatform;
use App\Ads\Enums\CampaignStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CampaignPlatform $platform
 * @property CampaignStatus $status
 */
class Campaign extends Model
{
    protected $fillable = ['name', 'platform', 'objective', 'status', 'utm_source', 'utm_medium', 'utm_campaign', 'starts_on', 'ends_on',
        'budget', 'budget_type', 'currency', 'target_cpl', 'notes'];

    protected function casts(): array
    {
        return [
            'platform' => CampaignPlatform::class,
            'status' => CampaignStatus::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'budget' => 'decimal:2',
            'target_cpl' => 'decimal:2',
        ];
    }

    /** @return HasMany<CampaignSpend, $this> */
    public function spends(): HasMany
    {
        return $this->hasMany(CampaignSpend::class)->orderByDesc('date');
    }

    /** @return HasMany<ContactMessage, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(ContactMessage::class);
    }

    /** @return HasMany<LandingPage, $this> */
    public function landingPages(): HasMany
    {
        return $this->hasMany(LandingPage::class);
    }

    /** @return HasMany<TrackingLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(TrackingLink::class);
    }
}
