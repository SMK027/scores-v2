<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SpaceMember;

/**
 * Contrôle d'accès aux espaces selon le rôle d'espace et le rôle global.
 * Les membres du staff global peuvent contourner les restrictions.
 */
class SpaceAccess
{
    /**
     * Vérifie que l'utilisateur est membre d'un espace avec un rôle suffisant.
     *
     * @param  list<string>  $allowedRoles
     * @return array|null Données du membre, null si non autorisé
     */
    public static function checkSpaceAccess(int $spaceId, int $userId, array $allowedRoles = ['admin', 'manager', 'member', 'guest']): ?array
    {
        $globalRole = self::globalRole();
        $staffMember = static fn (string $role): array => [
            'id' => 0,
            'space_id' => $spaceId,
            'user_id' => $userId,
            'role' => $role,
            'created_at' => date('Y-m-d H:i:s'),
            'is_global_staff' => true,
        ];

        // Super admin : accès complet (simule un admin d'espace)
        if ($globalRole === 'superadmin') {
            return $staffMember('admin');
        }

        // Admin global : accès gestionnaire (sauf paramètres espace)
        if ($globalRole === 'admin' && array_intersect(['manager', 'member', 'guest'], $allowedRoles)) {
            return $staffMember('manager');
        }

        // Modérateur global : accès lecture seule (guest)
        if ($globalRole === 'moderator' && in_array('guest', $allowedRoles, true)) {
            return $staffMember('guest');
        }

        $member = (new SpaceMember())->findMember($spaceId, $userId);
        if (! $member || ! in_array($member['role'], $allowedRoles, true)) {
            return null;
        }

        return $member;
    }

    public static function isSuperAdmin(): bool
    {
        return self::globalRole() === 'superadmin';
    }

    public static function isGlobalStaff(): bool
    {
        return in_array(self::globalRole(), ['superadmin', 'admin', 'moderator'], true);
    }

    private static function globalRole(): ?string
    {
        return auth()->user()?->global_role;
    }
}
