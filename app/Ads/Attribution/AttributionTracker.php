<?php

namespace App\Ads\Attribution;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Reads campaign information from the visitor's request and keeps it in the "ma_attr" cookie.
 * Rules (last non-direct touch wins, like most ad platforms):
 * - a URL with UTM tags or an ad click ID replaces the stored touch;
 * - a visit from another website is stored only when nothing is stored yet;
 * - direct visits never overwrite anything.
 */
final class AttributionTracker
{
    public const COOKIE = 'ma_attr';

    private const MINUTES = 60 * 24 * 90;

    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|telegram|preview|headless|lighthouse|pingdom|monitor/i';

    public function isBot(Request $request): bool
    {
        $ua = (string) $request->userAgent();

        return $ua === '' || preg_match(self::BOTS, $ua) === 1;
    }

    /** The touch stored for this visitor, if any. */
    public function stored(Request $request): ?Touch
    {
        $raw = $request->cookie(self::COOKIE);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($data) ? Touch::fromArray($data) : null;
    }

    /** A new touch from this request's URL or referrer, or null when the request carries nothing new. */
    public function fromRequest(Request $request): ?Touch
    {
        $clean = fn (?string $v, int $max) => ($v = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $v) ?? '')) !== '' ? mb_substr($v, 0, $max) : null;
        $q = fn (string $k, int $max = 150) => is_string($request->query($k)) ? $clean($request->query($k), $max) : null;

        $type = null;
        $id = null;
        foreach (Touch::CLICK_IDS as $key) {
            if ($value = $q($key, 255)) {
                $type = $key;
                $id = $value;
                break;
            }
        }
        $referrer = $this->externalReferrer($request);
        $path = mb_substr('/'.ltrim($request->path(), '/'), 0, 255);

        $touch = new Touch(
            source: ($s = $q('utm_source', 100)) ? mb_strtolower($s) : null,
            medium: ($m = $q('utm_medium', 100)) ? mb_strtolower($m) : null,
            campaign: $q('utm_campaign'),
            term: $q('utm_term'),
            content: $q('utm_content'),
            clickIdType: $type,
            clickId: $id,
            referrer: $referrer,
            landingPath: $path,
            at: time(),
        );

        if ($touch->isCampaign()) {
            return $touch;
        }

        return $referrer !== null && $this->stored($request) === null ? $touch : null;
    }

    /** Cookies that store the touch (set on the response by CaptureAttribution). @return array<int, SymfonyCookie> */
    public function cookies(Touch $touch): array
    {
        $cookies = [Cookie::make(self::COOKIE, json_encode($touch->toArray(), JSON_UNESCAPED_UNICODE), self::MINUTES, null, null, null, true, false, 'lax')];
        // Meta asks for the click ID in the "_fbc" cookie format, so server-side events match the ad click.
        if ($touch->clickIdType === 'fbclid' && $touch->clickId !== null && preg_match('/^[\x21-\x7E]+$/', $touch->clickId)) {
            $cookies[] = Cookie::make('_fbc', 'fb.1.'.((int) (microtime(true) * 1000)).'.'.$touch->clickId, self::MINUTES, null, null, null, false, false, 'lax');
        }

        return $cookies;
    }

    private function externalReferrer(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }
        $host = mb_strtolower(preg_replace('/^www\./', '', $host) ?? $host);
        $own = mb_strtolower(preg_replace('/^www\./', '', $request->getHost()) ?? '');

        return $host === $own ? null : mb_substr($host, 0, 190);
    }
}
