<?php

namespace App\Filament\Ads\Resources\Campaigns\Pages;

use App\Filament\Ads\Resources\Campaigns\CampaignResource;
use App\Models\ActivityLog;
use App\Models\Campaign;
use Filament\Resources\Pages\CreateRecord;

class CreateCampaign extends CreateRecord
{
    protected static string $resource = CampaignResource::class;

    protected function afterCreate(): void
    {
        if ($this->record instanceof Campaign) {
            $this->record->forceFill(['created_by' => auth()->id()])->save();
            ActivityLog::record('created', __('Campaign').': '.$this->record->name, 'campaign:'.$this->record->id);
        }
    }

    protected function getRedirectUrl(): string
    {
        return CampaignResource::getUrl('edit', ['record' => $this->record]);
    }
}
