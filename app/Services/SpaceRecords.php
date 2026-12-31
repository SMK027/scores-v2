<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Records d'un espace : par type de jeu (meilleure manche, meilleure partie, plus de victoires,
 * plus longue série de victoires) et pour l'espace entier. Bornes de dates optionnelles
 * (saisons) appliquées à la date de fin des parties.
 *
 * « Meilleur » suit la condition de victoire : score le plus haut, ou le plus bas pour
 * lowest_score. Les types « classement » et « victoire/défaite » n'ont pas de record de score.
 */
class SpaceRecords
{
    /** Durée de cache (s) : les records peuvent avoir quelques minutes de retard sur la saisie. */
    public const CACHE_TTL = 600;

    /**
     * Records mis en cache (non invalidé à chaque saisie : sur un gros espace le calcul relit
     * tous les scores).
     *
     * @return array{by_type: list<array<string, mixed>>, space: array<string, mixed>, computed_at: string}
     */
    public function cached(int $spaceId, ?string $from = null, ?string $to = null): array
    {
        return \Illuminate\Support\Facades\Cache::remember(
            "space-records:{$spaceId}:" . ($from ?? '') . ':' . ($to ?? ''),
            self::CACHE_TTL,
            fn () => $this->forSpace($spaceId, $from, $to) + ['computed_at' => now()->format('Y-m-d H:i:s')],
        );
    }

    /**
     * @return array{by_type: list<array<string, mixed>>, space: array<string, mixed>}
     */
    public function forSpace(int $spaceId, ?string $from = null, ?string $to = null): array
    {
        $range = static function ($q, string $column) use ($from, $to) {
            return $q->when($from !== null, fn ($q) => $q->where($column, '>=', $from))
                ->when($to !== null, fn ($q) => $q->where($column, '<=', $to));
        };

        // Parties et victoires par (type, joueur) : compteurs, plus de victoires, plus de parties.
        $counts = $range(DB::table('games as g')
            ->join('game_players as gp', 'gp.game_id', '=', 'g.id')
            ->where('g.space_id', $spaceId)->where('g.status', 'completed'), 'g.ended_at')
            ->groupBy('g.game_type_id', 'gp.player_id')
            ->selectRaw('g.game_type_id, gp.player_id, COUNT(*) AS games, SUM(gp.is_winner = 1) AS wins')
            ->get();

        $types = DB::table('game_types')->whereIn('id', $counts->pluck('game_type_id')->unique()->all())
            ->orderBy('name')->get(['id', 'name', 'win_condition']);

        $gamesByType = [];
        $winsByType = [];
        $gamesByPlayer = [];
        $winsByPlayer = [];
        foreach ($counts as $row) {
            $type = (int) $row->game_type_id;
            $pid = (int) $row->player_id;
            $gamesByPlayer[$pid] = ($gamesByPlayer[$pid] ?? 0) + (int) $row->games;
            $winsByPlayer[$pid] = ($winsByPlayer[$pid] ?? 0) + (int) $row->wins;
            $winsByType[$type][$pid] = (int) $row->wins;
        }
        // Nombre de parties par type (une partie compte une fois, pas une fois par joueur).
        foreach ($range(DB::table('games as g')->where('g.space_id', $spaceId)->where('g.status', 'completed'), 'g.ended_at')
            ->groupBy('g.game_type_id')->selectRaw('g.game_type_id, COUNT(*) AS n')->get() as $row) {
            $gamesByType[(int) $row->game_type_id] = (int) $row->n;
        }

        $bestRounds = $this->bestScores($spaceId, true, $from, $to);
        $bestGames = $this->bestScores($spaceId, false, $from, $to);
        $streaks = $this->streaks($spaceId, $from, $to);

        $playerIds = array_keys($gamesByPlayer);
        $names = $playerIds === [] ? [] : DB::table('players')->whereIn('id', $playerIds)->pluck('name', 'id')->all();
        $top = static function (array $values) use ($names): ?array {
            $values = array_filter($values);
            if ($values === []) {
                return null;
            }
            // Le plus grand ; à égalité, ordre alphabétique.
            uksort($values, static fn ($a, $b): int => [$values[$b], $names[$a] ?? ''] <=> [$values[$a], $names[$b] ?? '']);
            $pid = (int) array_key_first($values);

            return ['player' => (string) ($names[$pid] ?? '?'), 'player_id' => $pid, 'value' => (int) $values[$pid]];
        };

        $byType = [];
        foreach ($types as $type) {
            $id = (int) $type->id;
            $byType[] = [
                'game_type_id'   => $id,
                'name'           => (string) $type->name,
                'win_condition'  => (string) $type->win_condition,
                'games'          => $gamesByType[$id] ?? 0,
                'best_round'     => $bestRounds[$id] ?? null,
                'best_game'      => $bestGames[$id] ?? null,
                'most_wins'      => $top($winsByType[$id] ?? []),
                'longest_streak' => $streaks['by_type'][$id] ?? null,
            ];
        }

        return [
            'by_type' => $byType,
            'space'   => [
                'longest_streak' => $streaks['overall'],
                'most_games'     => $top($gamesByPlayer),
                'most_wins'      => $top($winsByPlayer),
            ],
        ];
    }

