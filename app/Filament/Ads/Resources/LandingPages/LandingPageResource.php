<?php

namespace App\Filament\Ads\Resources\LandingPages;

use App\Ads\Reports\AdReports;
use App\Content\Publisher;
use App\Content\Subjects\LandingPageSubject;
use App\Filament\Ads\Resources\LandingPages\Pages\EditLandingPage;
use App\Filament\Ads\Resources\LandingPages\Pages\ListLandingPages;
use App\Models\LandingPage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Campaign landing pages and their A/B variants. */
class LandingPageResource extends Resource
{
    protected static ?string $model = LandingPage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRocketLaunch;

    protected static ?int $navigationSort = 1;

    public static function getNavigationGroup(): ?string
    {
        return __('Landing pages');
    }

    public static function getModelLabel(): string
    {
        return __('Landing page');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Landing pages');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['campaign:id,name', 'parent:id,slug']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label(__('Landing page'))
                    ->state(fn (LandingPage $r) => $r->tr('title').($r->isVariant() || $r->variants()->exists() ? '  ·  '.__('Variant :v', ['v' => $r->variant_label]) : ''))
                    ->description(fn (LandingPage $r) => '/lp/'.$r->publicSlug())
                    ->searchable(query: fn ($query, string $search) => $query->where('title', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%")),
                TextColumn::make('campaign.name')->label(__('Campaign'))->placeholder('—')->toggleable(),
                TextColumn::make('state')->label(__('Status'))->badge()
                    ->state(fn (LandingPage $r) => self::state($r))
                    ->color(fn (string $state) => $state === __('Live') ? 'success' : 'warning'),
                IconColumn::make('is_active')->label(__('Running'))->boolean(),
                TextColumn::make('weight')->label(__('A/B share'))->suffix('%')->visible(fn () => LandingPage::query()->whereNotNull('parent_id')->exists()),
                TextColumn::make('perf')->label(__('Visits → leads (30 days)'))
                    ->state(function (LandingPage $r) {
                        $s = app(AdReports::class)->landingTotals(now()->subDays(29)->startOfDay(), now())[$r->id] ?? ['visits' => 0, 'leads' => 0];

                        return $s['visits'].' → '.$s['leads'].($s['visits'] > 0 ? ' ('.round($s['leads'] / $s['visits'] * 100, 1).'%)' : '');
                    }),
            ])
            ->filters([
                SelectFilter::make('campaign_id')->label(__('Campaign'))->relationship('campaign', 'name'),
            ])
            ->recordActions([
                Action::make('edit')->label(__('Open editor'))->icon('heroicon-o-pencil-square')
                    ->url(fn (LandingPage $r) => static::getUrl('edit', ['record' => $r])),
                Action::make('open')->label(__('Open'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (LandingPage $r) => route('landing.show', ['locale' => 'ar', 'slug' => $r->publicSlug()]).($r->isVariant() ? '?variant='.$r->variant_label : ''))
                    ->openUrlInNewTab(),
                DeleteAction::make()
                    ->modalDescription(__('The page (and its variants, if it is the main version) stops working immediately. Leads already received are kept.')),
            ])
            ->recordUrl(fn (LandingPage $r) => static::getUrl('edit', ['record' => $r]));
    }

    public static function state(LandingPage $page): string
    {
        $publisher = app(Publisher::class);
        $subject = new LandingPageSubject($page);
        if ($publisher->live($subject->key()) === null) {
            return __('Not published');
        }

        return $publisher->hasUnpublishedChanges($subject) ? __('Unpublished changes') : __('Live');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLandingPages::route('/'),
            'edit' => EditLandingPage::route('/{record}/edit'),
        ];
    }
}
