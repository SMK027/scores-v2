<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle SpaceMember - Gestion des membres d'un espace.
 */
class SpaceMember extends Model
{
    protected $table = 'space_members';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    /**
     * Trouve un membre dans un espace.
     */
    public function findMember(int $spaceId, int $userId): ?array
    {
        return $this->findOneBy(['space_id' => $spaceId, 'user_id' => $userId]);
    }

    /**
     * Liste les membres d'un espace avec infos utilisateur.
     */
    public function findBySpace(int $spaceId): array
    {
        return static::rows($this->q('sm')
            ->join('users as u', 'u.id', '=', 'sm.user_id')
            ->where('sm.space_id', $spaceId)
            ->orderBy('sm.role')
            ->orderBy('u.username')
            ->select('sm.*', 'u.username', 'u.email', 'u.avatar', 'u.restrictions as user_restrictions'));
    }

    /**
     * Ajoute un membre à un espace.
     */
    public function addMember(int $spaceId, int $userId, string $role = 'member'): int
    {
        return $this->insertRow([
            'space_id' => $spaceId,
            'user_id'  => $userId,
            'role'     => $role,
        ]);
    }

    /**
     * Met à jour le rôle d'un membre.
     */
    public function updateRole(int $id, string $role): bool
    {
        $validRoles = ['admin', 'manager', 'member', 'guest'];
        if (!in_array($role, $validRoles, true)) {
            return false;
        }
        return $this->updateRow($id, ['role' => $role]);
    }

    /**
     * Vérifie si un utilisateur est membre d'un espace.
     */
    public function isMember(int $spaceId, int $userId): bool
    {
        return $this->findMember($spaceId, $userId) !== null;
    }
}