    /**
     * Meilleure manche (ou meilleure partie) de chaque type à score, avec son détenteur :
     * le plus haut, ou le plus bas pour lowest_score ; à égalité, le premier réalisé.
     *
     * @return array<int, array{player: string, player_id: int, value: float, date: ?string}>
     */
    private function bestScores(int $spaceId, bool $rounds, ?string $from, ?string $to): array
    {
        $dateColumn = $rounds ? 'r.ended_at' : 'g.ended_at';
        $scoreColumn = $rounds ? 'rs.score' : 'gp.total_score';
        $joins = $rounds
            ? "JOIN rounds r ON r.game_id = g.id AND r.status = 'completed' JOIN round_scores rs ON rs.round_id = r.id"
            : 'JOIN game_players gp ON gp.game_id = g.id';
        $where = $rounds ? '' : "AND g.status = 'completed'";
        $bindings = [$spaceId];
        if ($from !== null) {
            $where .= " AND {$dateColumn} >= ?";
            $bindings[] = $from;
        }
        if ($to !== null) {
            $where .= " AND {$dateColumn} <= ?";
            $bindings[] = $to;
        }
        $player = $rounds ? 'rs.player_id' : 'gp.player_id';

        $rows = DB::select(<<<SQL
            SELECT x.game_type_id, x.player_id, p.name, x.score, x.at
            FROM (
                SELECT g.game_type_id, {$player} AS player_id, {$scoreColumn} AS score, {$dateColumn} AS at,
                       ROW_NUMBER() OVER (
                           PARTITION BY g.game_type_id
                           ORDER BY CASE WHEN gt.win_condition = 'lowest_score' THEN {$scoreColumn} ELSE -{$scoreColumn} END, {$dateColumn}
                       ) AS rn
                FROM games g
                JOIN game_types gt ON gt.id = g.game_type_id AND gt.win_condition IN ('highest_score', 'lowest_score')
                {$joins}
                WHERE g.space_id = ? {$where}
            ) x
            JOIN players p ON p.id = x.player_id
            WHERE x.rn = 1
            SQL, $bindings);

        $best = [];
        foreach ($rows as $row) {
            $best[(int) $row->game_type_id] = [
                'player' => (string) $row->name, 'player_id' => (int) $row->player_id,
                'value' => (float) $row->score, 'date' => $row->at,
            ];
        }

        return $best;
    }

    /**
     * Plus longues séries de parties gagnées d'affilée (par joueur, dans l'ordre de fin des parties),
     * tous types confondus et par type de jeu.
     *
     * @return array{overall: ?array{player: string, player_id: int, value: int}, by_type: array<int, array{player: string, player_id: int, value: int}>}
     */
    private function streaks(int $spaceId, ?string $from, ?string $to): array
    {
        $rows = DB::table('game_players as gp')
            ->join('games as g', 'g.id', '=', 'gp.game_id')
            ->where('g.space_id', $spaceId)->where('g.status', 'completed')
            ->when($from !== null, fn ($q) => $q->where('g.ended_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('g.ended_at', '<=', $to))
            ->orderBy('gp.player_id')->orderBy('g.ended_at')->orderBy('g.id')
            ->select('gp.player_id', 'g.game_type_id', 'gp.is_winner')
            ->cursor();

        $best = null;
        $bestByType = [];
        $current = 0;
        $currentByType = [];
        $player = null;
        foreach ($rows as $row) {
            $pid = (int) $row->player_id;
            if ($pid !== $player) {
                $player = $pid;
                $current = 0;
                $currentByType = [];
            }
            $type = (int) $row->game_type_id;
            if ((int) $row->is_winner === 1) {
                $current++;
                $currentByType[$type] = ($currentByType[$type] ?? 0) + 1;
                if ($best === null || $current > $best['value']) {
                    $best = ['player_id' => $pid, 'value' => $current];
                }
                if (!isset($bestByType[$type]) || $currentByType[$type] > $bestByType[$type]['value']) {
                    $bestByType[$type] = ['player_id' => $pid, 'value' => $currentByType[$type]];
                }
            } else {
                $current = 0;
                $currentByType[$type] = 0;
            }
        }

        $ids = array_unique(array_merge($best !== null ? [$best['player_id']] : [], array_column($bestByType, 'player_id')));
        $names = $ids === [] ? [] : DB::table('players')->whereIn('id', $ids)->pluck('name', 'id')->all();
        $named = static fn (array $s): array => ['player' => (string) ($names[$s['player_id']] ?? '?'), 'player_id' => $s['player_id'], 'value' => $s['value']];

        return [
            'overall' => $best !== null ? $named($best) : null,
            'by_type' => array_map($named, $bestByType),
        ];
    }
}
