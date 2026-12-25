<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

use Illuminate\Support\Facades\DB;

/**
 * Modèle Competition – Compétitions organisées sur un espace.
 */
class Competition extends Model
{
    protected $table = 'competitions';

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(CompetitionSession::class);
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function allowedGameTypes(): BelongsToMany
    {
        return $this->belongsToMany(GameType::class, 'competition_game_types');
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class, 'competition_players')->withPivot('added_by', 'created_at');
    }

    /**
     * Sous-requête COUNT(*) des lignes rattachées à la compétition « c » (colonne competition_id).
     */
    private static function countFor(Builder $query): Builder
    {
        return $query->selectRaw('COUNT(*)')->whereColumn($query->qualifyColumn('competition_id'), 'c.id');
    }

    /**
     * Compétitions d'un espace, triées par date de début desc.
     */
    public function findBySpace(int $spaceId): array
    {
        return static::rows($this->q('c')
            ->leftJoin('users as u', 'u.id', '=', 'c.created_by')
            ->select('c.*', 'u.username as creator_name')
            ->selectSub(static::countFor(CompetitionSession::query()), 'session_count')
            ->where('c.space_id', $spaceId)
            ->orderByDesc('c.starts_at'));
    }

    /**
     * Prochaine competition planifiee d'un espace.
     */
    public function findNextBySpace(int $spaceId): ?array
    {
        return static::row($this->q('c')
            ->leftJoin('users as u', 'u.id', '=', 'c.created_by')
            ->select('c.*', 'u.username as creator_name')
            ->selectSub(static::countFor(CompetitionSession::query()), 'session_count')
            ->where('c.space_id', $spaceId)
            ->where('c.status', 'planned')
            ->where('c.starts_at', '>=', now())
            ->orderBy('c.starts_at'));
    }

    /**
     * Détail d'une compétition avec infos complémentaires.
     */
    public function findWithDetails(int $id): ?array
    {
        return static::row($this->q('c')
            ->leftJoin('users as u', 'u.id', '=', 'c.created_by')
            ->select('c.*', 'u.username as creator_name')
            ->selectSub(static::countFor(CompetitionSession::query()), 'session_count')
            ->leftJoin('spaces as s', 's.id', '=', 'c.space_id')
            ->addSelect('s.name as space_name')
            ->selectSub(static::countFor(Game::query()), 'game_count')
            ->selectSub(static::countFor(CompetitionGameType::query()), 'allowed_game_type_count')
            ->selectSub(static::countFor(CompetitionPlayer::query()), 'participant_count')
            ->where('c.id', $id));
    }

    /**
     * Clôture générale : désactive toutes les sessions et passe le statut à closed.
     */
    public function closeCompetition(int $id): void
    {
        CompetitionSession::query()->where('competition_id', $id)->update(['is_active' => 0]);

        $this->updateRow($id, ['status' => 'closed']);
    }

    /**
     * Active la compétition.
     */
    public function activate(int $id): void
    {
        $this->updateRow($id, ['status' => 'active']);
    }

    /**
     * Met la compétition en pause (les sessions restent actives mais bloquées).
     */
    public function pause(int $id): void
    {
        $this->updateRow($id, ['status' => 'paused']);
    }

    /**
     * Reprend une compétition en pause.
     */
    public function resume(int $id): void
    {
        $this->updateRow($id, ['status' => 'active']);
    }

    /**
     * Types de jeu autorisés pour une compétition.
     */
    public function getAllowedGameTypes(int $competitionId): array
    {
        return static::rows(GameType::query()
            ->join('competition_game_types as cgt', 'cgt.game_type_id', '=', 'game_types.id')
            ->where('cgt.competition_id', $competitionId)
            ->orderBy('game_types.name')
            ->select('game_types.*'));
    }

    /**
     * IDs des types de jeu autorisés pour une compétition.
     */
    public function getAllowedGameTypeIds(int $competitionId): array
    {
        return array_map('intval', static::column(CompetitionGameType::query()->where('competition_id', $competitionId), 'game_type_id'));
    }

    /**
     * Synchronise la liste des types de jeu autorisés.
     */
    public function syncAllowedGameTypes(int $competitionId, int $spaceId, array $gameTypeIds): void
    {
        $gameTypeIds = array_values(array_unique(array_map('intval', $gameTypeIds)));
        if (empty($gameTypeIds)) {
            throw new \InvalidArgumentException('Au moins un type de jeu doit être autorisé pour la compétition.');
        }

        $validIds = array_map('intval', static::column(GameType::query()
            ->where(fn (Builder $q) => $q->where('space_id', $spaceId)->orWhere('is_global', 1))
            ->whereIn('id', $gameTypeIds), 'id'));

        if (count($validIds) !== count($gameTypeIds)) {
            throw new \InvalidArgumentException('Un ou plusieurs types de jeu sélectionnés ne sont pas valides pour cet espace.');
        }

        DB::transaction(function () use ($competitionId, $validIds): void {
            CompetitionGameType::query()->where('competition_id', $competitionId)->delete();
            CompetitionGameType::query()->insert(array_map(
                static fn (int $gtId): array => ['competition_id' => $competitionId, 'game_type_id' => $gtId],
                $validIds
            ));
        });
    }

    /**
     * Liste des joueurs inscrits à une compétition.
     */
    public function getRegisteredPlayers(int $competitionId): array
    {
        return static::rows(Player::query()
            ->from('players as p')
            ->join('competition_players as cp', 'cp.player_id', '=', 'p.id')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->where('cp.competition_id', $competitionId)
            ->whereNull('p.deleted_at')
            ->orderBy('p.name')
            ->select('p.*', 'u.username as linked_username', 'cp.added_by', 'cp.created_at as registered_at'));
    }

    /**
     * Vérifie si un joueur est inscrit à une compétition.
     */
    public function isPlayerRegistered(int $competitionId, int $playerId): bool
    {
        return CompetitionPlayer::query()->where(['competition_id' => $competitionId, 'player_id' => $playerId])->exists();
    }

    /**
     * Inscrit un joueur à une compétition.
     */
    public function registerPlayer(int $competitionId, int $playerId, ?int $addedBy = null): void
    {
        CompetitionPlayer::query()->insertOrIgnore([
            'competition_id' => $competitionId,
            'player_id'      => $playerId,
            'added_by'       => $addedBy,
        ]);
    }

    /**
     * Désinscrit un joueur d'une compétition.
     */
    public function unregisterPlayer(int $competitionId, int $playerId): void
    {
        CompetitionPlayer::query()->where(['competition_id' => $competitionId, 'player_id' => $playerId])->delete();
    }
}
