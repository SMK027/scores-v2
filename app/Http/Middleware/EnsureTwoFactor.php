<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Security\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Double authentification obligatoire pour les rôles admin et superadmin : tant qu'aucun facteur
 * n'est configuré, seules la page Sécurité du compte et la déconnexion restent accessibles.
 */
class EnsureTwoFactor
{
    private const ALLOWED = ['profile/security', 'profile/security/*', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && TwoFactor::isRequiredFor($user->global_role ?? null) && !$request->is(...self::ALLOWED)
            && !TwoFactor::isEnabled((int) $user->getAuthIdentifier())) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Activez la double authentification pour continuer.'], 403);
            }
            session()->put('flash', ['type' => 'warning', 'message' => 'La double authentification est obligatoire pour votre rôle : activez une application d\'authentification ou une clé de sécurité pour continuer.']);

            return redirect('/profile/security');
        }

        return $next($request);
    }
}
