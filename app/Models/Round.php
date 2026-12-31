<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


class Round extends Model
{
    protected $table = 'rounds';

    /** Statut ou dates d'une manche modifiés : agrégats player_day_stats à recalculer. */
    public function updateRow(int $id, array $data): bool
    {
        $tracked = array_intersect_key($data, ['status' => true, 'ended_at' => true, 'game_id' => true]) !== [];
        if ($tracked) {
            \App\Services\PlayerStats::markRound($id);
        }

        return parent::updateRow($id, $data);
    }

    public function deleteRow(int $id): bool
    {
        \App\Services\PlayerStats::markRound($id);

        return parent::deleteRow($id);
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(RoundScore::class);
    }

    public function pauses(): HasMany
    {
        return $this->hasMany(RoundPause::class);
    }

    private function nextRoundNumber(int $gameId): int
    {
        return (int) $this->q()->where('game_id', $gameId)->max('round_number') + 1;
    }

    /**
     * Récupère toutes les manches d'une partie, triées par numéro
     */
    public function findByGame(int $gameId): array
    {
        return static::rows($this->q()->where('game_id', $gameId)->orderBy('round_number'));
    }

    /**
     * Crée une nouvelle manche avec numéro auto-incrémenté
     */
    public function createForGame(int $gameId, ?string $notes = null): int
    {
        if ($this->hasActiveRound($gameId)) {
            throw new \DomainException('Terminez la manche en cours avant d\'en créer une nouvelle.');
        }

        return $this->insertRow([
            'game_id'      => $gameId,
            'round_number' => $this->nextRoundNumber($gameId),
            'status'       => 'in_progress',
            'started_at'   => DB::raw('NOW()'),
            'created_at'   => DB::raw('NOW()'),
        ]);
    }

    /**
     * Crée une nouvelle manche déjà terminée avec une durée fixée (en secondes).
     * started_at = NOW() - duration, ended_at = NOW(), status = 'completed'.
     */
    public function createForGameWithDuration(int $gameId, int $durationSeconds, ?string $notes = null): int
    {
        if ($this->hasActiveRound($gameId)) {
            throw new \DomainException('Terminez la manche en cours avant d\'en créer une nouvelle.');
        }

        $durationSeconds = max(0, $durationSeconds);

        return $this->insertRow([
            'game_id'      => $gameId,
            'round_number' => $this->nextRoundNumber($gameId),
            'status'       => 'completed',
            'started_at'   => DB::raw('DATE_SUB(NOW(), INTERVAL ' . $durationSeconds . ' SECOND)'),
            'ended_at'     => DB::raw('NOW()'),
            'created_at'   => DB::raw('NOW()'),
        ]);
    }

    /**
     * Vérifie si la partie a une manche non terminée (in_progress ou paused).
     */
    public function hasActiveRound(int $gameId): bool
    {
        return $this->q()->where('game_id', $gameId)->where('status', '!=', 'completed')->exists();
    }

    /**
     * Met à jour le statut d'une manche
     */
    public function updateStatus(int $id, string $status): bool
    {
        $values = ['status' => $status];
        if ($status === 'completed') {
            $values['ended_at'] = DB::raw('NOW()');
        }

        return $this->updateRow($id, $values);
    }

    /**
     * Rétropolie started_at à partir de la durée réelle mesurée côté client (mode offline).
     * À appeler après updateStatus('completed') pour que ended_at soit déjà positionné.
     */
    public function backfillStartedAt(int $id, int $durationSeconds): bool
    {
        $durationSeconds = max(1, $durationSeconds);
        return $this->updateRow($id, ['started_at' => DB::raw('DATE_SUB(ended_at, INTERVAL ' . $durationSeconds . ' SECOND)')]);
    }

    /**
     * Supprime une manche et ses scores associés
     */
    public function deleteWithScores(int $id): bool
    {
        // Les scores seront supprimés en cascade (FK ON DELETE CASCADE)
        return $this->deleteRow($id);
    }

    /**
     * Renuméro les manches d'une partie (1, 2, 3, …) après suppression.
     */
    public function renumberRounds(int $gameId): void
    {
        $ids = static::column($this->q()->where('game_id', $gameId)->orderBy('round_number')->orderBy('id'), 'id');
        foreach ($ids as $i => $roundId) {
            $this->updateRow((int) $roundId, ['round_number' => $i + 1]);
        }
    }

    /**
     * Compte les manches d'une partie
     */
    public function countByGame(int $gameId): int
    {
        return $this->q()->where('game_id', $gameId)->count();
    }

    /**
     * Calcule la durée brute d'une manche en secondes (ended_at - started_at).
     * Si la manche n'est pas terminée, calcule jusqu'à maintenant.
     */
    public function getRawDurationSeconds(array $round): int
    {
        if (empty($round['started_at'])) {
            return 0;
        }

        $start = new \DateTime($round['started_at']);
        $end = !empty($round['ended_at'])
            ? new \DateTime($round['ended_at'])
            : new \DateTime();

        return max(0, $end->getTimestamp() - $start->getTimestamp());
    }

    /**
     * Calcule la durée effective de jeu d'une manche (brute - pauses).
     */
    public function getPlayDurationSeconds(array $round, int $pauseSeconds): int
    {
        $raw = $this->getRawDurationSeconds($round);
        return max(0, $raw - $pauseSeconds);
    }
}
