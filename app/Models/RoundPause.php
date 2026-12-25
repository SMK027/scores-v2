<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Support\Facades\DB;

use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle pour les pauses de manches.
 * Chaque enregistrement représente une période de pause.
 */
class RoundPause extends Model
{
    protected $table = 'round_pauses';

    /** Durée cumulée des pauses ; une pause encore ouverte compte jusqu'à maintenant. */
    private const TOTAL_PAUSE = 'COALESCE(SUM(CASE     WHEN duration_seconds IS NOT NULL THEN duration_seconds     WHEN resumed_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, paused_at, resumed_at)     ELSE TIMESTAMPDIFF(SECOND, paused_at, NOW()) END), 0)';

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function scopeOpen(Builder $query, int $roundId): void
    {
        $query->where('round_id', $roundId)->whereNull('resumed_at');
    }

    /** @return array<string, \Illuminate\Contracts\Database\Query\Expression> */
    private static function closingValues(): array
    {
        return [
            'resumed_at'       => DB::raw('NOW()'),
            'duration_seconds' => DB::raw('TIMESTAMPDIFF(SECOND, paused_at, NOW())'),
        ];
    }

    /**
     * Crée un enregistrement de pause (début de pause).
     */
    public function startPause(int $roundId): int
    {
        return $this->insertRow(['round_id' => $roundId, 'paused_at' => DB::raw('NOW()')]);
    }

    /**
     * Termine la pause en cours pour une manche (reprise du jeu).
     */
    public function endPause(int $roundId): bool
    {
        $this->q()->open($roundId)->orderByDesc('id')->limit(1)->update(static::closingValues());

        return true;
    }

    /**
     * Termine toutes les pauses ouvertes d'une manche (en cas de terminaison directe).
     */
    public function endAllOpenPauses(int $roundId): bool
    {
        $this->q()->open($roundId)->update(static::closingValues());

        return true;
    }

    /**
     * Vérifie s'il y a une pause en cours (non terminée) pour une manche.
     */
    public function hasOpenPause(int $roundId): bool
    {
        return $this->q()->open($roundId)->exists();
    }

    /**
     * Récupère toutes les pauses d'une manche.
     */
    public function findByRound(int $roundId): array
    {
        return static::rows($this->q()->where('round_id', $roundId)->orderBy('paused_at'));
    }

    /**
     * Calcule le temps total de pause en secondes pour une manche.
     */
    public function getTotalPauseSeconds(int $roundId): int
    {
        return (int) ($this->q()->where('round_id', $roundId)->selectRaw(self::TOTAL_PAUSE . ' AS total_pause')->toBase()->first()?->total_pause ?? 0);
    }

    /**
     * Calcule le temps total de pause en secondes pour plusieurs manches.
     * Retourne un tableau indexé par round_id.
     */
    public function getTotalPauseSecondsByRounds(array $roundIds): array
    {
        if (empty($roundIds)) {
            return [];
        }

        $totals = $this->q()
            ->whereIn('round_id', $roundIds)
            ->groupBy('round_id')
            ->select('round_id')
            ->selectRaw(self::TOTAL_PAUSE . ' AS total_pause')
            ->toBase()
            ->pluck('total_pause', 'round_id');

        $result = [];
        foreach ($totals as $roundId => $total) {
            $result[(int) $roundId] = (int) $total;
        }
        return $result;
    }
}
