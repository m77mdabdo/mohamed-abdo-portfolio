<?php

namespace App\Models;

use App\Content\ContentCache;
use App\Models\Concerns\HasTranslatableFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A campaign landing page (working copy). Built from the same section library as the site's pages, published
 * through the same revision history ("landing:{id}"). A page with a parent is an A/B variant: visitors of the
 * parent's address are split between the parent and its active variants by weight.
 *
 * @property array<string, string> $title
 * @property array<string, mixed>|null $seo
 */
class LandingPage extends Model
{
    use HasTranslatableFields;

    protected $attributes = ['is_active' => true, 'focused' => true, 'weight' => 50, 'variant_label' => 'A', 'lock_version' => 0];

    protected $fillable = ['campaign_id', 'variant_label', 'weight', 'slug', 'title', 'seo', 'is_active', 'focused'];

    protected function casts(): array
    {
        return ['title' => 'array', 'seo' => 'array', 'is_active' => 'boolean', 'focused' => 'boolean', 'weight' => 'integer'];
    }

    /** @return HasMany<LandingSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(LandingSection::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @return HasMany<LandingPage, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('variant_label');
    }

    /** @return BelongsTo<LandingPage, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function isVariant(): bool
    {
        return $this->parent_id !== null;
    }

    public function subjectKey(): string
    {
        return 'landing:'.$this->id;
    }

    /** The public address of the test this page belongs to (variants share their parent's address). */
    public function publicSlug(): string
    {
        return $this->isVariant() ? (string) $this->parent?->slug : $this->slug;
    }

    protected static function booted(): void
    {
        static::deleted(fn (self $page) => ContentCache::forget($page->subjectKey()));
    }
}
