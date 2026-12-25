<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

/**
 * Modèle SpaceInvitation - Invitations nominatives aux espaces.
 */
class SpaceInvitation extends Model
{
    protected $table = 'space_invitations';

    /** Durée de vie du compteur affiché dans la barre de navigation (oublié à chaque changement). */
    private const PENDING_COUNT_TTL = 600;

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
        $id = $this->insertRow([
            'space_id'        => $spaceId,
            'invited_user_id' => $invitedUserId,
            'invited_by'      => $invitedBy,
            'role'            => $role,
        ]);
        self::forgetPendingCount($invitedUserId);

        return $id;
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
        return $this->respond($id, 'accepted');
    }

    /**
     * Refuse une invitation.
     */
    public function decline(int $id): bool
    {
        return $this->respond($id, 'declined');
    }

    /**
     * Annule une invitation en attente (par l'émetteur).
     */
    public function cancel(int $id): bool
    {
        $userId = $this->q()->whereKey($id)->value('invited_user_id');
        $deleted = $this->deleteRow($id);
        if ($userId !== null) {
            self::forgetPendingCount((int) $userId);
        }

        return $deleted;
    }

    private function respond(int $id, string $status): bool
    {
        $userId = $this->q()->whereKey($id)->value('invited_user_id');
        $updated = $this->updateRow($id, [
            'status'       => $status,
            'responded_at' => date('Y-m-d H:i:s'),
        ]);
        if ($userId !== null) {
            self::forgetPendingCount((int) $userId);
        }

        return $updated;
    }

    /**
     * Compte les invitations en attente pour un utilisateur.
     */
    public function countPendingForUser(int $userId): int
    {
        return $this->q()->pending()->where('invited_user_id', $userId)->count();
    }

    /**
     * Version mise en cache de countPendingForUser(), pour le layout affiché à chaque page.
     */
    public function cachedPendingCountForUser(int $userId): int
    {
        return (int) Cache::remember(self::pendingCountKey($userId), self::PENDING_COUNT_TTL,
            fn () => $this->countPendingForUser($userId));
    }

    public static function forgetPendingCount(int $userId): void
    {
        Cache::forget(self::pendingCountKey($userId));
    }

    private static function pendingCountKey(int $userId): string
    {
        return 'layout:pending-invitations:' . $userId;
    }
}
