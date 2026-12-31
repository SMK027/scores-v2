<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Décompte des manches terminées jouées et gagnées par joueur.
 *
 * Le gagnant d'une manche est celui qui a le meilleur score selon la
 * win_condition du type de jeu ; en cas d'égalité, tous les ex-aequo gagnent.
 * Les manches terminées des parties encore en cours sont incluses.
 * Portée espace : agrégats player_day_stats ; portée compétition : calcul direct.
 */
class RoundTally
{
    /**
     * @param 'space_id'|'competition_id' $scope Colonne de games servant de filtre
     * @return array{played: array<int, int>, won: array<int, int>}
     */
    public static function count(string $scope, int $id, ?string $fromDay = null, ?string $toDay = null): array
    {
        if ($scope === 'space_id') {
            return self::fromAggregates($id, $fromDay, $toDay);
        }
        $column = 'competition_id';

        // Agrégation côté base : charger tous les scores en PHP dépassait 256 Mo
        // de mémoire pour un espace de quelques dizaines de milliers de parties.
        $rows = DB::select(<<<SQL
            SELECT rs.player_id, COUNT(*) AS played, SUM(rs.score = b.best_score) AS won
            FROM (
                SELECT r.id AS round_id,
                       CASE WHEN MAX(gt.win_condition) IN ('ranking', 'lowest_score') THEN MIN(rs2.score) ELSE MAX(rs2.score) END AS best_score
                FROM games g
                JOIN game_types gt ON gt.id = g.game_type_id
                JOIN rounds r ON r.game_id = g.id AND r.status = 'completed'
                JOIN round_scores rs2 ON rs2.round_id = r.id
                WHERE g.{$column} = ?
                GROUP BY r.id
            ) b
            JOIN round_scores rs ON rs.round_id = b.round_id
            GROUP BY rs.player_id
            SQL, [$id]);

        $played = [];
        $won = [];
        foreach ($rows as $row) {
            $pid = (int) $row->player_id;
            $played[$pid] = (int) $row->played;
            if ((int) $row->won > 0) {
                $won[$pid] = (int) $row->won;
            }
        }

        return ['played' => $played, 'won' => $won];
    }

    /**
     * Portée espace : lue dans les agrégats player_day_stats (voir PlayerStats), bornée
     * en jours entiers (saisons) si demandé.
     *
     * @return array{played: array<int, int>, won: array<int, int>}
     */
    private static function fromAggregates(int $spaceId, ?string $fromDay, ?string $toDay): array
    {
        PlayerStats::flush();
        $rows = DB::table('player_day_stats')
            ->where('space_id', $spaceId)
            ->when($fromDay !== null, fn ($q) => $q->where('day', '>=', $fromDay))
            ->when($toDay !== null, fn ($q) => $q->where('day', '<=', $toDay))
            ->groupBy('player_id')
            ->selectRaw('player_id, SUM(played) AS played, SUM(won) AS won')
            ->get();

        $played = [];
        $won = [];
        foreach ($rows as $row) {
            $pid = (int) $row->player_id;
            $played[$pid] = (int) $row->played;
            if ((int) $row->won > 0) {
                $won[$pid] = (int) $row->won;
            }
        }

        return ['played' => $played, 'won' => $won];
    }
}
