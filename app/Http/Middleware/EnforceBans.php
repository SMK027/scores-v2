<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\IpBan;
use App\Models\UserBan;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bannissements (pages web) : IP bannie => page 403, compte banni => déconnexion.
 * L'API applique ses propres contrôles lors de l'authentification JWT.
 */
class EnforceBans
{
    public function handle(Request $request, Closure $next): Response
    {
        $ipBan = (new IpBan())->findActiveBan(get_client_ip());
        if ($ipBan) {
            if (Auth::check()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
            }

            return response()->view('errors.ip_banned', ['ban' => $ipBan], 403);
        }

        if (Auth::check()) {
            $userBan = (new UserBan())->findActiveBan((int) Auth::id());
            if ($userBan) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                $message = 'Votre compte est banni. Raison : '.$userBan['reason'];
                $message .= $userBan['expires_at']
                    ? ' — Débannissement le '.date('d/m/Y à H:i', strtotime((string) $userBan['expires_at'])).'.'
                    : ' — Bannissement permanent.';
                $request->session()->put('flash', ['type' => 'danger', 'message' => $message]);

                return redirect('/login');
            }
        }

        return $next($request);
    }
}
