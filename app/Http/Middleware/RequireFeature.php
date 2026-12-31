<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuse la route si l'une des fonctionnalités indiquées est désactivée (feature:competitions,member_cards).
 *
 * API et requêtes AJAX : 403 JSON {success, message, code: feature_disabled, feature}.
 * Pages web : page dédiée en GET, message flash et retour à la page précédente sinon.
 */
class RequireFeature
{
    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        foreach ($features as $feature) {
            if (Features::enabled($feature)) {
                continue;
            }

            $message = Features::disabledMessage($feature);

            if ($request->is('api/*') || $request->ajax() || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'code'    => 'feature_disabled',
                    'feature' => $feature,
                ], 403, [], JSON_UNESCAPED_UNICODE);
            }

            if ($request->isMethodSafe()) {
                return response()->view('errors.feature_disabled', [
                    'title'   => 'Fonctionnalité désactivée',
                    'message' => $message,
                    'backUrl' => $request->route('id') !== null ? '/spaces/' . (int) $request->route('id') : '/',
                ], 403);
            }

            $request->session()->put('flash', ['type' => 'danger', 'message' => $message]);

            return redirect()->to($request->headers->get('referer') ?: '/');
        }

        return $next($request);
    }
}
