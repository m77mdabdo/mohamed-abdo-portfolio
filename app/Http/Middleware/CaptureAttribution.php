<?php

namespace App\Http\Middleware;

use App\Ads\Attribution\AttributionTracker;
use App\Ads\Attribution\Touch;
use App\Ads\Attribution\VisitCounter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public pages: remembers where the visitor came from (UTM tags, ad click IDs, referring site) and counts
 * campaign arrivals. Landing pages set the "landing" request attribute; their views are counted once per
 * session per page, with the visitor's stored source. Bots and previews are ignored.
 */
class CaptureAttribution
{
    public function __construct(private readonly AttributionTracker $tracker, private readonly VisitCounter $counter) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || $this->tracker->isBot($request)) {
            return $next($request);
        }

        $new = $this->tracker->fromRequest($request);

        $response = $next($request);
        if ($response->getStatusCode() !== 200) {
            return $response;
        }
        if ($new !== null) {
            foreach ($this->tracker->cookies($new) as $cookie) {
                $response->headers->setCookie($cookie);
            }
        }

        $landing = (int) $request->attributes->get('landing.id', 0);
        $touch = $new ?? $this->tracker->stored($request) ?? new Touch(landingPath: '/'.$request->path());
        if ($landing > 0) {
            $seen = 'ads.seen.'.$landing;
            if ($request->hasSession() && ! $request->session()->has($seen)) {
                $request->session()->put($seen, true);
                $this->counter->hit($touch, $landing);
            }
        } elseif ($new !== null && $new->isCampaign()) {
            $this->counter->hit($new);
        }

        return $response;
    }
}
