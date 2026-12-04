<?php

namespace App\Filament\Ads\Resources\Campaigns\Pages;

use App\Filament\Ads\Resources\Campaigns\CampaignResource;
use App\Models\ActivityLog;
use App\Models\Campaign;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

/** @property Campaign $record */
class EditCampaign extends EditRecord
{
    protected static string $resource = CampaignResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('Campaign').': '.$this->record->name;
    }

    protected function afterSave(): void
    {
        ActivityLog::record('updated', __('Campaign').': '.$this->record->name, 'campaign:'.$this->record->id);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
