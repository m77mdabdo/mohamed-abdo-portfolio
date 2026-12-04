<?php

namespace App\Filament\Ads\Resources\LandingPages\Pages;

use App\Ads\Landing\LandingDraftWriter;
use App\Content\Contracts\ContentSubject;
use App\Content\Subjects\LandingPageSubject;
use App\Filament\Ads\Resources\LandingPages\LandingPageResource;
use App\Filament\Concerns\HasPublishingActions;
use App\Filament\Resources\Pages\Pages\EditPageContent;
use App\Filament\Support\MediaPicker;
use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\LandingPage;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Landing page editor: the same section library as the site's page editor (plus the lead form, benefits and FAQ
 * sections), draft / preview / publish / history, and the A/B test settings. Address, campaign, on/off and the
 * A/B share apply at once; content changes reach visitors only when published.
 *
 * @property LandingPage $record
 * @property-read Schema $form
 */
class EditLandingPage extends ResourcePage
{
    use HasPublishingActions;
    use InteractsWithRecord;

    protected static string $resource = LandingPageResource::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public int $lockVersion = 0;

    public function mount(int|string $record): void
    {
        $resolved = $this->resolveRecord($record);
        abort_unless($resolved instanceof LandingPage, 404);
        $this->record = $resolved;
        $this->reloadForm();
    }

    protected function reloadForm(): void
    {
        $page = $this->record->refresh()->load(['sections', 'parent', 'variants']);
        $this->lockVersion = (int) $page->lock_version;
        $seo = $page->seo ?? [];
        $this->form->fill([
            'title' => $page->title,
            'focused' => $page->focused,
            'seo' => [
                'title' => $seo['title'] ?? ['en' => '', 'ar' => ''],
                'description' => $seo['description'] ?? ['en' => '', 'ar' => ''],
                'image' => $seo['image'] ?? null,
                'noindex' => $seo['noindex'] ?? true,
            ],
            'live' => [
                'slug' => $page->slug,
                'campaign_id' => $page->campaign_id,
                'is_active' => $page->is_active,
                'weight' => $page->weight,
            ],
            'sections' => $page->sections->map(fn ($s) => [
                'type' => $s->type,
                'data' => ['uid' => $s->uid, 'visible' => $s->is_visible, 'anchor' => $s->anchor, 'preset' => $s->preset, 'data' => $s->data],
            ])->values()->all(),
        ]);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Landing page').': '.$this->record->tr('title').($this->record->isVariant() || $this->record->variants->isNotEmpty() ? ' ('.$this->record->variant_label.')' : '');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->publishingStatus();
    }

    public function getBreadcrumbs(): array
    {
        return [LandingPageResource::getUrl() => __('Landing pages'), '#' => $this->record->tr('title')];
    }

    protected function subject(): ContentSubject
    {
        return new LandingPageSubject($this->record);
    }

    protected function publishAbility(): string
    {
        return 'manage-ads';
    }

    protected function previewUrl(string $locale): ?string
    {
        return URL::temporarySignedRoute('landing.preview', now()->addMinutes(30), ['locale' => $locale, 'landing' => $this->record->id]);
    }

