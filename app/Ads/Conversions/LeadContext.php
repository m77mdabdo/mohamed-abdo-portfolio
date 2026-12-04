<?php

namespace App\Ads\Conversions;

use Illuminate\Http\Request;

/**
 * Browser details of the person who sent a lead, kept only in memory for the server-side event
 * (the raw IP address is never written to the database).
 */
final class LeadContext
{
    public function __construct(
        public readonly ?string $ip = null,
        public readonly ?string $userAgent = null,
        public readonly ?string $pageUrl = null,
        public readonly ?string $fbp = null,
        public readonly ?string $fbc = null,
        public readonly ?string $ttp = null,
        public readonly ?string $ttclid = null,
        public readonly bool $consented = true,
    ) {}

    public static function fromRequest(Request $request, bool $consentRequired, ?string $ttclid = null): self
    {
        $cookie = fn (string $name, int $max = 255) => is_string($v = $request->cookies->get($name)) && $v !== '' && preg_match('/^[\x21-\x7E]+$/', $v) ? mb_substr($v, 0, $max) : null;
        $referer = (string) $request->headers->get('referer');

        return new self(
            ip: $request->ip(),
            userAgent: $request->userAgent() ? mb_substr($request->userAgent(), 0, 500) : null,
            pageUrl: str_starts_with($referer, rtrim((string) config('app.url'), '/')) || str_starts_with($referer, $request->getSchemeAndHttpHost()) ? mb_substr($referer, 0, 1000) : null,
            fbp: $cookie('_fbp'),
            fbc: $cookie('_fbc'),
            ttp: $cookie('_ttp'),
            ttclid: $ttclid,
            consented: ! $consentRequired || $request->cookies->get('ma_consent') === 'granted',
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $a): self
    {
        return new self($a['ip'] ?? null, $a['userAgent'] ?? null, $a['pageUrl'] ?? null, $a['fbp'] ?? null, $a['fbc'] ?? null, $a['ttp'] ?? null, $a['ttclid'] ?? null, (bool) ($a['consented'] ?? false));
    }
}
