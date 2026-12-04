<?php

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only APP_URL's host (and its subdomains) is answered; Laravel skips this check in local and testing.
        $middleware->trustHosts();
        $middleware->web(append: [SecurityHeaders::class]);
        // Cookies written by browser pixels and the consent banner are read as-is (they are not secret);
        // the server sends _fbp/_fbc/_ttp with server-side conversions so they match the browser events.
        $middleware->encryptCookies(except: ['ma_consent', '_fbp', '_fbc', '_ttp']);
        // Preview links send signed-out visitors to the dashboard sign-in, never to a public page.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('preview-lp/*')
            ? route('filament.ads.auth.login')
            : route('filament.admin.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
