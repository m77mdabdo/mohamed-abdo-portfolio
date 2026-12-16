<?php

namespace Tests\Feature;

use App\Content\Import\ReferenceImporter;
use App\Content\Publisher;
use App\Content\Subjects\ProjectSubject;
use App\Models\ContentRevision;
use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** New reference projects reach a running site through a migration, without overwriting the owner's edits. */
class ReferenceProjectUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_16_000100_add_december_2026_projects.php';

    /** A site imported before December 2026: the old "Cashier System" entry, no Nuzul, no Creative Store. */
    private function siteFromBeforeTheUpdate(): Project
    {
        $this->importReference();
        Project::query()->whereIn('slug', ['nuzul', 'restaurant-pos', 'creative-store'])->get()->each->delete();
        $cashier = Project::query()->create([
            'slug' => 'cashier', 'title' => ['en' => 'Cashier System', 'ar' => 'نظام الكاشير'],
            'kind' => ['en' => 'Restaurant point of sale', 'ar' => 'نظام نقاط بيع للمطاعم'],
            'status_label' => ['en' => 'On GitHub', 'ar' => 'على GitHub'], 'status_tone' => 'neutral', 'year' => '—',
            'summary' => ['en' => 'Old summary', 'ar' => 'ملخص قديم'], 'sort_order' => 9,
        ]);
        app(Publisher::class)->publish(new ProjectSubject($cashier->refresh()));

        return $cashier;
    }

    private function runMigration(): void
    {
        (require database_path('migrations/'.self::MIGRATION))->up();
    }

    public function test_running_site_gets_the_new_projects_and_the_upgraded_pos(): void
    {
        $cashier = $this->siteFromBeforeTheUpdate();
        $lastSort = (int) Project::query()->max('sort_order');

        $this->runMigration();

        $pos = $cashier->refresh();
        $this->assertSame('restaurant-pos', $pos->slug);
        $this->assertSame('Restaurant POS', $pos->title['en']);
        $this->assertSame(9, $pos->sort_order);                       // keeps its place
        $this->assertSame(4, $pos->gallery()->count());
        $this->assertNotNull($pos->cover_media_id);
        $this->assertFalse(app(Publisher::class)->hasUnpublishedChanges(new ProjectSubject($pos)));

        $this->get('/en/projects/cashier')->assertStatus(301)->assertRedirect('/en/projects/restaurant-pos');
        $this->get('/en/projects/restaurant-pos')->assertOk()->assertSee('Restaurant POS — screen 4');

        foreach (['nuzul' => 6, 'creative-store' => 6] as $slug => $shots) {
            $project = Project::query()->where('slug', $slug)->firstOrFail();
            $this->assertGreaterThan($lastSort, $project->sort_order); // after the owner's projects
            $this->assertSame($shots, $project->gallery()->count());
            $this->assertTrue(ContentRevision::query()->where('subject', $project->subjectKey())->exists());
        }
        $this->get('/ar/projects/nuzul')->assertOk()->assertSee('نُزُل')->assertSee('https://hotels.mohamedabdoo.com', false);
        $this->get('/en/work')->assertSee('/en/projects/creative-store', false);
    }

    public function test_running_it_again_adds_nothing(): void
    {
        $this->siteFromBeforeTheUpdate();
        $this->runMigration();
        $count = Project::query()->count();
        $revisions = ContentRevision::query()->count();

        $this->assertSame([], app(ReferenceImporter::class)->addProjects(['nuzul', 'restaurant-pos', 'creative-store']));
        $this->assertFalse(app(ReferenceImporter::class)->replaceProject('cashier', 'Cashier System', 'restaurant-pos'));
        $this->assertSame($count, Project::query()->count());
        $this->assertSame($revisions, ContentRevision::query()->count());
    }

    public function test_an_edited_cashier_entry_is_left_alone(): void
    {
        $cashier = $this->siteFromBeforeTheUpdate();
        $cashier->update(['title' => ['en' => 'My POS', 'ar' => 'الكاشير بتاعي']]);
        app(Publisher::class)->publish(new ProjectSubject($cashier));

        $this->runMigration();

        $this->assertSame('My POS', $cashier->refresh()->title['en']);
        $this->assertSame('cashier', $cashier->slug);
        $this->assertTrue(Project::query()->where('slug', 'restaurant-pos')->exists()); // added next to it instead
    }

    public function test_unpublished_changes_are_never_published_by_the_update(): void
    {
        $cashier = $this->siteFromBeforeTheUpdate();
        $cashier->update(['summary' => ['en' => 'Draft in progress', 'ar' => 'مسودة']]);

        $this->runMigration();

        $this->assertSame('Draft in progress', $cashier->refresh()->summary['en']);
        $this->assertSame('cashier', $cashier->slug);
        $this->get('/en/projects/cashier')->assertOk()->assertDontSee('Draft in progress');
    }

    public function test_it_does_nothing_on_a_fresh_install(): void
    {
        Storage::fake('public');
        Queue::fake();
        $this->runMigration();
        $this->assertSame(0, Project::query()->count());
    }

    private function saudiInvestmentCheck(): Project
    {
        $this->importReference();
        $project = Project::query()->create([
            'slug' => 'saudi-investment-check', 'title' => ['en' => 'Saudi Investment Check', 'ar' => 'فحص الاستثمار في السعودية'],
            'kind' => ['en' => 'Event lead-capture experience', 'ar' => 'تجربة جمع عملاء للمعارض'],
            'status_label' => ['en' => 'Live', 'ar' => 'منشور'], 'status_tone' => 'live',
            'summary' => ['en' => 'Saudi summary', 'ar' => 'ملخص'], 'sort_order' => 7,
        ]);
        app(Publisher::class)->publish(new ProjectSubject($project->refresh()));
        $this->get('/en/projects/saudi-investment-check')->assertOk();

        return $project;
    }

    public function test_saudi_investment_check_is_hidden_from_the_site_but_kept(): void
    {
        $project = $this->saudiInvestmentCheck();

        (require database_path('migrations/2026_12_16_000200_hide_saudi_investment_check.php'))->up();

        $this->get('/en/projects/saudi-investment-check')->assertNotFound();
        $this->get('/ar/work')->assertDontSee('/ar/projects/saudi-investment-check', false);
        $this->get('/en')->assertDontSee('Saudi Investment Check');
        $this->assertFalse($project->refresh()->is_visible); // hidden, not deleted: one switch brings it back
    }

    public function test_hiding_never_publishes_the_owners_unpublished_changes(): void
    {
        $project = $this->saudiInvestmentCheck();
        $project->update(['summary' => ['en' => 'Draft in progress', 'ar' => 'مسودة']]);

        (require database_path('migrations/2026_12_16_000200_hide_saudi_investment_check.php'))->up();

        $this->assertFalse($project->refresh()->is_visible);
        $this->get('/en/projects/saudi-investment-check')->assertOk()->assertDontSee('Draft in progress');
    }
}
