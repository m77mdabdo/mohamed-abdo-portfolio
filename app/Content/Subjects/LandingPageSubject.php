<?php

namespace App\Content\Subjects;

use App\Content\Contracts\ContentSubject;
use App\Content\Sections\SectionRegistry;
use App\Models\LandingPage;
use App\Models\LandingSection;

/** A campaign landing page as a publishable subject ("landing:{id}"), same snapshot shape as a site page. */
final class LandingPageSubject implements ContentSubject
{
    public function __construct(private readonly LandingPage $page) {}

    public function key(): string
    {
        return $this->page->subjectKey();
    }

    public function label(): string
    {
        return __('Landing page').': '.$this->page->tr('title', app()->getLocale()).($this->page->isVariant() ? ' ('.$this->page->variant_label.')' : '');
    }

    public function model(): LandingPage
    {
        return $this->page;
    }

    public function draft(): array
    {
        $registry = app(SectionRegistry::class);
        $sections = $this->page->sections()->get()->map(function (LandingSection $s) use ($registry) {
            $type = $registry->get($s->type);

            return [
                'uid' => $s->uid,
                'type' => $s->type,
                'preset' => $s->preset,
                'anchor' => $s->anchor,
                'visible' => (bool) $s->is_visible,
                'schema_version' => $s->schema_version,
                'data' => $type ? $type->clean($s->data ?? []) : ($s->data ?? []),
            ];
        })->values()->all();

        return [
            'id' => $this->page->id,
            'landing' => true,
            'slug' => $this->page->slug,
            'title' => $this->page->title,
            'seo' => $this->page->seo ?? [],
            'focused' => (bool) $this->page->focused,
            'sections' => $sections,
        ];
    }

    public function restore(array $snapshot): void
    {
        $page = $this->page;
        $page->title = $snapshot['title'] ?? $page->title;
        $page->seo = $snapshot['seo'] ?? $page->seo;
        $page->focused = (bool) ($snapshot['focused'] ?? true);
        $page->save();

        $keep = [];
        foreach (array_values($snapshot['sections'] ?? []) as $i => $section) {
            $model = LandingSection::query()->firstOrNew(['uid' => $section['uid']]);
            if ($model->exists && $model->landing_page_id !== $page->id) {
                $model = new LandingSection;
            }
            $model->fill([
                'landing_page_id' => $page->id,
                'type' => $section['type'],
                'preset' => $section['preset'] ?? null,
                'anchor' => $section['anchor'] ?? null,
                'is_visible' => (bool) ($section['visible'] ?? true),
                'schema_version' => $section['schema_version'] ?? 1,
                'data' => $section['data'] ?? [],
                'sort_order' => $i + 1,
            ])->save();
            $keep[] = $model->id;
        }
        $page->sections()->getQuery()->whereNotIn('id', $keep)->delete();
        $page->increment('lock_version');
    }
}
