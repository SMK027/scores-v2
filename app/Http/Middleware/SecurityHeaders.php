<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Vite;

/**
 * En-têtes de sécurité HTTP ajoutés à toutes les réponses.
 *
 * La CSP autorise encore les scripts et styles inline (gestionnaires onclick,
 * blocs <script>/<style> dans les vues) ; elle bloque en revanche les sources
 * externes non prévues, les plugins, l'intégration dans un cadre tiers et
 * l'envoi de formulaires vers un autre domaine.
 */
class SecurityHeaders
{
    private const CDN = 'https://cdn.jsdelivr.net';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy());
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $connect = array_filter(["'self'", ...config('scores.csp_connect_src', [])]);
        $assets = self::CDN;

        // WebSocket du serveur Reverb (temps réel), quand il est configuré.
        if ($socket = \App\Realtime\Realtime::socketOrigin()) {
            $connect[] = $socket;
        }

        // Serveur de dev Vite (npm run dev) : scripts, styles et HMR servis depuis une autre origine.
        if (Vite::isRunningHot()) {
            $hot = rtrim((string) file_get_contents(Vite::hotFile()));
            $assets .= ' ' . $hot;
            $connect[] = $hot;
            $connect[] = preg_replace('#^http#', 'ws', $hot);
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' " . $assets,
            "style-src 'self' 'unsafe-inline' " . $assets,
            "font-src 'self' data: " . self::CDN,
            "img-src 'self' data: blob:",
            'connect-src ' . implode(' ', $connect),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }
}
