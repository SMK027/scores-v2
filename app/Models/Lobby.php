<?php

declare(strict_types=1);

namespace App\Models;

use App\Realtime\Realtime;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;


/**
 * Modèle Lobby — salons persistants pour jeux interactifs.
 */
class Lobby extends Model
{
    protected $table = 'lobbies';

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(LobbyMember::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(LobbyInvitation::class);
    }

    /**
     * Crée un lobby.
     */
    public function createLobby(int $spaceId, int $userId, string $name, string $gameKey, array $gameConfig, string $visibility = 'public'): int
    {
        $lobbyId = $this->insertRow([
            'space_id'    => $spaceId,
            'created_by'  => $userId,
            'name'        => $name,
            'game_key'    => $gameKey,
            'game_config' => json_encode($gameConfig),
            'visibility'  => $visibility,
        ]);

        // L'hôte est automatiquement membre
        $this->addMember($lobbyId, $userId);

        return $lobbyId;
    }

    /**
     * Récupère un lobby avec ses membres.
     */
    public function findWithMembers(int $id): ?array
    {
        $row = static::row($this->q('l')
            ->join('users as u', 'u.id', '=', 'l.created_by')
            ->where('l.id', $id)
            ->select('l.*', 'u.username as creator_name'));
        if (!$row) {
            return null;
        }
        $row['game_config'] = json_decode($row['game_config'], true);
        $row['members'] = $this->getMembers($id);
        $row['invitations'] = $this->getPendingInvitations($id);
        return $row;
    }

    /**
     * Liste les lobbies d'un espace (ouverts d'abord).
     */
    public function findBySpace(int $spaceId): array
    {
        $rows = static::rows($this->q('l')
            ->join('users as u', 'u.id', '=', 'l.created_by')
            ->where('l.space_id', $spaceId)
            ->where('l.status', '!=', 'closed')
            ->select('l.*', 'u.username as creator_name')
            ->selectSub(LobbyMember::query()->selectRaw('COUNT(*)')->whereColumn('lobby_members.lobby_id', 'l.id'), 'member_count')
            ->orderByRaw("FIELD(l.status, 'open', 'in_game', 'closed')")
            ->orderByDesc('l.updated_at')
            ->limit(50));
        foreach ($rows as &$row) {
            $row['game_config'] = json_decode($row['game_config'], true);
        }
        return $rows;
    }

    /**
     * Récupère les membres d'un lobby.
     */
    public function getMembers(int $lobbyId): array
    {
        return static::rows(LobbyMember::query()
            ->from('lobby_members as lm')
            ->join('users as u', 'u.id', '=', 'lm.user_id')
            ->where('lm.lobby_id', $lobbyId)
            ->orderBy('lm.joined_at')
            ->select('lm.*', 'u.username', 'u.avatar'));
    }

    /**
     * Ajoute un membre au lobby.
     */
    public function addMember(int $lobbyId, int $userId): bool
    {
        if ($this->isMember($lobbyId, $userId)) {
            return false;
        }
        LobbyMember::query()->insert(['lobby_id' => $lobbyId, 'user_id' => $userId]);
        Realtime::lobby($lobbyId, 'members');
        return true;
    }

    /**
     * Retire un membre du lobby.
     */
    public function removeMember(int $lobbyId, int $userId): bool
    {
        $removed = LobbyMember::query()->where(['lobby_id' => $lobbyId, 'user_id' => $userId])->delete() > 0;
        if ($removed) {
            Realtime::lobby($lobbyId, 'members');
        }
        return $removed;
    }

    /**
     * Vérifie si un utilisateur est membre d'un lobby.
     */
    public function isMember(int $lobbyId, int $userId): bool
    {
        return LobbyMember::query()->where(['lobby_id' => $lobbyId, 'user_id' => $userId])->exists();
    }

    /**
     * Invite un utilisateur au lobby.
     */
    public function invite(int $lobbyId, int $invitedUserId, int $invitedBy): bool
    {
        // Vérifier doublon
        if (LobbyInvitation::query()->where(['lobby_id' => $lobbyId, 'invited_user_id' => $invitedUserId])->exists()) {
            return false;
        }
        LobbyInvitation::query()->insert([
            'lobby_id'        => $lobbyId,
            'invited_user_id' => $invitedUserId,
            'invited_by'      => $invitedBy,
        ]);
        return true;
    }

    /**
     * Récupère les invitations en attente d'un lobby.
     */
    public function getPendingInvitations(int $lobbyId): array
    {
        return static::rows(LobbyInvitation::query()
            ->from('lobby_invitations as li')
            ->join('users as u', 'u.id', '=', 'li.invited_user_id')
            ->where('li.lobby_id', $lobbyId)
            ->where('li.status', 'pending')
            ->orderByDesc('li.created_at')
            ->select('li.*', 'u.username as invited_username'));
    }

