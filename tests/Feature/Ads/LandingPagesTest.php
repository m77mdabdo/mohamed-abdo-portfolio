<?php

namespace Tests\Feature\Ads;

use App\Ads\Landing\LandingDraftWriter;
use App\Ads\Landing\VariantPicker;
use App\Content\Publisher;
use App\Content\Subjects\LandingPageSubject;
use App\Filament\Ads\Resources\LandingPages\Pages\EditLandingPage;
use App\Filament\Ads\Resources\LandingPages\Pages\ListLandingPages;
use App\Models\ContactMessage;
use App\Models\LandingPage;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Landing pages: drafts never reach visitors, publishing does, A/B variants split traffic and leads carry the page. */
class LandingPagesTest extends TestCase
{
    use RefreshDatabase;

    private const UA = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Safari/605.1.15';

    private function buyer(): User
    {
        return User::factory()->mediaBuyer()->create();
    }

    private function landing(string $slug = 'free-audit'): LandingPage
    {
        return app(LandingDraftWriter::class)->create(['ar' => 'تدقيق مجاني', 'en' => 'Free audit'], $slug, null);
    }

    public function test_new_landing_page_starts_with_ready_sections_and_is_hidden_until_published(): void
    {
        $this->importReference();
        $page = $this->landing();
        $this->assertSame(LandingDraftWriter::STARTER, $page->sections()->pluck('type')->all());

        $this->get('/en/lp/free-audit')->assertNotFound();
        app(Publisher::class)->publish(new LandingPageSubject($page), $this->buyer());
        $html = $this->withHeader('User-Agent', self::UA)->get('/en/lp/free-audit')->assertOk()->getContent();

        $this->assertStringContainsString('Free audit', $html);
        $this->assertStringContainsString('name="landing_page" value="'.$page->id.'"', $html);
        $this->assertStringContainsString('class="top wrap landing-top"', $html);   // focused header
        $this->assertStringNotContainsString('id="drawer"', $html);                  // no site menu
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
    }

    public function test_draft_edits_do_not_change_the_live_page_until_published(): void
    {
        $this->importReference();
        $page = $this->landing();
        app(Publisher::class)->publish(new LandingPageSubject($page));
        $this->actingAs($this->buyer());
        Filament::setCurrentPanel(Filament::getPanel('ads'));

        Livewire::test(EditLandingPage::class, ['record' => $page->id])
            ->set('data.title.en', 'Website audit — 48h')
            ->call('saveDraft')->assertHasNoErrors();

        $this->get('/en/lp/free-audit')->assertOk()->assertDontSee('Website audit — 48h');
        $preview = URL::temporarySignedRoute('landing.preview', now()->addMinutes(5), ['locale' => 'en', 'landing' => $page->id]);
        $this->get($preview)->assertOk()->assertSee('Website audit — 48h');

        Livewire::test(EditLandingPage::class, ['record' => $page->id])->callAction('publish')->assertHasNoErrors();
        $this->get('/en/lp/free-audit')->assertOk()->assertSee('Website audit — 48h');
    }

    public function test_previews_are_signed_and_closed_to_editors(): void
    {
        $this->importReference();
        $page = $this->landing();
        $url = URL::temporarySignedRoute('landing.preview', now()->addMinutes(5), ['locale' => 'en', 'landing' => $page->id]);

        $this->get($url)->assertRedirect(route('filament.ads.auth.login'));
        $this->actingAs($this->editor())->get($url)->assertForbidden();
        $this->actingAs($this->buyer())->get('/preview-lp/en/'.$page->id)->assertForbidden(); // unsigned
        $this->actingAs($this->buyer())->get($url)->assertOk();
    }

