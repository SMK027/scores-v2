<?php

use App\Http\Middleware\EnforceBans;
use App\Http\Middleware\RestoreRememberedLogin;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Les contrôleurs normalisent eux-mêmes les saisies (mots de passe non trimés, '' conservé).
        $middleware->remove([TrimStrings::class, ConvertEmptyStringsToNull::class]);

        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [RestoreRememberedLogin::class, EnforceBans::class]);
        $middleware->replaceInGroup('web', PreventRequestForgery::class, VerifyCsrfToken::class);

        $middleware->encryptCookies(except: [RestoreRememberedLogin::COOKIE]);

        // Proxy inverse (Traefik) : IP client et HTTPS réels.
        // Seuls les proxies du réseau Docker (Traefik) sont crus pour X-Forwarded-*.
        $middleware->trustProxies(at: array_values(array_filter(array_map('trim', explode(',', (string) env(
            'TRUSTED_PROXIES',
            '127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16'
        ))))));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Trop de requêtes : message flash côté web, JSON 429 côté API.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            $retryAfter = (int) ($e->getHeaders()['Retry-After'] ?? 60);
            $message = "Trop de tentatives. Réessayez dans {$retryAfter} seconde(s).";
            if ($request->is('api/*') || $request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 429, $e->getHeaders());
            }
            $request->session()->put('flash', ['type' => 'danger', 'message' => $message]);

            return redirect()->to($request->headers->get('referer') ?: '/')->withHeaders($e->getHeaders());
        });

        // Jeton CSRF invalide : même comportement que l'ancienne application.
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Token de sécurité invalide.'], 403);
            }
            $request->session()->put('flash', ['type' => 'danger', 'message' => 'Token de sécurité invalide. Veuillez réessayer.']);

            return redirect()->to($request->headers->get('referer') ?: '/');
        });
    })->create();
