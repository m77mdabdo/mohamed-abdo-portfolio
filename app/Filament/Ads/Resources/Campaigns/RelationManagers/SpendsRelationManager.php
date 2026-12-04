<?php

namespace App\Filament\Ads\Resources\Campaigns\RelationManagers;

use App\Models\Campaign;
use App\Models\CampaignSpend;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/** Daily spend, impressions and clicks copied from the ad platform's report (one row per day). */
class SpendsRelationManager extends RelationManager
{
    protected static string $relationship = 'spends';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Daily spend');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'lg' => 4])->components([
            DatePicker::make('date')->label(__('Day'))->required()->native(false)->default(now()->subDay())->maxDate(now())
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('campaign_id', $this->getOwnerRecord()->getKey())),
            TextInput::make('amount')->label(__('Spend'))->numeric()->required()->minValue(0)->maxValue(9999999)
                ->suffix(fn () => $this->getOwnerRecord() instanceof Campaign ? $this->getOwnerRecord()->currency : null),
            TextInput::make('impressions')->label(__('Impressions'))->numeric()->integer()->minValue(0),
            TextInput::make('clicks')->label(__('Clicks'))->numeric()->integer()->minValue(0),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->label(__('Day'))->date(),
                TextColumn::make('amount')->label(__('Spend'))->numeric(2)->summarize(Sum::make()->label(__('Total'))),
                TextColumn::make('impressions')->label(__('Impressions'))->numeric()->placeholder('—'),
                TextColumn::make('clicks')->label(__('Clicks'))->numeric()->placeholder('—'),
                TextColumn::make('ctr')->label('CTR')->state(fn (CampaignSpend $r) => $r->impressions ? round($r->clicks / $r->impressions * 100, 2).'%' : '—'),
            ])
            ->headerActions([CreateAction::make()->label(__('Add a day'))])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
