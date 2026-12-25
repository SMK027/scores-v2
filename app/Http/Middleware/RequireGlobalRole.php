<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige un rôle global parmi ceux passés en paramètre (alias « role »),
 * par ex. role:superadmin,admin,moderator. À placer après « auth.user ».
 */
class RequireGlobalRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (in_array($request->user()?->global_role, $roles, true)) {
            return $next($request);
        }

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['success' => false, 'message' => 'Accès réservé aux administrateurs.'], 403);
        }
        $request->session()->put('flash', ['type' => 'danger', 'message' => 'Accès réservé aux administrateurs.']);

        return redirect('/');
    }
}
