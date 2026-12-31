<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Maintenance;
use App\Support\RequestUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mode maintenance (voir App\Support\Maintenance) : 503 pour le public, accès libre pour le staff global.
 *
 * Restent ouverts à tous : connexion et déconnexion (pour que le staff puisse se connecter),
 * l'état du site côté API (l'application mobile y lit le message de maintenance) et la sonde de santé.
 */
class EnforceMaintenance
{
    /** Chemins accessibles pendant la maintenance. */
    private const ALWAYS_OPEN = [
        'login', 'logout', 'two-factor', 'two-factor/*',
        'api/login', 'api/login/two-factor', 'api/refresh-token', 'api/site-status', 'api/health',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Maintenance::active()
            || $request->is(...self::ALWAYS_OPEN)
            || RequestUser::isGlobalStaff($request)) {
            return $next($request);
        }

        $headers = [];
        if ($retry = Maintenance::retryAfter()) {
            $headers['Retry-After'] = (string) $retry;
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'success'     => false,
                'code'        => 'maintenance',
                'message'     => Maintenance::message(),
                'maintenance' => Maintenance::state(),
            ], 503, $headers, JSON_UNESCAPED_UNICODE);
        }

        return response()->view('errors.maintenance', [
            'message' => Maintenance::message(),
            'endsAt'  => Maintenance::endsAt(),
        ], 503, $headers);
    }
}
