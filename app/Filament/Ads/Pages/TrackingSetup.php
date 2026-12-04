<?php

namespace App\Filament\Ads\Pages;

use App\Ads\Tracking\Platform;
use App\Ads\Tracking\TrackingSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Pixels and tags: one tab per platform with an on/off switch, the ID and the lead event, plus the server-side
 * (Conversions API / Events API) token and the cookie banner. Only IDs are typed; no script code is accepted.
 *
 * @property-read Schema $form
 */
class TrackingSetup extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $slug = 'tracking';

    protected static ?int $navigationSort = 1;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationGroup(): ?string
    {
        return __('Tracking');
    }

    public static function getNavigationLabel(): string
    {
        return __('Pixels & tags');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Pixels & tags');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('Switch a platform on, paste its ID and choose the event recorded when someone sends a lead form. Changes reach the site immediately.');
    }

    public static function canAccess(): bool
    {
        return Gate::allows('manage-ads');
    }

    public function mount(): void
    {
        $this->reloadForm();
    }

    private function reloadForm(): void
    {
        $settings = app(TrackingSettings::class);
        $this->form->fill($settings->all() + ['secrets' => [], 'clear' => []]);
    }

    public function form(Schema $schema): Schema
    {
        $present = app(TrackingSettings::class)->secretsPresent();
        $tabs = array_map(fn (Platform $p) => Tab::make($p->label())->schema($this->platformSchema($p, $present)), Platform::cases());
        $tabs[] = Tab::make(__('Cookie banner'))->icon('heroicon-o-shield-check')->schema([
            Radio::make('consent.mode')->label(__('When do pixels load?'))->options([
                'banner' => __('Only after the visitor accepts the cookie banner (recommended)'),
                'off' => __('Straight away, without a banner'),
            ])->required(),
            Fieldset::make(__('Banner text'))->schema([
                Textarea::make('consent.text.ar')->label(__('Arabic'))->maxLength(300)->rows(2)->extraInputAttributes(['dir' => 'rtl']),
                Textarea::make('consent.text.en')->label(__('English'))->maxLength(300)->rows(2),
            ])->columns(['default' => 1, 'lg' => 2]),
            Fieldset::make(__('Buttons'))->schema([
                TextInput::make('consent.accept.ar')->label(__('Accept (Arabic)'))->maxLength(30),
                TextInput::make('consent.accept.en')->label(__('Accept (English)'))->maxLength(30),
                TextInput::make('consent.reject.ar')->label(__('Decline (Arabic)'))->maxLength(30),
                TextInput::make('consent.reject.en')->label(__('Decline (English)'))->maxLength(30),
            ])->columns(['default' => 1, 'lg' => 2]),
        ]);
        $tabs[] = Tab::make(__('Extra events'))->icon('heroicon-o-cursor-arrow-rays')->schema([
            Toggle::make('track_contact_clicks')->label(__('Record a "Contact" event when a visitor taps WhatsApp, phone or e-mail links')),
        ]);

        return $schema->statePath('data')->components([Tabs::make()->persistTabInQueryString()->tabs($tabs)]);
    }

    /** @param array<string, bool> $present */
    private function platformSchema(Platform $p, array $present): array
    {
        $k = $p->value;
        $fields = [
            Toggle::make("{$k}.enabled")->label(__('Active on the site'))->live(),
            TextInput::make("{$k}.id")->label(match ($p) {
                Platform::Ga4 => __('Measurement ID'),
                Platform::GoogleAds => __('Conversion ID'),
                Platform::Gtm => __('Container ID'),
                default => __('Pixel ID'),
            })->placeholder($p->idExample())->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])
                ->required(fn (Get $get) => (bool) $get("{$k}.enabled")),
        ];
        if ($p === Platform::GoogleAds) {
            $fields[] = TextInput::make("{$k}.lead_label")->label(__('Conversion label for leads'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])
                ->helperText(__('Google Ads › Goals › Conversions › your lead action › Tag setup: the part after the slash in send_to.'));
        } elseif ($p->leadEvents()) {
            $fields[] = Select::make("{$k}.lead_event")->label($p === Platform::Gtm ? __('dataLayer event name on lead') : __('Event recorded on lead'))
                ->options($p->leadEvents())->native(false)->required();
        }
        if ($p === Platform::Gtm) {
            $fields[] = Placeholder::make('gtm_note')->hiddenLabel()->content(__('Tags you add inside Tag Manager must use the hosts allowed by the site\'s security policy (Google, Meta, TikTok, Snapchat). Custom HTML tags with inline code are blocked for safety; use the built-in tag templates instead.'));
        }
        if ($p->hasServerApi()) {
            $secret = $p === Platform::Meta ? 'meta_capi_token' : 'tiktok_access_token';
            $fields[] = Section::make($p === Platform::Meta ? __('Conversions API (server-side)') : __('Events API (server-side)'))
                ->description(__('Sends each lead from the server too, so ad blockers and iOS limits do not hide it. Browser and server events share one ID, so the platform counts the lead once.'))
                ->schema([
                    Toggle::make("{$k}.server_enabled")->label(__('Send leads from the server')),
                    TextInput::make("secrets.{$secret}")->label(__('Access token'))->password()->autocomplete('new-password')->maxLength(1000)
                        ->placeholder($present[$secret] ? __('Saved — leave empty to keep it') : __('Not set'))
                        ->extraInputAttributes(['dir' => 'ltr']),
                    Toggle::make("clear.{$secret}")->label(__('Remove the saved token'))->visible($present[$secret]),
                    TextInput::make("{$k}.test_code")->label(__('Test event code (optional)'))->maxLength(40)->extraInputAttributes(['dir' => 'ltr'])
                        ->helperText(__('Only while testing in Events Manager; clear it afterwards.')),
                ])->collapsible();
        }

        return $fields;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label(__('Save'))->icon('heroicon-o-check')->keyBindings(['mod+s'])->action(fn () => $this->save()),
        ];
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $clear = array_keys(array_filter((array) ($state['clear'] ?? [])));
        try {
            app(TrackingSettings::class)->save($state, (array) ($state['secrets'] ?? []), $clear, auth()->user());
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($m, $k) => ["data.{$k}" => $m])->all());
        }
        $this->reloadForm();
        Notification::make()->success()->title(__('Tracking saved. The site uses it from now on.'))->send();
    }
}
