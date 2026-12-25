<?php

declare(strict_types=1);

namespace App\Models;


/**
 * Modèle SpaceInvite - Gestion des invitations d'espace.
 */
class SpaceInvite extends Model
{
    protected $table = 'space_invites';

    /**
     * Crée une invitation.
     */
    public function createInvite(int $spaceId, int $createdBy, int $hoursValid = 72): string
    {
        $token = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + ($hoursValid * 3600));

        $this->insertRow([
            'space_id'   => $spaceId,
            'token'      => $token,
            'created_by' => $createdBy,
            'expires_at' => $expiresAt,
        ]);

        return $token;
    }

    /**
     * Trouve une invitation valide par token.
     */
    public function findValidByToken(string $token): ?array
    {
        $stmt = $this->sql(
            "SELECT si.*, s.name as space_name
             FROM {$this->table} si
             INNER JOIN spaces s ON si.space_id = s.id
             WHERE si.token = :token AND si.expires_at > NOW()",
            ['token' => $token]
        );
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Récupère les invitations actives d'un espace.
     */
    public function findActiveBySpace(int $spaceId): array
    {
        $stmt = $this->sql(
            "SELECT si.*, u.username as creator_name
             FROM {$this->table} si
             INNER JOIN users u ON si.created_by = u.id
             WHERE si.space_id = :space_id AND si.expires_at > NOW()
             ORDER BY si.created_at DESC",
            ['space_id' => $spaceId]
        );
        return $stmt->fetchAll();
    }
}
