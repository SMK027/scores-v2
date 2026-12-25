<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle SpaceInvite - Gestion des invitations d'espace.
 */
class SpaceInvite extends Model
{
    protected $table = 'space_invites';

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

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
        return static::row($this->q('si')
            ->join('spaces as s', 's.id', '=', 'si.space_id')
            ->where('si.token', $token)
            ->where('si.expires_at', '>', now())
            ->select('si.*', 's.name as space_name'));
    }

    /**
     * Récupère les invitations actives d'un espace.
     */
    public function findActiveBySpace(int $spaceId): array
    {
        return static::rows($this->q('si')
            ->join('users as u', 'u.id', '=', 'si.created_by')
            ->where('si.space_id', $spaceId)
            ->where('si.expires_at', '>', now())
            ->orderByDesc('si.created_at')
            ->select('si.*', 'u.username as creator_name'));
    }
}
