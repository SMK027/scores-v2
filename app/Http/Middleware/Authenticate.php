<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige un utilisateur connecté dont le compte est actif (alias « auth.user »).
 * Même règle que Controller::requireAuth(), appliquée au niveau des routes.
 */
class Authenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        return self::deny($request) ?? $next($request);
    }

    /**
     * Réponse de refus, ou null si l'accès est permis.
     */
    public static function deny(Request $request): ?Response
    {
        if (! Auth::check()) {
            return self::refuse($request, 'Vous devez être connecté pour accéder à cette page.', 'Vous devez être connecté.', 401);
        }

        /** @var User $user */
        $user = Auth::user();
        $status = (string) ($user->account_status ?? User::ACCOUNT_STATUS_ACTIVE);
        $isImpersonating = $request->session()->get('impersonator_id') !== null;
        if (($status !== User::ACCOUNT_STATUS_ACTIVE || ! empty($user->is_anonymized)) && ! $isImpersonating) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return self::refuse($request, 'Votre compte est désactivé ou suspendu.', 'Votre compte est désactivé ou suspendu.', 401);
        }

        return null;
    }

    private static function refuse(Request $request, string $flash, string $json, int $status): Response
    {
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $json], $status);
        }
        $request->session()->put('flash', ['type' => 'warning', 'message' => $flash]);

        return redirect('/login');
    }
}
