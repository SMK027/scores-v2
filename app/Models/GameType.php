<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\HasMany;


/**
 * Modèle GameType - Types de jeux disponibles dans un espace ou globalement.
 */
class GameType extends Model
{
    /** Conditions de victoire acceptées (ENUM game_types.win_condition). */
    public const WIN_CONDITIONS = ['highest_score', 'lowest_score', 'win_loss', 'ranking'];

    protected $table = 'game_types';

    /** Condition de victoire changée ou type supprimé (parties en cascade) : espaces concernés à recalculer. */
    public function updateRow(int $id, array $data): bool
    {
        if (array_key_exists('win_condition', $data)) {
            \App\Services\PlayerStats::markGameType($id);
        }

        return parent::updateRow($id, $data);
    }

    public function deleteRow(int $id): bool
    {
        \App\Services\PlayerStats::markGameType($id);

        return parent::deleteRow($id);
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    /**
     * Durée moyenne (secondes, pauses déduites) des manches terminées ; à filtrer sur g.game_type_id.
     */
    private function averageRoundDurationQuery(): Builder
    {
        return Round::query()
            ->from('rounds as r')
            ->join('games as g', 'g.id', '=', 'r.game_id')
            ->where('r.status', 'completed')
            ->whereNotNull('r.started_at')
            ->whereNotNull('r.ended_at')
            ->selectRaw('ROUND(AVG(TIMESTAMPDIFF(SECOND, r.started_at, r.ended_at) - COALESCE((SELECT SUM(rp.duration_seconds) FROM round_pauses rp WHERE rp.round_id = r.id), 0))) AS avg_duration');
    }

    /**
     * Liste les types de jeux d'un espace (propres + globaux).
     */
    public function findBySpace(int $spaceId): array
    {
        return static::rows($this->q('gt')
            ->select('gt.*')
            // Compteurs limités aux parties de cet espace : un type global est partagé par tous les espaces.
            ->selectSub(Game::query()->selectRaw('COUNT(*)')->whereColumn('games.game_type_id', 'gt.id')->where('games.space_id', $spaceId), 'game_count')
            ->selectSub($this->averageRoundDurationQuery()->whereColumn('g.game_type_id', 'gt.id')->where('g.space_id', $spaceId), 'avg_round_duration')
            ->where(fn (Builder $q) => $q->where('gt.space_id', $spaceId)->orWhere('gt.is_global', 1))
            ->orderBy('gt.is_global')
            ->orderBy('gt.name'));
    }

    /**
     * Liste uniquement les types de jeux propres à un espace (sans les globaux).
     */
    public function findBySpaceOnly(int $spaceId): array
    {
        return static::rows($this->q('gt')
            ->select('gt.*')
            ->selectSub(Game::query()->selectRaw('COUNT(*)')->whereColumn('games.game_type_id', 'gt.id')->where('games.space_id', $spaceId), 'game_count')
            ->selectSub($this->averageRoundDurationQuery()->whereColumn('g.game_type_id', 'gt.id')->where('g.space_id', $spaceId), 'avg_round_duration')
            ->where('gt.space_id', $spaceId)
            ->where('gt.is_global', 0)
            ->orderBy('gt.name'));
    }

    /**
     * Liste tous les types de jeux globaux.
     */
    public function findGlobal(): array
    {
        return static::rows($this->q('gt')
            ->select('gt.*')
            ->selectSub(Game::query()->selectRaw('COUNT(*)')->whereColumn('games.game_type_id', 'gt.id'), 'game_count')
            ->selectSub($this->averageRoundDurationQuery()->whereColumn('g.game_type_id', 'gt.id'), 'avg_round_duration')
            ->where('gt.is_global', 1)
            ->orderBy('gt.name'));
    }

    /**
     * Retourne la durée moyenne effective des manches (en secondes) pour un type de jeu.
     * Null si aucune manche terminée n'est disponible.
     */
    public function getAverageRoundDuration(int $gameTypeId): ?int
    {
        $value = $this->averageRoundDurationQuery()->where('g.game_type_id', $gameTypeId)->toBase()->first()?->avg_duration;

        return $value === null ? null : (int) $value;
    }

    /**
     * Vérifie qu'un type de jeu est accessible depuis un espace donné.
     * Un type est accessible s'il appartient à l'espace ou s'il est global.
     */
    public function isAccessibleInSpace(int $gameTypeId, int $spaceId): bool
    {
        $gt = $this->findRow($gameTypeId);
        if (!$gt) {
            return false;
        }
        return (int) $gt['is_global'] === 1 || (int) $gt['space_id'] === $spaceId;
    }

    /**
     * Remplace un type de jeu local par un type global.
     * Met à jour toutes les parties liées, puis supprime le type local.
     *
     * @return int Nombre de parties mises à jour
     */
    public function replaceWithGlobal(int $localId, int $globalId): int
    {
        $updatedCount = Game::query()->where('game_type_id', $localId)->update(['game_type_id' => $globalId]);

        $this->deleteRow($localId);

        return $updatedCount;
    }
}