    /**
     * Récupère les invitations reçues par un utilisateur dans un espace.
     */
    public function getInvitationsForUser(int $spaceId, int $userId): array
    {
        return static::rows(LobbyInvitation::query()
            ->from('lobby_invitations as li')
            ->join('lobbies as l', 'l.id', '=', 'li.lobby_id')
            ->join('users as u', 'u.id', '=', 'li.invited_by')
            ->where('li.invited_user_id', $userId)
            ->where('l.space_id', $spaceId)
            ->where('li.status', 'pending')
            ->where('l.status', 'open')
            ->orderByDesc('li.created_at')
            ->select('li.*', 'l.name as lobby_name', 'l.game_key', 'u.username as invited_by_name'));
    }

    /**
     * Accepte une invitation (ajoute au lobby).
     */
    public function acceptInvitation(int $invitationId, int $userId): bool
    {
        $inv = static::row(LobbyInvitation::query()->pending()->whereKey($invitationId)->where('invited_user_id', $userId));
        if (!$inv) {
            return false;
        }
        LobbyInvitation::query()->whereKey($invitationId)->update(['status' => 'accepted']);
        $this->addMember((int) $inv['lobby_id'], $userId);
        return true;
    }

    /**
     * Décline une invitation.
     */
    public function declineInvitation(int $invitationId, int $userId): bool
    {
        return LobbyInvitation::query()->pending()
            ->whereKey($invitationId)
            ->where('invited_user_id', $userId)
            ->update(['status' => 'declined']) > 0;
    }

    /**
     * Passe le lobby en mode « en jeu ».
     */
    public function setInGame(int $lobbyId, int $sessionId): void
    {
        $this->updateRow($lobbyId, ['status' => 'in_game', 'current_session_id' => $sessionId, 'updated_at' => now()]);
    }

    /**
     * Repasse le lobby en mode « ouvert » après fin de partie.
     */
    public function setOpen(int $lobbyId): void
    {
        $this->updateRow($lobbyId, ['status' => 'open', 'current_session_id' => null, 'updated_at' => now()]);
    }

    /**
     * Ferme un lobby.
     */
    public function closeLobby(int $lobbyId, int $userId): bool
    {
        $closed = $this->q()
            ->whereKey($lobbyId)
            ->where('created_by', $userId)
            ->whereIn('status', ['open', 'in_game'])
            ->update(['status' => 'closed', 'updated_at' => now()]) > 0;
        if ($closed) {
            Realtime::lobby($lobbyId, 'status');
        }
        return $closed;
    }

    /**
     * Toute mise à jour du salon (statut, partie en cours) est signalée à ses membres.
     */
    public function updateRow(int $id, array $data): bool
    {
        parent::updateRow($id, $data);
        Realtime::lobby($id, 'status');

        return true;
    }

    /**
     * Recherche les membres de l'espace pouvant être invités (pas déjà membres/invités).
     */
    public function searchInvitableMembers(int $lobbyId, int $spaceId, string $search): array
    {
        return static::rows(SpaceMember::query()
            ->from('space_members as sm')
            ->join('users as u', 'u.id', '=', 'sm.user_id')
            ->where('sm.space_id', $spaceId)
            ->where('u.username', 'like', '%' . $search . '%')
            ->whereNotIn('u.id', LobbyMember::query()->select('user_id')->where('lobby_id', $lobbyId))
            ->whereNotIn('u.id', LobbyInvitation::query()->pending()->select('invited_user_id')->where('lobby_id', $lobbyId))
            ->where('u.is_bot', 0)
            ->orderBy('u.username')
            ->limit(10)
            ->select('u.id', 'u.username', 'u.avatar'));
    }

    /**
     * Nombre de membres dans un lobby.
     */
    public function getMemberCount(int $lobbyId): int
    {
        return LobbyMember::query()->where('lobby_id', $lobbyId)->count();
    }

    /**
     * Récupère les détails d'une invitation lobby (pour notifications).
     * Retourne : id, lobby_id, invited_user_id, invited_by, status + lobby.name, lobby.space_id, lobby.created_by
     */
    public function findInvitationById(int $invId): ?array
    {
        return static::row(LobbyInvitation::query()
            ->from('lobby_invitations as li')
            ->join('lobbies as l', 'l.id', '=', 'li.lobby_id')
            ->where('li.id', $invId)
            ->select('li.*', 'l.name as lobby_name', 'l.space_id', 'l.created_by as lobby_host_id'));
    }
}
