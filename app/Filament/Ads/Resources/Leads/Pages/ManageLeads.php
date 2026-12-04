<?php

namespace App\Filament\Ads\Resources\Leads\Pages;

use App\Ads\Enums\LeadStage;
use App\Ads\Reports\LeadsCsv;
use App\Filament\Ads\Resources\Leads\LeadResource;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\ContactMessage;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Carbon;

class ManageLeads extends ManageRecords
{
    protected static string $resource = LeadResource::class;

    public function getSubheading(): ?string
    {
        return __('Everyone who sent a form on the site, with the campaign and ad that brought them. Update the stage as you follow up.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label(__('Export CSV'))->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->schema([
                    Grid::make(2)->schema([
                        DatePicker::make('from')->label(__('From'))->native(false)->default(now()->subDays(29))->required(),
                        DatePicker::make('until')->label(__('Until'))->native(false)->default(now())->required()->afterOrEqual('from'),
                    ]),
                    Select::make('campaign_id')->label(__('Campaign'))->native(false)->placeholder(__('All'))
                        ->options(fn () => Campaign::query()->orderByDesc('id')->pluck('name', 'id')),
                    Select::make('lead_stage')->label(__('Stage'))->native(false)->placeholder(__('All'))->options(LeadStage::options()),
                ])
                ->action(function (array $data) {
                    $query = ContactMessage::query()
                        ->whereBetween('created_at', [Carbon::parse($data['from'])->startOfDay(), Carbon::parse($data['until'])->endOfDay()])
                        ->when($data['campaign_id'] ?? null, fn ($q, $id) => $q->where('campaign_id', $id))
                        ->when($data['lead_stage'] ?? null, fn ($q, $s) => $q->where('lead_stage', $s));
                    ActivityLog::record('leads_exported', __('Leads exported (:n)', ['n' => (clone $query)->count()]), null, $data);

                    return app(LeadsCsv::class)->download($query, 'leads-'.now()->format('Ymd-His').'.csv');
                }),
        ];
    }
}
