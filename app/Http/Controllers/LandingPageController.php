<?php

namespace App\Http\Controllers;

use App\Ads\Landing\VariantPicker;
use App\Content\PageRenderer;
use App\Content\Sections\SectionRegistry;
use App\Content\SeoBuilder;
use App\Content\Site;
use App\Models\LandingPage;
use App\Support\Locales;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cookie;

/**
 * Campaign landing pages at /{locale}/lp/{slug}. The page's address, on/off switch and A/B weights apply at once;
 * its content is the published version (drafts are only seen through signed previews from the ads dashboard).
 * Visitors are split between the page and its running variants and keep seeing the same one for 30 days.
 */
class LandingPageController extends Controller
{
    public function show(Request $request, string $locale, string $slug, Site $site): Response
    {
        $page = LandingPage::query()->whereNull('parent_id')->where('slug', $slug)->where('is_active', true)
            ->with(['variants' => fn ($q) => $q->where('is_active', true)])->first();
        abort_if($page === null, 404);

        // Only published versions take part; each candidate's snapshot is read once (cached until next publish).
        $snapshots = [];
        foreach ([$page, ...$page->variants] as $candidate) {
            if ($snapshot = $site->landing($candidate->id)) {
                $snapshots[$candidate->id] = ['snapshot' => $snapshot, 'weight' => $candidate->weight, 'label' => $candidate->variant_label];
            }
        }
        abort_if($snapshots === [], 404);

        $cookie = 'ma_lp_'.$page->id;
        $forced = collect($snapshots)->search(fn ($c) => strcasecmp($c['label'], (string) $request->query('variant')) === 0);
        $remembered = is_numeric($request->cookie($cookie)) ? (int) $request->cookie($cookie) : null;
        $chosen = $forced !== false ? (int) $forced : VariantPicker::pick(array_map(fn ($c) => $c['weight'], $snapshots), $remembered);
        // Read by CaptureAttribution to count the view against the variant actually shown.
        $request->attributes->set('landing.id', $chosen);

        $response = response($this->render($snapshots[$chosen]['snapshot'], $page->slug, $locale, $site));
        if ($forced === false && $chosen !== $remembered) {
            $response->withCookie(Cookie::make($cookie, (string) $chosen, 60 * 24 * 30, null, null, null, true, false, 'lax'));
        }

        return $response;
    }

    /** Signed preview of one landing page or variant with its draft content (no visit is counted). */
    public function preview(string $locale, int $landing, Site $site): View
    {
        $page = LandingPage::query()->with('parent')->findOrFail($landing);
        $snapshot = $site->landing($page->id);
        abort_if($snapshot === null, 404);

        return $this->render($snapshot, $page->publicSlug(), $locale, $site);
    }

    private function render(array $snapshot, string $slug, string $locale, Site $site): View
    {
        $url = fn (string $l) => route('landing.show', ['locale' => $l, 'slug' => $slug]);
        $seo = $snapshot['seo'] ?? [];
        $seo['noindex'] = $seo['noindex'] ?? true; // campaign pages stay out of search results unless chosen otherwise

        return view('pages.page', [
            'page' => $snapshot,
            'sections' => (new PageRenderer($site, app(SectionRegistry::class)))->sections($snapshot, $locale),
            'locale' => $locale,
            'site' => $site,
            'alternates' => collect(Locales::ALL)->mapWithKeys(fn ($l) => [$l => $url($l)])->all(),
            'isHome' => false,
            'focused' => (bool) ($snapshot['focused'] ?? true),
            'meta' => (new SeoBuilder($site))->forPage(['seo' => $seo] + $snapshot, $locale, $url($locale)),
        ]);
    }
}
