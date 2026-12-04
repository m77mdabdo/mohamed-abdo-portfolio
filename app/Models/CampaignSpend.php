<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampaignSpend extends Model
{
    protected $fillable = ['date', 'amount', 'impressions', 'clicks'];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'decimal:2', 'impressions' => 'integer', 'clicks' => 'integer'];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
