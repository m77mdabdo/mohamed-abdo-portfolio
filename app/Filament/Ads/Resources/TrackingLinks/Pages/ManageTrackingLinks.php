<?php

namespace App\Filament\Ads\Resources\TrackingLinks\Pages;

use App\Filament\Ads\Resources\TrackingLinks\TrackingLinkResource;
use App\Models\TrackingLink;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTrackingLinks extends ManageRecords
{
    protected static string $resource = TrackingLinkResource::class;

    public function getSubheading(): ?string
    {
        return __('Build the address to paste in your ads. Every visit and lead from it is credited to its campaign and source.');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('Build a link'))
                ->after(fn (TrackingLink $record) => $record->forceFill(['created_by' => auth()->id()])->save()),
        ];
    }
}