    protected function getHeaderActions(): array
    {
        return [
            ...$this->publishingActions(),
            Action::make('variant')->label(__('Create A/B variant'))->icon('heroicon-o-beaker')->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('Copies this page into a new variant. Visitors of the same address are then split between the versions; reports compare their conversion rates.'))
                ->action(function () {
                    $copy = app(LandingDraftWriter::class)->duplicateAsVariant($this->record, auth()->id());
                    Notification::make()->success()->title(__('Variant :v created. Edit it, then publish it to start the test.', ['v' => $copy->variant_label]))->send();
                    $this->redirect(LandingPageResource::getUrl('edit', ['record' => $copy]));
                }),
            Action::make('live')->label(__('Open live page'))->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->link()
                ->url(fn () => route('landing.show', ['locale' => app()->getLocale(), 'slug' => $this->record->publicSlug()]).($this->record->isVariant() ? '?variant='.$this->record->variant_label : ''))
                ->openUrlInNewTab(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Tabs::make()->persistTabInQueryString()->tabs([
                Tab::make(__('Sections'))->icon('heroicon-o-rectangle-stack')->schema([EditPageContent::sectionsBuilder()]),
                Tab::make(__('Address, campaign & A/B test'))->icon('heroicon-o-beaker')->schema($this->liveSchema()),
                Tab::make(__('Page settings & SEO'))->icon('heroicon-o-cog-6-tooth')->schema($this->settingsSchema()),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('saveDraft')]);
    }

    /** Settings that apply immediately (not part of the published content). */
    private function liveSchema(): array
    {
        $variant = $this->record->isVariant();
        $siblings = $variant ? $this->record->parent?->variants()->count() + 1 : $this->record->variants()->count() + 1;

        return [
            Placeholder::make('applies')->hiddenLabel()->content(__('These settings apply as soon as you save.')),
            Section::make()->schema(array_filter([
                $variant ? null : TextInput::make('live.slug')->label(__('Address'))->prefix('/'.app()->getLocale().'/lp/')->required()->maxLength(80)
                    ->extraInputAttributes(['dir' => 'ltr'])->helperText(__('Changing it breaks links already used in ads.')),
                $variant ? Placeholder::make('variant_of')->label(__('Variant of'))
                    ->content(fn () => new HtmlString(e($this->record->parent?->tr('title')).' — /lp/'.e($this->record->publicSlug()))) : null,
                Select::make('live.campaign_id')->label(__('Campaign'))->native(false)->placeholder(__('None'))
                    ->options(fn () => Campaign::query()->orderByDesc('id')->limit(200)->pluck('name', 'id')),
                Toggle::make('live.is_active')->label($variant ? __('This variant takes part in the test') : __('The page is online')),
                $siblings > 1 ? TextInput::make('live.weight')->label(__('Share of visitors (relative weight)'))->numeric()->minValue(0)->maxValue(100)->suffix('%')
                    ->helperText(__('Versions with weights 50 and 50 get half of the visitors each; 0 stops showing this version.')) : null,
            ])),
        ];
    }

    private function settingsSchema(): array
    {
        return [
            Section::make(__('Page'))->schema([
                Fieldset::make(__('Title (browser tab, reports)'))->schema([
                    TextInput::make('title.ar')->label(__('Arabic'))->required()->maxLength(80)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('title.en')->label(__('English'))->required()->maxLength(80),
                ])->columns(['default' => 1, 'lg' => 2]),
                Toggle::make('focused')->label(__('Focused page: hide the site menu and footer'))->helperText(__('Recommended for ads: visitors stay on the offer.')),
            ]),
            Section::make(__('Search engines & sharing'))->schema([
                Fieldset::make(__('Title when shared (leave empty to use the page title)'))->schema([
                    TextInput::make('seo.title.ar')->label(__('Arabic'))->maxLength(70)->extraInputAttributes(['dir' => 'rtl']),
                    TextInput::make('seo.title.en')->label(__('English'))->maxLength(70),
                ])->columns(['default' => 1, 'lg' => 2]),
                Fieldset::make(__('Description when shared'))->schema([
                    Textarea::make('seo.description.ar')->label(__('Arabic'))->maxLength(170)->rows(2)->extraInputAttributes(['dir' => 'rtl']),
                    Textarea::make('seo.description.en')->label(__('English'))->maxLength(170)->rows(2),
                ])->columns(['default' => 1, 'lg' => 2]),
                MediaPicker::make('seo.image', 'Sharing image (leave empty to use the site image)'),
                Toggle::make('seo.noindex')->label(__('Hide this page from search engines (recommended for ad pages)')),
            ]),
        ];
    }

    public function saveDraft(bool $notify = true): bool
    {
        try {
            $state = $this->form->getState();
            $sections = array_map(fn (array $item) => [
                'type' => $item['type'],
                'uid' => $item['data']['uid'] ?? null,
                'visible' => $item['data']['visible'] ?? true,
                'anchor' => $item['data']['anchor'] ?? null,
                'preset' => $item['data']['preset'] ?? null,
                'data' => $item['data']['data'] ?? [],
            ], array_values($state['sections'] ?? []));

            $this->saveLiveSettings((array) ($state['live'] ?? []));
            app(LandingDraftWriter::class)->save($this->record, [
                'title' => $state['title'] ?? $this->record->title,
                'focused' => $state['focused'] ?? true,
                'seo' => $state['seo'] ?? [],
            ], $sections, $this->lockVersion);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(__('Not saved'))->body(collect($e->errors())->flatten()->first())->persistent()->send();
            if (! array_intersect(array_keys($e->errors()), ['lock', 'slug', 'sections'])) {
                throw $e;
            }

            return false;
        }

        $this->reloadForm();
        if ($notify) {
            Notification::make()->success()->title(__('Draft saved. The live page has not changed.'))->send();
        }

        return true;
    }

    private function saveLiveSettings(array $live): void
    {
        $page = $this->record;
        if (! $page->isVariant() && isset($live['slug'])) {
            $slug = LandingDraftWriter::normaliseSlug((string) $live['slug']);
            LandingDraftWriter::assertSlugAvailable($slug, $page->id);
            $page->slug = $slug;
        }
        $campaign = $live['campaign_id'] ?? null;
        $page->campaign_id = is_numeric($campaign) && Campaign::query()->whereKey((int) $campaign)->exists() ? (int) $campaign : null;
        $page->is_active = (bool) ($live['is_active'] ?? true);
        if (isset($live['weight']) && is_numeric($live['weight'])) {
            $page->weight = max(0, min(100, (int) $live['weight']));
        }
        if ($page->isDirty()) {
            $page->save();
            ActivityLog::record('ads_landing_settings', __('Landing page').': '.$page->tr('title'), $page->subjectKey(), $page->getChanges());
        }
    }
}
