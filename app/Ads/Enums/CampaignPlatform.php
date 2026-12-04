<?php

namespace App\Ads\Enums;

enum CampaignPlatform: string
{
    case Meta = 'meta';
    case Google = 'google';
    case TikTok = 'tiktok';
    case Snapchat = 'snapchat';
    case LinkedIn = 'linkedin';
    case X = 'x';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Meta => 'Meta (Facebook / Instagram)',
            self::Google => 'Google Ads',
            self::TikTok => 'TikTok',
            self::Snapchat => 'Snapchat',
            self::LinkedIn => 'LinkedIn',
            self::X => 'X (Twitter)',
            self::Other => __('Other'),
        };
    }

    /** The utm_source value suggested for links of this platform. */
    public function utmSource(): string
    {
        return match ($this) {
            self::Meta => 'facebook',
            self::Google => 'google',
            self::Other => 'other',
            default => $this->value,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $p) => [$p->value => $p->label()])->all();
    }
}
