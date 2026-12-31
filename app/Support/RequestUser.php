<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Services\Jwt;
use Illuminate\Http\Request;

/**
 * Utilisateur à l'origine d'une requête, avant que les contrôleurs ne l'authentifient :
 * session web, sinon jeton JWT de l'API mobile. Mémorisé sur la requête.
 * Sert aux middlewares globaux (maintenance, fonctionnalités) à reconnaître le staff.
 */
final class RequestUser
{
    public static function resolve(Request $request): ?User
    {
        if ($request->attributes->has('request_user')) {
            return $request->attributes->get('request_user');
        }

        $user = auth()->user();
        if (! $user instanceof User) {
            $user = null;
            $token = $request->bearerToken();
            $payload = $token ? Jwt::decode($token) : null;
            if (! empty($payload['user_id'])) {
                $user = User::find((int) $payload['user_id']);
            }
        }

        $request->attributes->set('request_user', $user);

        return $user;
    }

    public static function isGlobalStaff(Request $request): bool
    {
        return in_array(self::resolve($request)?->global_role, ['superadmin', 'admin', 'moderator'], true);
    }
}
