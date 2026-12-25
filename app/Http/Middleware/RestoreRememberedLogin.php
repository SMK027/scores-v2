<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Models\RememberToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Auto-connexion via le cookie « Se souvenir de moi » (selector:validator).
 */
class RestoreRememberedLogin
{
    public const COOKIE = 'remember_me';

    public function handle(Request $request, Closure $next): Response
    {
        $cookie = (string) $request->cookies->get(self::COOKIE, '');
        if (Auth::check() || $cookie === '') {
            return $next($request);
        }

        $parts = explode(':', $cookie, 2);
        if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
            [$selector, $validator] = $parts;

            $rememberModel = new RememberToken();
            $rememberModel->purgeExpired();

            $tokenRow = $rememberModel->findBySelector($selector);
            if ($tokenRow && strtotime((string) $tokenRow['expires_at']) > time()) {
                $user = User::find((int) $tokenRow['user_id']);
                $valid = hash_equals((string) $tokenRow['token_hash'], hash('sha256', $validator));
                $active = $user
                    && (string) ($user->account_status ?? 'active') === 'active'
                    && empty($user->is_anonymized);

                if ($valid && $active) {
                    Auth::login($user);
                    $request->session()->regenerate();
                    $rememberModel->touchToken((int) $tokenRow['id']);
                    ActivityLog::logAuth('login.remember', (int) $user->id);
                } else {
                    $rememberModel->deleteBySelector($selector);
                }
            } elseif ($tokenRow) {
                $rememberModel->deleteBySelector($selector);
            }
        }

        $response = $next($request);

        // Nettoyer le cookie si aucune session n'a pu être restaurée.
        if (! Auth::check()) {
            $response->headers->setCookie(self::forget($request));
        }

        return $response;
    }

    public static function forget(Request $request): Cookie
    {
        return Cookie::create(self::COOKIE, '', 1, '/', null, (bool) config('session.secure') || $request->isSecure(), true, false, Cookie::SAMESITE_LAX);
    }
}
