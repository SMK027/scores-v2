<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LeoFranz\SupervisionClient\Http\Middleware\RequireSupervision;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige la validation d'un superviseur : Route::post(...)->middleware('supervise:site.maintenance').
 *
 * Délègue au middleware « supervised » du package (page de validation puis rejeu de la requête,
 * ou champs <x-supervision::fields /> vérifiés directement) avec le libellé déclaré dans
 * config/supervision.php. Désactivable pour les tests automatisés (supervision.enabled).
 */
class Supervised
{
    public function __construct(private readonly RequireSupervision $supervision)
    {
    }

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! config('supervision.enabled', true)) {
            return $next($request);
        }

        return $this->supervision->handle($request, $next, $permission, self::label($permission));
    }

    public static function label(string $permission): string
    {
        // Clés à points (site.maintenance) : lues dans le tableau, pas en notation pointée de config().
        $entry = config('supervision.permissions', [])[$permission] ?? null;

        return is_array($entry) ? (string) ($entry['label'] ?? $permission) : (string) ($entry ?? $permission);
    }
}
