<?php

namespace App\Content\Sections\Types;

use App\Content\Fields\Field;
use App\Content\Sections\SectionContext;
use App\Content\Sections\SectionData;
use App\Content\Sections\SectionType;

/** Frequently asked questions (open/close without JavaScript). */
class FaqSection extends SectionType
{
    public function key(): string
    {
        return 'faq';
    }

    public function label(): string
    {
        return __('Questions & answers');
    }

    public function description(): string
    {
        return __('Answers to common objections before people send the form.');
    }

    public function icon(): string
    {
        return 'heroicon-o-question-mark-circle';
    }

    public function defaultAnchor(): ?string
    {
        return 'faq';
    }

    public function fields(): array
    {
        return [
            $this->eyebrow(),
            Field::title('title', 'Title')->translatable(),
            Field::items('items', 'Questions', [
                Field::text('q', 'Question')->translatable()->max(200),
                Field::textarea('a', 'Answer')->translatable()->max(1200),
            ], 15),
        ];
    }

    public function shouldRender(SectionData $section, SectionContext $context, array $prepared): bool
    {
        return $section->items('items') !== [];
    }
}
