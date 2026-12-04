<?php

namespace App\Content\Sections\Types;

use App\Content\Fields\Field;
use App\Content\Sections\SectionContext;
use App\Content\Sections\SectionData;
use App\Content\Sections\SectionType;

/** Benefits / features as numbered cards, with optional buttons (e.g. "Book now" → #form). */
class FeaturesSection extends SectionType
{
    public function key(): string
    {
        return 'features';
    }

    public function label(): string
    {
        return __('Benefits');
    }

    public function description(): string
    {
        return __('Numbered cards with the offer\'s benefits and a button.');
    }

    public function icon(): string
    {
        return 'heroicon-o-sparkles';
    }

    public function presets(): array
    {
        return ['dark' => __('Dark'), 'paper' => __('Paper (light)')];
    }

    public function fields(): array
    {
        return [
            $this->eyebrow(),
            Field::title('title', 'Title')->translatable(),
            Field::textarea('intro', 'Intro')->translatable()->max(500),
            Field::items('items', 'Benefits', [
                Field::text('title', 'Benefit')->translatable()->max(80),
                Field::textarea('text', 'Text')->translatable()->max(300),
            ], 9),
            Field::buttons('buttons', 'Buttons', 2),
        ];
    }

    public function shouldRender(SectionData $section, SectionContext $context, array $prepared): bool
    {
        return $section->items('items') !== [] || $section->filled('title');
    }
}
