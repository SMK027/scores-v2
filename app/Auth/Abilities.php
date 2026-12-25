<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\User;
use App\Models\SpaceMember;
use Illuminate\Support\Facades\Gate;

/**
 * Règles d'autorisation partagées (Gate), utilisées par les contrôleurs web et API.
 */
final class Abilities
{
    /** Rôles globaux du personnel (modération, administration). */
    public const STAFF_ROLES = ['moderator', 'admin', 'superadmin'];

    public static function register(): void
    {
        // Paramètres, suppression, export/import d'un espace : administrateur de l'espace.
        // Le personnel global n'y a accès que s'il est super administrateur.
        Gate::define('space.settings', static function (User $user, int $spaceId): bool {
            if ($user->global_role === 'superadmin') {
                return true;
            }

            return ((new SpaceMember())->findMember($spaceId, (int) $user->id)['role'] ?? null) === 'admin';
        });

        // Modifier / supprimer un type de jeu : il doit appartenir à l'espace et ne pas être global.
        Gate::define('game-type.manage', static fn (User $user, array $gameType, int $spaceId): bool =>
            empty($gameType['is_global']) && (int) ($gameType['space_id'] ?? 0) === $spaceId);

        // Organiser des compétitions : personnel global uniquement.
        Gate::define('competition.organize', static fn (User $user): bool =>
            in_array($user->global_role, self::STAFF_ROLES, true));
    }
}
