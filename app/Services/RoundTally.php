<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\RoundScore;

/**
 * Décompte des manches terminées jouées et gagnées par joueur.
 *
 * Le gagnant d'une manche est celui qui a le meilleur score selon la
 * win_condition du type de jeu ; en cas d'égalité, tous les ex-aequo gagnent.
 * Les manches terminées des parties encore en cours sont incluses.
 */
class RoundTally
{
    /**
     * @param 'space_id'|'competition_id' $scope Colonne de games servant de filtre
     * @return array{played: array<int, int>, won: array<int, int>}
     */
    public static function count(string $scope, int $id): array
    {
        $scores = RoundScore::query()
            ->from('round_scores as rs')
            ->join('rounds as r', 'r.id', '=', 'rs.round_id')
            ->join('games as g', 'g.id', '=', 'r.game_id')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.' . ($scope === 'competition_id' ? 'competition_id' : 'space_id'), $id)
            ->where('r.status', 'completed')
            ->select('rs.round_id', 'rs.player_id', 'rs.score', 'gt.win_condition')
            ->toBase()
            ->get()
            ->groupBy('round_id');

        $played = [];
        $won = [];
        foreach ($scores as $roundScores) {
            $values = $roundScores->map(fn ($s) => (float) $s->score);
            $winCondition = (string) $roundScores->first()->win_condition;
            $best = in_array($winCondition, ['ranking', 'lowest_score'], true) ? $values->min() : $values->max();

            foreach ($roundScores as $score) {
                $pid = (int) $score->player_id;
                $played[$pid] = ($played[$pid] ?? 0) + 1;
                if ((float) $score->score === $best) {
                    $won[$pid] = ($won[$pid] ?? 0) + 1;
                }
            }
        }

        return ['played' => $played, 'won' => $won];
    }
}
