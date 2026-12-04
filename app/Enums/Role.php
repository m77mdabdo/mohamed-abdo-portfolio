<?php

namespace App\Enums;

/**
 * Owner: everything, including publishing, restoring, users, settings and deleting.
 * Editor: edits drafts, uploads media, previews and reads messages — cannot publish or manage people.
 * Media buyer: works only in the separate ads dashboard (/ads): campaigns, tracking, landing pages, leads.
 *              Has no access to the content dashboard (/admin) or to site previews.
 */
enum Role: string
{
    case Owner = 'owner';
    case Editor = 'editor';
    case MediaBuyer = 'media_buyer';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Editor => __('Editor'),
            self::MediaBuyer => __('Media buyer'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $r) => [$r->value => $r->label()])->all();
    }
}
