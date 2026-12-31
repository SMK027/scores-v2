<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

use App\Realtime\Realtime;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle Notification — notifications in-app pour les utilisateurs.
 */
class Notification extends Model
{
    protected $table = 'notifications';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForUser(Builder $query, int $userId): void
    {
        $query->where('user_id', $userId);
    }

    public function scopeUnread(Builder $query): void
    {
        $query->where('is_read', 0);
    }

    // Types de notifications supportés
    public const TYPE_LOBBY_JOIN            = 'lobby.join';
    public const TYPE_LOBBY_INVITE          = 'lobby.invite';
    public const TYPE_LOBBY_INVITE_ACCEPTED = 'lobby.invite_accepted';
    public const TYPE_LOBBY_LAUNCH          = 'lobby.launch';
    public const TYPE_SPACE_INVITE          = 'space.invite';
    public const TYPE_SPACE_INVITE_ACCEPTED = 'space.invite_accepted';
    public const TYPE_SPACE_INVITE_DECLINED = 'space.invite_declined';
    public const TYPE_TICKET_ASSIGNED       = 'ticket.assigned';

    /**
     * Crée une notification pour un utilisateur.
     */
    public function createForUser(
        int     $userId,
        string  $type,
        string  $title,
        string  $message,
        ?string $url = null
    ): int {
        $id = $this->insertRow([
            'user_id' => $userId,
            'type'    => $type,
            'title'   => $title,
            'message' => $message,
            'url'     => $url,
        ]);
        Realtime::user($userId);

        return $id;
    }

    /**
     * Retourne les N dernières notifications d'un utilisateur.
     */
    public function getRecentForUser(int $userId, int $limit = 15): array
    {
        return static::rows($this->q()->forUser($userId)->orderByDesc('created_at')->limit($limit));
    }

    /**
     * Compte les notifications non lues d'un utilisateur.
     */
    public function countUnread(int $userId): int
    {
        return $this->q()->forUser($userId)->unread()->count();
    }

    /**
     * Marque une notification comme lue (appartenant à l'utilisateur).
     */
    public function markAsRead(int $id, int $userId): void
    {
        $this->q()->forUser($userId)->whereKey($id)->update(['is_read' => 1]);
    }

    /**
     * Marque toutes les notifications d'un utilisateur comme lues.
     */
    public function markAllAsRead(int $userId): void
    {
        $this->q()->forUser($userId)->unread()->update(['is_read' => 1]);
    }

    /**
     * Retourne les notifications créées après un ID donné (pour détecter les nouveautés).
     */
    public function getNewSince(int $userId, int $sinceId, int $limit = 20): array
    {
        return static::rows($this->q()->forUser($userId)->where('id', '>', $sinceId)->orderByDesc('id')->limit($limit));
    }

    /**
     * Plus grand identifiant de notification de l'utilisateur (curseur du polling).
     */
    public function maxIdForUser(int $userId): int
    {
        return (int) $this->q()->forUser($userId)->max('id');
    }
}
