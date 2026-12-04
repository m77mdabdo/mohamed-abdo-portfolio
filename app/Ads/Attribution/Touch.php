<?php

namespace App\Ads\Attribution;

/**
 * Where a visitor came from: UTM tags, the ad click ID, the referring site and the first page they landed on.
 * Stored in a first-party cookie (encrypted by Laravel) for 90 days and copied onto each lead they send.
 */
final class Touch
{
    /** Click IDs added by ad platforms to the landing URL, in priority order. */
    public const CLICK_IDS = ['gclid', 'gbraid', 'wbraid', 'fbclid', 'ttclid', 'msclkid', 'ScCid', 'li_fat_id', 'twclid'];

    public const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    public function __construct(
        public readonly ?string $source = null,
        public readonly ?string $medium = null,
        public readonly ?string $campaign = null,
        public readonly ?string $term = null,
        public readonly ?string $content = null,
        public readonly ?string $clickIdType = null,
        public readonly ?string $clickId = null,
        public readonly ?string $referrer = null,
        public readonly ?string $landingPath = null,
        public readonly ?int $at = null,
    ) {}

    /** True when the URL carried campaign information (UTM tags or a click ID). */
    public function isCampaign(): bool
    {
        return $this->campaign !== null || $this->source !== null || $this->clickId !== null;
    }

    /** Source shown in reports: utm_source, else the platform of the click ID, else the referring site, else direct. */
    public function reportSource(): string
    {
        return $this->source ?? match ($this->clickIdType) {
            'gclid', 'gbraid', 'wbraid' => 'google',
            'fbclid' => 'facebook',
            'ttclid' => 'tiktok',
            'msclkid' => 'bing',
            'ScCid' => 'snapchat',
            'li_fat_id' => 'linkedin',
            'twclid' => 'x',
            default => $this->referrer ?? '(direct)',
        };
    }

    public function reportMedium(): string
    {
        return $this->medium ?? ($this->clickId !== null ? 'cpc' : ($this->referrer !== null ? 'referral' : '(none)'));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            's' => $this->source, 'm' => $this->medium, 'c' => $this->campaign, 't' => $this->term, 'ct' => $this->content,
            'k' => $this->clickIdType, 'id' => $this->clickId, 'r' => $this->referrer, 'lp' => $this->landingPath, 'at' => $this->at,
        ], fn ($v) => $v !== null);
    }

    public static function fromArray(array $a): self
    {
        $str = fn (string $k, int $max) => isset($a[$k]) && is_scalar($a[$k]) && (string) $a[$k] !== '' ? mb_substr((string) $a[$k], 0, $max) : null;
        $type = $str('k', 20);

        return new self(
            $str('s', 100), $str('m', 100), $str('c', 150), $str('t', 150), $str('ct', 150),
            in_array($type, self::CLICK_IDS, true) ? $type : null, $str('id', 255), $str('r', 190), $str('lp', 255),
            isset($a['at']) && is_numeric($a['at']) ? (int) $a['at'] : null,
        );
    }

    /** Lead columns (contact_messages) for this touch. @return array<string, string|null> */
    public function leadColumns(): array
    {
        return [
            'utm_source' => $this->reportSource(),
            'utm_medium' => $this->reportMedium(),
            'utm_campaign' => $this->campaign,
            'utm_term' => $this->term,
            'utm_content' => $this->content,
            'click_id_type' => $this->clickIdType,
            'click_id' => $this->clickId,
            'referrer_host' => $this->referrer,
            'landing_path' => $this->landingPath,
        ];
    }
}
