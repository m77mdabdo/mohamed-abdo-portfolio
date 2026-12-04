<?php

namespace App\Filament\Ads\Resources\TrackingLinks;

use App\Filament\Ads\Resources\TrackingLinks\Pages\ManageTrackingLinks;
use App\Models\Campaign;
use App\Models\LandingPage;
use App\Models\Page;
use App\Models\TrackingLink;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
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
use Illuminate\Support\HtmlString;

/** UTM link builder: choose a page of the site, a campaign and tags; the full link is built and saved. */
class TrackingLinkResource extends Resource
{
    protected static ?string $model = TrackingLink::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLink;

    protected static ?int $navigationSort = 2;

    public static function getNavigationGroup(): ?string
    {
        return __('Campaigns');
    }

    public static function getModelLabel(): string
    {
        return __('Campaign link');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Campaign links (UTM)');
    }

    private const TAG = '/^[A-Za-z0-9._\-]+$/';

    public static function form(Schema $schema): Schema
    {
        $preview = function (Get $get) {
            $landing = $get('landing_page_id') ? LandingPage::query()->with('parent')->find($get('landing_page_id')) : null;

            return TrackingLink::build([
                'destination' => $get('destination'), 'page_slug' => $get('page_slug'), 'locale' => $get('locale'),
                'landing_slug' => $landing?->publicSlug(),
                'utm_source' => $get('utm_source'), 'utm_medium' => $get('utm_medium'), 'utm_campaign' => $get('utm_campaign'),
                'utm_term' => $get('utm_term'), 'utm_content' => $get('utm_content'),
            ]);
        };

        return $schema->components([
            Section::make(__('Where the link goes'))->columns(['default' => 1, 'lg' => 2])->schema([
                TextInput::make('label')->label(__('Name (for you)'))->required()->maxLength(120)->columnSpanFull(),
                Radio::make('destination')->label(__('Page'))->options(['landing' => __('A landing page'), 'home' => __('Home page'), 'page' => __('Another page of the site')])
                    ->default('landing')->required()->live()->inline(),
                Radio::make('locale')->label(__('Language'))->options(['ar' => 'العربية', 'en' => 'English'])->default('ar')->required()->live()->inline(),
                Select::make('landing_page_id')->label(__('Landing page'))->native(false)->live()
                    ->options(fn () => LandingPage::query()->whereNull('parent_id')->orderByDesc('id')->get()->mapWithKeys(fn (LandingPage $p) => [$p->id => $p->tr('title').' — /lp/'.$p->slug]))
                    ->visible(fn (Get $get) => $get('destination') === 'landing')->required(fn (Get $get) => $get('destination') === 'landing'),
                Select::make('page_slug')->label(__('Page'))->native(false)->live()
                    ->options(fn () => Page::query()->whereNotNull('slug')->where(fn ($q) => $q->whereNull('key')->orWhere('key', '!=', 'home'))->ordered()->get()->mapWithKeys(fn (Page $p) => [$p->slug => $p->tr('title')]))
                    ->visible(fn (Get $get) => $get('destination') === 'page')->required(fn (Get $get) => $get('destination') === 'page'),
            ]),
            Section::make(__('Tags'))->columns(['default' => 1, 'lg' => 3])->schema([
                Select::make('campaign_id')->label(__('Campaign'))->native(false)->live()->columnSpanFull()
                    ->options(fn () => Campaign::query()->orderByDesc('id')->limit(200)->pluck('name', 'id'))
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        if ($state && ($c = Campaign::query()->find($state))) {
                            $set('utm_source', $c->utm_source);
                            $set('utm_medium', $c->utm_medium);
                            $set('utm_campaign', $c->utm_campaign);
                        }
                    })
                    ->helperText(__('Choosing a campaign fills its tags.')),
                TextInput::make('utm_source')->label('utm_source')->required()->maxLength(100)->regex(self::TAG)->live(onBlur: true)->extraInputAttributes(['dir' => 'ltr'])->placeholder('facebook'),
                TextInput::make('utm_medium')->label('utm_medium')->required()->maxLength(100)->regex(self::TAG)->live(onBlur: true)->extraInputAttributes(['dir' => 'ltr'])->placeholder('cpc'),
                TextInput::make('utm_campaign')->label('utm_campaign')->required()->maxLength(150)->regex(self::TAG)->live(onBlur: true)->extraInputAttributes(['dir' => 'ltr']),
                TextInput::make('utm_content')->label(__('utm_content (ad / creative)'))->maxLength(150)->regex(self::TAG)->live(onBlur: true)->extraInputAttributes(['dir' => 'ltr'])->placeholder('video_a'),
                TextInput::make('utm_term')->label(__('utm_term (audience / keyword)'))->maxLength(150)->regex(self::TAG)->live(onBlur: true)->extraInputAttributes(['dir' => 'ltr']),
            ]),
            Placeholder::make('url')->label(__('Your link'))->columnSpanFull()
                ->content(fn (Get $get) => new HtmlString('<code dir="ltr" style="word-break:break-all;user-select:all">'.e($preview($get)).'</code>')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['campaign:id,name', 'landingPage.parent']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('label')->label(__('Name'))->searchable()->description(fn (TrackingLink $l) => $l->campaign?->name),
                TextColumn::make('link')->label(__('Link'))->state(fn (TrackingLink $l) => $l->url())->copyable()->copyMessage(__('Link copied'))
                    ->limit(70)->tooltip(fn (TrackingLink $l) => $l->url())->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('utm_content')->label('utm_content')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label(__('Created'))->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('campaign_id')->label(__('Campaign'))->relationship('campaign', 'name')])
            ->recordActions([
                EditAction::make(),
                ReplicateAction::make()->label(__('Duplicate'))->excludeAttributes(['created_by']),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageTrackingLinks::route('/')];
    }
}
