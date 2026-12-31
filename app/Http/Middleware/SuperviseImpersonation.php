<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LeoFranz\SupervisionClient\Http\Middleware\RequireSupervision;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prise de contrôle d'un compte (Admin\UserController::impersonate) : toute modification faite
 * par le membre du staff au nom de l'utilisateur exige la validation d'un superviseur
 * (opération moderation.impersonation_action). La navigation (GET) reste libre.
 */
class SuperviseImpersonation
{
    public const PERMISSION = 'moderation.impersonation_action';

    /** Toujours permis : reprendre son compte, se déconnecter, la page de validation elle-même. */
    private const EXEMPT = ['admin/stop-impersonate', 'logout', 'supervision/*'];

    public function __construct(private readonly RequireSupervision $supervision)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('supervision.enabled', true)
            || $request->isMethodSafe()
            || ! $request->hasSession()
            || ! $request->session()->get('impersonator_id')
            || $request->is(...self::EXEMPT)) {
            return $next($request);
        }

        return $this->supervision->handle($request, $next, self::PERMISSION, Supervised::label(self::PERMISSION));
    }
}
