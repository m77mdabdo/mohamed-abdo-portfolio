<?php

namespace App\Ads\Landing;

use App\Content\Sections\SectionListWriter;
use App\Content\Sections\SectionRegistry;
use App\Models\ActivityLog;
use App\Models\LandingPage;
use App\Models\LandingSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves the landing page editor into the working copy (draft) — never the live version — and creates new
 * landing pages and A/B variants. Uses optimistic locking like the site's page editor.
 */
final class LandingDraftWriter
{
    /** Sections a new landing page starts with (edited afterwards like any other section). */
    public const STARTER = ['page_header', 'features', 'lead_form', 'faq'];

    public function __construct(private readonly SectionListWriter $sections, private readonly SectionRegistry $registry) {}

    /** @param array{title?: array, slug?: string, seo?: array, focused?: bool} $attributes */
    public function save(LandingPage $page, array $attributes, array $sections, int $expectedLockVersion): LandingPage
    {
        return DB::transaction(function () use ($page, $attributes, $sections, $expectedLockVersion) {
            $bumped = LandingPage::query()->whereKey($page->id)->where('lock_version', $expectedLockVersion)->increment('lock_version');
            if ($bumped === 0) {
                throw ValidationException::withMessages(['lock' => __('Someone else saved this page while you were editing. Reload to see their version, then apply your changes again.')]);
            }

            if (isset($attributes['title'])) {
                $page->title = ['en' => trim((string) ($attributes['title']['en'] ?? '')), 'ar' => trim((string) ($attributes['title']['ar'] ?? ''))];
            }
            if (isset($attributes['seo'])) {
                $seo = $attributes['seo'];
                $page->seo = [
                    'title' => ['en' => mb_substr(trim((string) ($seo['title']['en'] ?? '')), 0, 70), 'ar' => mb_substr(trim((string) ($seo['title']['ar'] ?? '')), 0, 70)],
                    'description' => ['en' => mb_substr(trim((string) ($seo['description']['en'] ?? '')), 0, 170), 'ar' => mb_substr(trim((string) ($seo['description']['ar'] ?? '')), 0, 170)],
                    'image' => is_numeric($seo['image'] ?? null) ? (int) $seo['image'] : null,
                    'noindex' => (bool) ($seo['noindex'] ?? true),
                ];
            }
            if (array_key_exists('focused', $attributes)) {
                $page->focused = (bool) $attributes['focused'];
            }
            $page->save();
            $this->sections->write(LandingSection::class, 'landing_page_id', $page->id, $sections);
            ActivityLog::record('draft_saved', __('Landing page').': '.$page->tr('title'), $page->subjectKey());

            return $page->refresh();
        });
    }

    /** A new landing page with the starter sections. */
    public function create(array $title, string $slug, ?int $campaignId, ?int $by = null): LandingPage
    {
        $slug = self::normaliseSlug($slug);
        self::assertSlugAvailable($slug);

        return DB::transaction(function () use ($title, $slug, $campaignId, $by) {
            $page = new LandingPage(['title' => $title, 'slug' => $slug, 'campaign_id' => $campaignId, 'seo' => ['noindex' => true], 'variant_label' => 'A', 'weight' => 50]);
            $page->created_by = $by;
            $page->save();
            foreach (self::STARTER as $i => $key) {
                $type = $this->registry->get($key);
                if ($type) {
                    LandingSection::query()->create([
                        'landing_page_id' => $page->id, 'type' => $key, 'sort_order' => $i + 1, 'is_visible' => true,
                        'anchor' => $type->defaultAnchor(), 'preset' => array_key_first($type->presets()),
                        'data' => $type->clean(($key === 'page_header' ? ['title' => $title] : []) + $type->defaults()),
                    ]);
                }
            }
            ActivityLog::record('created', __('Landing page').': '.$page->tr('title'), $page->subjectKey());

            return $page;
        });
    }

    /** Copies a landing page (title, settings, all sections) as a new A/B variant of the same test. */
    public function duplicateAsVariant(LandingPage $source, ?int $by = null): LandingPage
    {
        $parent = $source->parent ?? $source;

        return DB::transaction(function () use ($source, $parent, $by) {
            $used = $parent->variants()->pluck('variant_label')->push($parent->variant_label)->all();
            $label = collect(range('A', 'Z'))->first(fn ($l) => ! in_array($l, $used, true)) ?? 'Z';
            $slug = $parent->slug.'-'.strtolower($label);
            $n = 2;
            while (LandingPage::query()->where('slug', $slug)->exists()) {
                $slug = $parent->slug.'-'.strtolower($label).$n++;
            }
            $copy = $source->replicate(['lock_version', 'created_by', 'parent_id', 'variant_label', 'slug']);
            $copy->parent_id = $parent->id;
            $copy->variant_label = $label;
            $copy->slug = $slug;
            $copy->created_by = $by;
            $copy->save();
            foreach ($source->sections()->get() as $section) {
                $new = $section->replicate(['uid']);
                $new->landing_page_id = $copy->id;
                $new->save();
            }
            ActivityLog::record('created', __('Landing page').': '.$copy->tr('title').' ('.$label.')', $copy->subjectKey());

            return $copy;
        });
    }

    public static function normaliseSlug(string $slug): string
    {
        return Str::limit(Str::slug(Str::ascii($slug)), 80, '') ?: 'offer';
    }

    public static function assertSlugAvailable(string $slug, ?int $ignoreId = null): void
    {
        if (LandingPage::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            throw ValidationException::withMessages(['slug' => __('Another landing page already uses this address.')]);
        }
    }
}
