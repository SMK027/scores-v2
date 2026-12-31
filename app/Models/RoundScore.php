<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


class RoundScore extends Model
{
    protected $table = 'round_scores';

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * Récupère les scores d'une manche avec les noms des joueurs
     */
    public function findByRound(int $roundId): array
    {
        return static::rows($this->q('rs')
            ->join('players as p', 'p.id', '=', 'rs.player_id')
            ->where('rs.round_id', $roundId)
            ->orderBy('p.name')
            ->select('rs.*', 'p.name as player_name'));
    }

    /**
     * Récupère les scores d'une manche indexés par player_id
     */
    public function findByRoundIndexed(int $roundId): array
    {
        $scores = $this->findByRound($roundId);
        $indexed = [];
        foreach ($scores as $score) {
            $indexed[$score['player_id']] = $score;
        }
        return $indexed;
    }

    /**
     * Enregistre ou met à jour les scores d'une manche
     */
    public function saveScores(int $roundId, array $scores, string $winCondition = 'highest_score', int $gameId = 0): void
    {
        \App\Services\PlayerStats::markRound($roundId);

        // Supprimer les scores existants pour cette manche
        $this->q()->where('round_id', $roundId)->delete();

        // Pour win_loss, récupérer tous les joueurs de la partie
        if ($winCondition === 'win_loss' && $gameId > 0) {
            $allPlayers = static::column(GamePlayer::query()->where('game_id', $gameId), 'player_id');

            // Insérer tous les joueurs : 1 pour victoire, 0 pour défaite
            $rows = [];
            foreach ($allPlayers as $playerId) {
                $rows[] = [
                    'round_id'  => $roundId,
                    'player_id' => (int) $playerId,
                    'score'     => isset($scores[$playerId]) && $scores[$playerId] == 1 ? 1 : 0,
                ];
            }
            if ($rows !== []) {
                $this->q()->insert($rows);
            }
        } else {
            // Pour les autres conditions, insérer uniquement les scores saisis
            $rows = [];
            foreach ($scores as $playerId => $score) {
                if ($score !== '' && $score !== null) {
                    $rows[] = [
                        'round_id'  => $roundId,
                        'player_id' => (int) $playerId,
                        'score'     => (float) $score,
                    ];
                }
            }
            if ($rows !== []) {
                $this->q()->insert($rows);
            }
        }
    }

    /**
     * Récupère tous les scores de toutes les manches d'une partie, groupés par round_id
     */
    public function findByGame(int $gameId): array
    {
        $rows = static::rows($this->q('rs')
            ->join('rounds as r', 'r.id', '=', 'rs.round_id')
            ->join('players as p', 'p.id', '=', 'rs.player_id')
            ->where('r.game_id', $gameId)
            ->orderBy('r.round_number')
            ->orderBy('p.name')
            ->select('rs.*', 'p.name as player_name'));

        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['round_id']][$row['player_id']] = $row;
        }
        return $grouped;
    }
}
