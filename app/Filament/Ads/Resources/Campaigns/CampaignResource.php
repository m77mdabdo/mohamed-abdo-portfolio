<?php

namespace App\Filament\Ads\Resources\Campaigns;

use App\Ads\Enums\CampaignPlatform;
use App\Ads\Enums\CampaignStatus;
use App\Ads\Reports\AdReports;
use App\Filament\Ads\Resources\Campaigns\Pages\CreateCampaign;
use App\Filament\Ads\Resources\Campaigns\Pages\EditCampaign;
use App\Filament\Ads\Resources\Campaigns\Pages\ListCampaigns;
use App\Filament\Ads\Resources\Campaigns\RelationManagers\SpendsRelationManager;
use App\Models\Campaign;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

/** Campaigns: platform, budget, dates, UTM tags and the daily spend copied from the ad platform. */
class CampaignResource extends Resource
{
    protected static ?string $model = Campaign::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?int $navigationSort = 1;

    public static function getNavigationGroup(): ?string
    {
        return __('Campaigns');
    }

    public static function getModelLabel(): string
    {
        return __('Campaign');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Campaigns');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Campaign'))->columns(['default' => 1, 'lg' => 2])->schema([
                TextInput::make('name')->label(__('Name'))->required()->maxLength(120)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (?string $state, Get $get, Set $set, ?Campaign $record) => $record === null && blank($get('utm_campaign')) ? $set('utm_campaign', Str::slug(Str::ascii((string) $state), '_')) : null),
                Select::make('platform')->label(__('Platform'))->options(CampaignPlatform::options())->required()->native(false)->live()
                    ->afterStateUpdated(fn (?string $state, Set $set) => $state ? $set('utm_source', CampaignPlatform::from($state)->utmSource()) : null),
                Select::make('objective')->label(__('Objective'))->native(false)->options([
                    'leads' => __('Leads'), 'messages' => __('Messages'), 'traffic' => __('Traffic'),
                    'conversions' => __('Conversions'), 'awareness' => __('Awareness'),
                ]),
                Select::make('status')->label(__('Status'))->options(CampaignStatus::options())->required()->native(false)->default('draft'),
                DatePicker::make('starts_on')->label(__('Starts on'))->native(false),
                DatePicker::make('ends_on')->label(__('Ends on'))->native(false)->afterOrEqual('starts_on'),
            ]),
            Section::make(__('Budget'))->columns(['default' => 1, 'lg' => 4])->schema([
                TextInput::make('budget')->label(__('Budget'))->numeric()->minValue(0)->maxValue(99999999),
                Select::make('budget_type')->label(__('Budget type'))->options(['daily' => __('Daily'), 'lifetime' => __('Total')])->default('daily')->native(false)->required(),
                Select::make('currency')->label(__('Currency'))->options(array_combine($c = ['USD', 'EUR', 'SAR', 'AED', 'EGP', 'KWD', 'QAR'], $c))->default('USD')->native(false)->required(),
                TextInput::make('target_cpl')->label(__('Target cost per lead'))->numeric()->minValue(0)->maxValue(999999),
            ]),
            Section::make(__('UTM tags'))->description(__('Links built for this campaign carry these tags; visits and leads with the same utm_campaign are counted for it.'))
                ->columns(['default' => 1, 'lg' => 3])->schema([
                    TextInput::make('utm_source')->label('utm_source')->required()->maxLength(100)->regex('/^[a-z0-9._\-]+$/')->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('utm_medium')->label('utm_medium')->required()->maxLength(100)->default('cpc')->regex('/^[a-z0-9._\-]+$/')->extraInputAttributes(['dir' => 'ltr']),
                    TextInput::make('utm_campaign')->label('utm_campaign')->required()->maxLength(150)->regex('/^[A-Za-z0-9._\-]+$/')->extraInputAttributes(['dir' => 'ltr'])
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule)
                        ->helperText(__('Letters, numbers, dots, dashes and underscores. Must be unique.')),
                ]),
            Textarea::make('notes')->label(__('Notes'))->rows(3)->maxLength(5000)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $from = now()->subDays(29)->startOfDay();
        $to = now();
        $row = fn (Campaign $c, string $key) => app(AdReports::class)->byCampaign($from, $to)[$c->id][$key] ?? null;
        $money = fn (Campaign $c, ?float $v) => $v === null ? '—' : number_format($v, 2).' '.$c->currency;

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label(__('Campaign'))->searchable()->description(fn (Campaign $c) => $c->platform->label()),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (CampaignStatus $state) => $state->label())->color(fn (CampaignStatus $state) => $state->color()),
                TextColumn::make('visits')->label(__('Visits'))->state(fn (Campaign $c) => (int) $row($c, 'visits')),
                TextColumn::make('leads')->label(__('Leads'))->state(fn (Campaign $c) => (int) $row($c, 'leads')),
                TextColumn::make('cr')->label(__('Conv. rate'))->state(fn (Campaign $c) => ($v = $row($c, 'cr')) === null ? '—' : $v.'%'),
                TextColumn::make('spend')->label(__('Spend'))->state(fn (Campaign $c) => $money($c, $row($c, 'spend') ?: null)),
                TextColumn::make('cpl')->label(__('Cost per lead'))->state(fn (Campaign $c) => $money($c, $row($c, 'cpl')))
                    ->color(fn (Campaign $c) => ($cpl = $row($c, 'cpl')) !== null && $c->target_cpl !== null ? ($cpl <= (float) $c->target_cpl ? 'success' : 'danger') : null),
                TextColumn::make('utm_campaign')->label('utm_campaign')->toggleable(isToggledHiddenByDefault: true)->copyable(),
            ])
            ->description(__('Numbers for the last 30 days. Spend comes from the daily figures you enter in each campaign.'))
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(CampaignStatus::options()),
                SelectFilter::make('platform')->label(__('Platform'))->options(CampaignPlatform::options()),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()->modalDescription(__('Leads already received are kept; they just lose their campaign link.'))]);
    }

    public static function getRelations(): array
    {
        return [SpendsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCampaigns::route('/'),
            'create' => CreateCampaign::route('/create'),
            'edit' => EditCampaign::route('/{record}/edit'),
        ];
    }
}
