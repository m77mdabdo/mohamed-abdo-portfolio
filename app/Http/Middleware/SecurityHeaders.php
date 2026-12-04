<?php

namespace App\Http\Middleware;

use App\Ads\Tracking\TrackingSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Security headers for every response. The public site gets a strict Content-Security-Policy with a
 * per-request nonce (scripts only from this site); the dashboard keeps the defaults its UI library needs.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $isAdmin = $request->is('admin', 'admin/*', 'ads', 'ads/*', 'livewire*', 'filament/*');
        $nonce = null;
        if (! $isAdmin) {
            $nonce = Vite::useCspNonce();
        }

        $response = $next($request);
        $headers = $response->headers;

        // PHP adds "X-Powered-By: PHP/8.x.y" itself (expose_php); do not tell visitors the exact version.
        header_remove('X-Powered-By');

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($nonce !== null && ! $headers->has('Content-Security-Policy')) {
            $dev = is_file(public_path('hot')) ? ' '.trim((string) file_get_contents(public_path('hot'))) : '';
            $devWs = $dev !== '' ? ' '.preg_replace('#^http#', 'ws', trim($dev)) : '';
            // Hosts of the advertising platforms switched on in the ads dashboard (fixed per platform, never typed in).
            $ads = $this->adHosts();
            $headers->set('Content-Security-Policy', implode('; ', array_filter([
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'".$dev.$ads('script-src'),
                "style-src 'self' 'unsafe-inline'".$dev,   // inline style attributes carry CMS colours and GSAP transforms
                "img-src 'self' data: blob:".$ads('img-src'),
                "font-src 'self' data:".$dev,
                "connect-src 'self'".$dev.$devWs.$ads('connect-src'),
                ($frames = $ads('frame-src')) !== '' ? 'frame-src'.$frames : null,
                "frame-ancestors 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "object-src 'none'",
                "worker-src 'self' blob:",
            ])));
        } elseif ($isAdmin && ! $headers->has('Content-Security-Policy')) {
            // The dashboard UI library needs inline scripts and eval, so scripts stay unrestricted here;
            // these directives still block injected <base>, plugins and framing.
            $headers->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'none'");
        }

        return $response;
    }

    /** @return Closure(string): string */
    private function adHosts(): Closure
    {
        try {
            $csp = app(TrackingSettings::class)->csp();
        } catch (Throwable $e) {
            report($e); // a broken settings row must never take the site down; pixels just stay blocked

            $csp = [];
        }

        return fn (string $directive) => isset($csp[$directive]) ? ' '.implode(' ', $csp[$directive]) : '';
    }
}