    public function test_ab_variants_split_visitors_and_stay_sticky(): void
    {
        $this->importReference();
        $a = $this->landing();
        $b = app(LandingDraftWriter::class)->duplicateAsVariant($a);
        $this->assertSame('B', $b->variant_label);
        $this->assertSame($a->sections()->count(), $b->sections()->count());
        $b->title = ['ar' => 'نسخة ب', 'en' => 'Version B'];
        $b->save();
        foreach ([$a, $b] as $p) {
            app(Publisher::class)->publish(new LandingPageSubject($p->refresh()));
        }

        $seen = [];
        for ($i = 0; $i < 30; $i++) {
            $html = $this->withHeader('User-Agent', self::UA)->get('/en/lp/free-audit')->getContent();
            $seen[str_contains($html, 'Version B') ? 'B' : 'A'] = true;
        }
        $this->assertCount(2, $seen, 'both versions are shown at 50/50');

        $response = $this->withHeader('User-Agent', self::UA)->get('/en/lp/free-audit?variant=B')->assertSee('Version B');
        $this->assertNull($response->getCookie('ma_lp_'.$a->id, false)); // forcing a version for QA never changes the split cookie

        $this->withCookie('ma_lp_'.$a->id, (string) $b->id)->get('/en/lp/free-audit')->assertSee('Version B');

        $b->forceFill(['weight' => 0])->save();
        for ($i = 0; $i < 10; $i++) {
            $this->withHeader('User-Agent', self::UA)->get('/en/lp/free-audit')->assertDontSee('Version B');
        }
    }

    public function test_variant_picker_is_weighted_and_respects_memory(): void
    {
        $this->assertSame(2, VariantPicker::pick([1 => 50, 2 => 50], 2));
        $this->assertSame(1, VariantPicker::pick([1 => 70, 2 => 30], null, fn () => 70));
        $this->assertSame(2, VariantPicker::pick([1 => 70, 2 => 30], null, fn () => 71));
        $this->assertSame(1, VariantPicker::pick([1 => 0, 2 => 0], null));
        $this->assertNull(VariantPicker::pick([]));
        $this->assertSame(1, VariantPicker::pick([1 => 50], 99, fn () => 1)); // a stopped variant is not remembered
    }

    public function test_views_are_counted_once_per_session_and_leads_carry_the_landing_page(): void
    {
        $this->importReference();
        $page = $this->landing();
        app(Publisher::class)->publish(new LandingPageSubject($page));

        $this->withHeader('User-Agent', self::UA)->get('/en/lp/free-audit?utm_source=tiktok&utm_campaign=audit_q4')->assertOk();
        $this->withHeader('User-Agent', self::UA)->get('/en/lp/free-audit')->assertOk();
        $this->assertSame(1, (int) DB::table('ad_daily_stats')->where('landing_page_id', $page->id)->sum('visits'));
        $this->assertSame('tiktok', DB::table('ad_daily_stats')->where('landing_page_id', $page->id)->value('source'));

        $this->postJson('/en/contact-message', [
            'name' => 'Omar', 'email' => 'omar@example.com', 'phone' => '+20 100 123 4567', 'landing_page' => $page->id,
            'submission_key' => (string) Str::uuid(),
        ])->assertOk();
        $lead = ContactMessage::query()->sole();
        $this->assertSame($page->id, $lead->landing_page_id);
        $this->assertSame('+20 100 123 4567', $lead->phone);
    }

    public function test_inactive_landing_page_is_offline_at_once(): void
    {
        $this->importReference();
        $page = $this->landing();
        app(Publisher::class)->publish(new LandingPageSubject($page));
        $page->forceFill(['is_active' => false])->save();
        $this->get('/en/lp/free-audit')->assertNotFound();
    }

    public function test_media_buyer_creates_a_landing_page_from_the_dashboard(): void
    {
        $this->importReference();
        $this->actingAs($this->buyer());
        Filament::setCurrentPanel(Filament::getPanel('ads'));

        Livewire::test(ListLandingPages::class)
            ->callAction('newLanding', ['title_ar' => 'عرض', 'title_en' => 'Offer', 'slug' => 'Spring Offer!'])
            ->assertHasNoErrors();
        $page = LandingPage::query()->sole();
        $this->assertSame('spring-offer', $page->slug);
        $this->get('/ads/landing-pages')->assertOk()->assertSee('/lp/spring-offer');
        $this->get('/ads/landing-pages/'.$page->id.'/edit')->assertOk();
    }

    public function test_lead_form_section_is_in_the_site_page_library_too(): void
    {
        $this->importReference();
        $this->actingAs($this->owner()->forceFill(['locale' => 'en']));
        $this->get('/admin/pages/'.$this->home()->id.'/edit')->assertOk()->assertSee('Lead form');
    }
}
