<?php

namespace App\Filament\Ads\Resources\Leads;

use App\Ads\Enums\LeadStage;
use App\Filament\Ads\Resources\Leads\Pages\ManageLeads;
use App\Models\ActivityLog;
use App\Models\ContactMessage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Leads for the media buyer: every message from the site's forms with where it came from (campaign, source,
 * landing page, ad click) and a sales pipeline (stage, value, notes). Deleting stays with the owner.
 */
class LeadResource extends Resource
{
    protected static ?string $model = ContactMessage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'leads';

    public static function getNavigationGroup(): ?string
    {
        return __('Leads');
    }

    public static function getModelLabel(): string
    {
        return __('Lead');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Leads');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ContactMessage::query()->where('lead_stage', LeadStage::New->value)->count();

        return $n ? (string) $n : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Grid::make(['default' => 1, 'md' => 2])->schema([
                TextEntry::make('name')->label(__('Name')),
                TextEntry::make('email')->label(__('E-mail'))->url(fn (ContactMessage $m) => 'mailto:'.$m->email)->copyable(),
                TextEntry::make('phone')->label(__('Phone'))->placeholder('—')->copyable()->extraAttributes(['dir' => 'ltr']),
                TextEntry::make('project_type')->label(__('Interested in'))->placeholder('—'),
                TextEntry::make('lead_stage')->label(__('Stage'))->badge()->formatStateUsing(fn (?LeadStage $state) => $state?->label())->color(fn (?LeadStage $state) => $state?->color()),
                TextEntry::make('lead_value')->label(__('Value'))->placeholder('—'),
                TextEntry::make('created_at')->label(__('Received'))->dateTime('Y-m-d H:i'),
            ]),
            TextEntry::make('message')->label(__('Message'))->placeholder('—')->extraAttributes(['style' => 'white-space:pre-wrap']),
            TextEntry::make('lead_notes')->label(__('Notes'))->placeholder('—')->extraAttributes(['style' => 'white-space:pre-wrap']),
            Section::make(__('Source'))->schema([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    TextEntry::make('campaign.name')->label(__('Campaign'))->placeholder('—'),
                    TextEntry::make('landingPage.slug')->label(__('Landing page'))->placeholder('—')->prefix('/lp/'),
                    TextEntry::make('utm_source')->label(__('Source'))->placeholder('(direct)'),
                    TextEntry::make('utm_medium')->label(__('Medium'))->placeholder('(none)'),
                    TextEntry::make('utm_campaign')->label('utm_campaign')->placeholder('—'),
                    TextEntry::make('utm_content')->label(__('Ad / creative (utm_content)'))->placeholder('—'),
                    TextEntry::make('utm_term')->label('utm_term')->placeholder('—'),
                    TextEntry::make('click_id_type')->label(__('Ad click ID'))->placeholder('—'),
                    TextEntry::make('referrer_host')->label(__('Referring site'))->placeholder('—'),
                    TextEntry::make('landing_path')->label(__('First page visited'))->placeholder('—'),
                ]),
            ])->collapsible(),
            Section::make(__('Server-side conversions'))->schema([
                KeyValueEntry::make('server_events')->hiddenLabel()
                    ->state(fn (ContactMessage $m) => collect($m->server_events ?? [])->map(fn ($r) => $r['ok'] ? '✓ '.__('Sent') : '✗ '.($r['error'] ?? __('Failed')))->all())
                    ->keyLabel(__('Platform'))->valueLabel(__('Result')),
            ])->collapsible()->collapsed()->visible(fn (ContactMessage $m) => ! empty($m->server_events)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['campaign:id,name', 'landingPage:id,slug']))
            ->defaultSort('created_at', 'desc')
            ->paginated([25, 50, 100])
            ->columns([
                TextColumn::make('lead_stage')->label(__('Stage'))->badge()
                    ->formatStateUsing(fn (?LeadStage $state) => $state?->label())->color(fn (?LeadStage $state) => $state?->color()),
                TextColumn::make('name')->label(__('Name'))->searchable(['name', 'email', 'phone'])->description(fn (ContactMessage $m) => $m->email),
                TextColumn::make('phone')->label(__('Phone'))->placeholder('—')->toggleable()->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('utm_source')->label(__('Source'))->placeholder('(direct)')
                    ->description(fn (ContactMessage $m) => $m->utm_medium),
                TextColumn::make('campaign.name')->label(__('Campaign'))->placeholder('—')->toggleable(),
                TextColumn::make('landingPage.slug')->label(__('Landing page'))->placeholder('—')->toggleable(),
                TextColumn::make('utm_content')->label(__('Ad / creative'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('lead_value')->label(__('Value'))->numeric(2)->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label(__('Received'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('lead_stage')->label(__('Stage'))->options(LeadStage::options()),
                SelectFilter::make('campaign_id')->label(__('Campaign'))->relationship('campaign', 'name'),
                SelectFilter::make('landing_page_id')->label(__('Landing page'))->relationship('landingPage', 'slug'),
                SelectFilter::make('utm_source')->label(__('Source'))
                    ->options(fn () => ContactMessage::query()->whereNotNull('utm_source')->distinct()->orderBy('utm_source')->limit(100)->pluck('utm_source', 'utm_source')->all()),
                Filter::make('received')->schema([
                    DatePicker::make('from')->label(__('From'))->native(false),
                    DatePicker::make('until')->label(__('Until'))->native(false),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d)->startOfDay()))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d)->endOfDay()))),
            ])
            ->recordActions([
                ViewAction::make()->slideOver(),
                Action::make('stage')->label(__('Update'))->icon('heroicon-o-flag')->color('gray')
                    ->schema([
                        Select::make('lead_stage')->label(__('Stage'))->options(LeadStage::options())->required()->native(false),
                        TextInput::make('lead_value')->label(__('Value (e.g. deal amount)'))->numeric()->minValue(0)->maxValue(9999999999),
                        Textarea::make('lead_notes')->label(__('Notes'))->rows(4)->maxLength(5000),
                    ])
                    ->fillForm(fn (ContactMessage $m) => ['lead_stage' => $m->lead_stage->value ?? 'new', 'lead_value' => $m->lead_value, 'lead_notes' => $m->lead_notes])
                    ->action(function (ContactMessage $m, array $data) {
                        $m->forceFill([
                            'lead_stage' => LeadStage::from($data['lead_stage']),
                            'lead_value' => $data['lead_value'] !== null && $data['lead_value'] !== '' ? $data['lead_value'] : null,
                            'lead_notes' => $data['lead_notes'] ?? null,
                        ])->save();
                        ActivityLog::record('lead_updated', __('Lead').': '.$m->name.' → '.LeadStage::from($data['lead_stage'])->label(), null);
                    }),
            ])
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('bulkStage')->label(__('Set stage'))->icon('heroicon-o-flag')
                    ->schema([Select::make('lead_stage')->label(__('Stage'))->options(LeadStage::options())->required()->native(false)])
                    ->action(fn (Collection $records, array $data) => $records->each(fn ($m) => $m->forceFill(['lead_stage' => LeadStage::from($data['lead_stage'])])->save()))
                    ->deselectRecordsAfterCompletion(),
            ])]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeads::route('/')];
    }
}
