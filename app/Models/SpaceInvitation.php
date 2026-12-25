<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle SpaceInvitation - Invitations nominatives aux espaces.
 */
class SpaceInvitation extends Model
{
    protected $table = 'space_invitations';

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function invitedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_user_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function scopePending(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), 'pending');
    }

    /**
     * Crée une invitation en attente.
     */
    public function invite(int $spaceId, int $invitedUserId, int $invitedBy, string $role = 'member'): int
    {
        return $this->insertRow([
            'space_id'        => $spaceId,
            'invited_user_id' => $invitedUserId,
            'invited_by'      => $invitedBy,
            'role'            => $role,
        ]);
    }

    /**
     * Vérifie si une invitation en attente existe déjà.
     */
    public function hasPendingInvite(int $spaceId, int $userId): bool
    {
        return $this->q()->pending()->where(['space_id' => $spaceId, 'invited_user_id' => $userId])->exists();
    }

    /**
     * Récupère les invitations en attente pour un utilisateur.
     */
    public function findPendingForUser(int $userId): array
    {
        return static::rows($this->q('si')
            ->join('spaces as s', 's.id', '=', 'si.space_id')
            ->join('users as u', 'u.id', '=', 'si.invited_by')
            ->where('si.invited_user_id', $userId)
            ->where('si.status', 'pending')
            ->orderByDesc('si.created_at')
            ->select('si.*', 's.name as space_name', 'u.username as invited_by_name'));
    }

    /**
     * Récupère les invitations en attente pour un espace.
     */
    public function findPendingForSpace(int $spaceId): array
    {
        return static::rows($this->q('si')
            ->join('users as u', 'u.id', '=', 'si.invited_user_id')
            ->join('users as inv', 'inv.id', '=', 'si.invited_by')
            ->where('si.space_id', $spaceId)
            ->where('si.status', 'pending')
            ->orderByDesc('si.created_at')
            ->select('si.*', 'u.username as invited_username', 'inv.username as invited_by_name'));
    }

    /**
     * Accepte une invitation.
     */
    public function accept(int $id): bool
    {
        return $this->updateRow($id, [
            'status'       => 'accepted',
            'responded_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Refuse une invitation.
     */
    public function decline(int $id): bool
    {
        return $this->updateRow($id, [
            'status'       => 'declined',
            'responded_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Annule une invitation en attente (par l'émetteur).
     */
    public function cancel(int $id): bool
    {
        return $this->deleteRow($id);
    }

    /**
     * Compte les invitations en attente pour un utilisateur.
     */
    public function countPendingForUser(int $userId): int
    {
        return $this->q()->pending()->where('invited_user_id', $userId)->count();
    }
}
