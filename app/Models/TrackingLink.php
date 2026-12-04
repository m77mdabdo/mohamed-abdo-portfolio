<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A saved campaign link: a page of the site plus UTM tags. The full URL is built, never typed. */
class TrackingLink extends Model
{
    protected $fillable = ['campaign_id', 'label', 'destination', 'landing_page_id', 'page_slug', 'locale',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<LandingPage, $this> */
    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class);
    }

    public function url(): string
    {
        return self::build($this->only(['destination', 'page_slug', 'locale', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'])
            + ['landing_slug' => $this->landingPage?->publicSlug()]);
    }

    /** Builds the URL from form values (used for the live preview in the builder too). */
    public static function build(array $v): string
    {
        $locale = Locales::isSupported($v['locale'] ?? null) ? $v['locale'] : 'ar';
        $base = match ($v['destination'] ?? 'home') {
            'landing' => filled($v['landing_slug'] ?? null) ? route('landing.show', ['locale' => $locale, 'slug' => $v['landing_slug']]) : route('home', ['locale' => $locale]),
            'page' => filled($v['page_slug'] ?? null) ? route('page', ['locale' => $locale, 'slug' => $v['page_slug']]) : route('home', ['locale' => $locale]),
            default => route('home', ['locale' => $locale]),
        };
        $query = array_filter([
            'utm_source' => $v['utm_source'] ?? null,
            'utm_medium' => $v['utm_medium'] ?? null,
            'utm_campaign' => $v['utm_campaign'] ?? null,
            'utm_term' => $v['utm_term'] ?? null,
            'utm_content' => $v['utm_content'] ?? null,
        ], fn ($x) => filled($x));

        return $query ? $base.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : $base;
    }
}
