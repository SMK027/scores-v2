<?php

use App\Http\Middleware\EnforceBans;
use App\Http\Middleware\RestoreRememberedLogin;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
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

        $middleware->web(append: [RestoreRememberedLogin::class, EnforceBans::class]);
        $middleware->replaceInGroup('web', PreventRequestForgery::class, VerifyCsrfToken::class);

        $middleware->encryptCookies(except: [RestoreRememberedLogin::COOKIE]);

        // Proxy inverse (Traefik) : IP client et HTTPS réels.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Jeton CSRF invalide : même comportement que l'ancienne application.
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->ajax() || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Token de sécurité invalide.'], 403);
            }
            $request->session()->put('flash', ['type' => 'danger', 'message' => 'Token de sécurité invalide. Veuillez réessayer.']);

            return redirect()->to($request->headers->get('referer') ?: '/');
        });
    })->create();
