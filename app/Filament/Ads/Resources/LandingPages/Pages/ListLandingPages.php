<?php

namespace App\Filament\Ads\Resources\LandingPages\Pages;

use App\Ads\Landing\LandingDraftWriter;
use App\Filament\Ads\Resources\LandingPages\LandingPageResource;
use App\Models\Campaign;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Grid;

class ListLandingPages extends ListRecords
{
    protected static string $resource = LandingPageResource::class;

    public function getSubheading(): ?string
    {
        return __('Pages made for ads: a focused offer, a lead form and no distractions. Each one has drafts, previews, publishing, history and A/B variants.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newLanding')->label(__('New landing page'))->icon('heroicon-o-plus')
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('title_ar')->label(__('Title (Arabic)'))->required()->maxLength(80)->extraInputAttributes(['dir' => 'rtl']),
                        TextInput::make('title_en')->label(__('Title (English)'))->required()->maxLength(80),
                    ]),
                    TextInput::make('slug')->label(__('Address'))->prefix('/ar/lp/')->required()->maxLength(80)
                        ->helperText(__('Latin letters, numbers and dashes. The same address is used in both languages.')),
                    Select::make('campaign_id')->label(__('Campaign (optional)'))->native(false)
                        ->options(fn () => Campaign::query()->orderByDesc('id')->limit(200)->pluck('name', 'id')),
                ])
                ->action(function (array $data) {
                    $page = app(LandingDraftWriter::class)->create(
                        ['ar' => $data['title_ar'], 'en' => $data['title_en']],
                        (string) $data['slug'],
                        isset($data['campaign_id']) ? (int) $data['campaign_id'] : null,
                        auth()->id(),
                    );
                    $this->redirect(LandingPageResource::getUrl('edit', ['record' => $page]));
                }),
        ];
    }
}
