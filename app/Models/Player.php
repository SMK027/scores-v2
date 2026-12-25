<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Support\Facades\DB;

use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle Player - Joueurs d'un espace.
 */
class Player extends Model
{
    protected $table = 'players';

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function participations(): HasMany
    {
        return $this->hasMany(GamePlayer::class);
    }

    /** Joueurs non supprimés (suppression logique via deleted_at). */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('deleted_at'));
    }

    /**
     * Liste les joueurs d'un espace.
     */
    public function findBySpace(int $spaceId): array
    {
        return static::rows($this->q('p')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.space_id', $spaceId)
            ->whereNull('p.deleted_at')
            ->orderBy('p.name')
            ->select('p.*', 'u.username as linked_username'));
    }

    /**
     * Vérifie si un user_id est déjà lié à un joueur dans cet espace.
     * Exclut éventuellement un joueur (utile pour l'édition).
     */
    public function isUserLinkedInSpace(int $spaceId, int $userId, ?int $excludePlayerId = null): bool
    {
        return $this->q()->active()
            ->where(['space_id' => $spaceId, 'user_id' => $userId])
            ->when($excludePlayerId !== null, fn (Builder $q) => $q->where('id', '!=', $excludePlayerId))
            ->exists();
    }

    /**
     * Retourne les user_id déjà liés à des joueurs dans un espace.
     * Exclut éventuellement un joueur.
     */
    public function getLinkedUserIds(int $spaceId, ?int $excludePlayerId = null): array
    {
        return static::column($this->q()->active()
            ->where('space_id', $spaceId)
            ->whereNotNull('user_id')
            ->when($excludePlayerId !== null, fn (Builder $q) => $q->where('id', '!=', $excludePlayerId)), 'user_id');
    }

    /**
     * Retourne un joueur avec ses statistiques.
     */
    public function findWithStats(int $id): ?array
    {
        $participations = fn (string $aggregate) => GamePlayer::query()
            ->selectRaw($aggregate)
            ->whereColumn('game_players.player_id', 'p.id');

        return static::row($this->q('p')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.id', $id)
            ->select('p.*', 'u.username as linked_username')
            ->selectSub($participations('COUNT(DISTINCT game_players.game_id)'), 'game_count')
            ->selectSub($participations('COUNT(*)')->where('game_players.is_winner', 1), 'win_count')
            ->selectSub($participations('AVG(game_players.total_score)'), 'avg_score'));
    }

    /**
     * Vérifie qu'un joueur actif appartient à un espace.
     */
    public function isActiveInSpace(int $playerId, int $spaceId): bool
    {
        return $this->q()->active()->whereKey($playerId)->where('space_id', $spaceId)->exists();
    }

    /**
     * Vérifie qu'un joueur actif existe dans un espace.
     */
    public function findActiveByIdInSpace(int $playerId, int $spaceId): ?array
    {
        return static::row($this->q()->active()->whereKey($playerId)->where('space_id', $spaceId));
    }

    /**
     * Retourne le joueur actif lié à un utilisateur dans un espace.
     */
    public function findByUserInSpace(int $spaceId, int $userId): ?array
    {
        return static::row($this->q()->active()->where(['space_id' => $spaceId, 'user_id' => $userId]));
    }

    /**
     * Soft delete d'un joueur.
     */
    public function softDelete(int $id): bool
    {
        return $this->q()->active()->whereKey($id)->update(['deleted_at' => DB::raw('NOW()'), 'user_id' => null]) > 0;
    }

    /**
     * Récupère un joueur supprimé (soft delete).
     */
    public function findDeletedById(int $id): ?array
    {
        return static::row($this->q()->whereKey($id)->whereNotNull('deleted_at'));
    }

    /**
     * Restaure un joueur supprimé.
     */
    public function restore(int $id): bool
    {
        return $this->q()->whereKey($id)->whereNotNull('deleted_at')->update(['deleted_at' => null]) > 0;
    }

    /**
     * Joueurs actifs d'un espace parmi les identifiants donnés.
     *
     * @param list<int> $playerIds
     */
    public function findActiveInSpace(int $spaceId, array $playerIds): array
    {
        return static::rows($this->q()->active()
            ->where('space_id', $spaceId)
            ->whereIn('id', $playerIds)
            ->select('id', 'name', 'user_id'));
    }

    /**
     * Identifiants des joueurs d'un espace liés à un compte restreint
     * pour la participation aux parties ou aux compétitions.
     *
     * @return list<int>
     */
    public function restrictedForCompetitionIds(int $spaceId): array
    {
        $userModel = new User();
        $restricted = [];
        foreach ($this->q()->active()->where('space_id', $spaceId)->whereNotNull('user_id')->get(['id', 'user_id']) as $player) {
            $uid = (int) $player->user_id;
            if ($uid > 0 && (
                $userModel->isRestricted($uid, 'games_participation')
                || $userModel->isRestricted($uid, 'competitions_participation')
            )) {
                $restricted[] = (int) $player->id;
            }
        }

        return $restricted;
    }
}
