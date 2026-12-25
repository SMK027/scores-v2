<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Space;
use App\Support\SpaceAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige l'accès à l'espace de la route ({id}) avec un rôle parmi ceux donnés
 * (alias « space.role », par défaut tous les rôles). Le personnel global est
 * traité comme par SpaceAccess::checkSpaceAccess(). L'espace et l'adhésion
 * sont exposés aux contrôleurs dans les attributs « space » et « space_member ».
 * Les contrôleurs gardent leurs contrôles fins (rôle par action, restrictions).
 */
class RequireSpaceRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $spaceId = (int) $request->route('id');
        $roles = $roles ?: ['admin', 'manager', 'member', 'guest'];

        $space = $spaceId > 0 ? (new Space())->findRow($spaceId) : null;
        if (! $space) {
            return $this->refuse($request, 'Espace introuvable.', 404);
        }

        $member = SpaceAccess::checkSpaceAccess($spaceId, (int) $request->user()?->id, $roles);
        if (! $member) {
            return $this->refuse($request, 'Accès non autorisé.', 403);
        }

        $request->attributes->set('space', $space);
        $request->attributes->set('space_member', $member);

        return $next($request);
    }

    private function refuse(Request $request, string $message, int $status): Response
    {
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], $status);
        }
        $request->session()->put('flash', ['type' => 'danger', 'message' => $message]);

        return redirect('/spaces');
    }
}
