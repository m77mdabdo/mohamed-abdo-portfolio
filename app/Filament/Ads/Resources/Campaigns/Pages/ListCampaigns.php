<?php

namespace App\Filament\Ads\Resources\Campaigns\Pages;

use App\Filament\Ads\Resources\Campaigns\CampaignResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCampaigns extends ListRecords
{
    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('New campaign'))];
    }
}
