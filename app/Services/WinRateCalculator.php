<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Player;
use App\Models\RoundScore;
use App\Models\SpaceMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Taux de victoire d'un compte, tous espaces confondus.
 *
 * Une manche compte comme gagnée si le joueur a le meilleur score selon la
 * win_condition du type de jeu (ex-aequo inclus). Seules les manches terminées
 * sont prises en compte, pour les joueurs rattachés au compte dans des espaces
 * dont il est membre (ou propriétaire si $includeOwnedSpaces).
 */
class WinRateCalculator
{
    /**
     * @return array{rounds_played: int, rounds_won: int, win_rate: float, spaces_played: int, breakdown: list<array{space_name: string, played: int, won: int, rate: ?float}>}|null
     */
    public function forUser(int $userId, bool $includeOwnedSpaces = false, ?string $dateFrom = null, ?string $dateTo = null): ?array
    {
        $playerRows = Player::query()
            ->from('players as p')
            ->join('spaces as s', 's.id', '=', 'p.space_id')
            ->where('p.user_id', $userId)
            ->where(function (Builder $q) use ($userId, $includeOwnedSpaces): void {
                $q->whereExists(SpaceMember::query()
                    ->selectRaw('1')
                    ->whereColumn('space_members.space_id', 'p.space_id')
                    ->where('space_members.user_id', $userId)
                    ->toBase());
                if ($includeOwnedSpaces) {
                    $q->orWhere('s.created_by', $userId);
                }
            })
            ->select('p.id as player_id', 'p.space_id', 's.name as space_name')
            ->toBase()
            ->get();

        if ($playerRows->isEmpty()) {
            return null;
        }

        $playerIdToSpace = [];
        $spaceNames = [];
        foreach ($playerRows as $row) {
            $playerIdToSpace[(int) $row->player_id] = (int) $row->space_id;
            $spaceNames[(int) $row->space_id] = (string) $row->space_name;
        }

        if ($dateFrom === null && $dateTo === null) {
            return $this->fromAggregates($playerIdToSpace, $spaceNames);
        }

        // Période : manches terminées où ces joueurs ont un score
        $rounds = RoundScore::query()
            ->from('round_scores as rs')
            ->join('rounds as r', fn ($join) => $join->on('r.id', '=', 'rs.round_id')->where('r.status', '=', 'completed'))
            ->join('games as g', 'g.id', '=', 'r.game_id')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->whereIn('rs.player_id', array_keys($playerIdToSpace))
            ->when($dateFrom !== null, fn (Builder $q) => $q->where('r.ended_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn (Builder $q) => $q->where('r.ended_at', '<=', $dateTo))
            ->distinct()
            ->select('r.id as round_id', 'gt.win_condition')
            ->toBase()
            ->get();

        if ($rounds->isEmpty()) {
            return null;
        }

        // Tous les scores de ces manches en une seule requête
        $scoresByRound = RoundScore::query()
            ->whereIn('round_id', $rounds->pluck('round_id')->all())
            ->select('round_id', 'player_id', 'score')
            ->toBase()
            ->get()
            ->groupBy('round_id');

        $spaceStats = [];

        foreach ($rounds as $round) {
            $scores = $scoresByRound->get($round->round_id);
            if ($scores === null || $scores->isEmpty()) {
                continue;
            }

            $values = $scores->map(fn ($s) => (float) $s->score);
            $best = in_array($round->win_condition, ['lowest_score', 'ranking'], true) ? $values->min() : $values->max();

            foreach ($scores as $score) {
                $spaceId = $playerIdToSpace[(int) $score->player_id] ?? null;
                if ($spaceId === null) {
                    continue;
                }

                $spaceStats[$spaceId] ??= ['played' => 0, 'won' => 0];
                $spaceStats[$spaceId]['played']++;

                if ((float) $score->score === $best) {
                    $spaceStats[$spaceId]['won']++;
                }
            }
        }

        return $this->summarize($spaceStats, $spaceNames);
    }

    /**
     * Sans période : lecture des agrégats player_day_stats (voir PlayerStats), même résultat.
     *
     * @param array<int, int> $playerIdToSpace
     * @param array<int, string> $spaceNames
     * @return array{rounds_played: int, rounds_won: int, win_rate: float, spaces_played: int, breakdown: list<array{space_name: string, played: int, won: int, rate: ?float}>}|null
     */
    private function fromAggregates(array $playerIdToSpace, array $spaceNames): ?array
    {
        PlayerStats::flush();
        $rows = DB::table('player_day_stats')
            ->whereIn('player_id', array_keys($playerIdToSpace))
            ->groupBy('player_id')
            ->selectRaw('player_id, SUM(played) AS played, SUM(won) AS won')
            ->get();

        $spaceStats = [];
        foreach ($rows as $row) {
            $spaceId = $playerIdToSpace[(int) $row->player_id];
            $spaceStats[$spaceId] ??= ['played' => 0, 'won' => 0];
            $spaceStats[$spaceId]['played'] += (int) $row->played;
            $spaceStats[$spaceId]['won'] += (int) $row->won;
        }
        $spaceStats = array_filter($spaceStats, static fn (array $s): bool => $s['played'] > 0);

        return $this->summarize($spaceStats, $spaceNames);
    }

    /**
     * @param array<int, array{played: int, won: int}> $spaceStats
     * @param array<int, string> $spaceNames
     * @return array{rounds_played: int, rounds_won: int, win_rate: float, spaces_played: int, breakdown: list<array{space_name: string, played: int, won: int, rate: ?float}>}|null
     */
    private function summarize(array $spaceStats, array $spaceNames): ?array
    {
        $totalPlayed = array_sum(array_column($spaceStats, 'played'));
        $totalWon = array_sum(array_column($spaceStats, 'won'));
        if ($totalPlayed === 0) {
            return null;
        }

        // Détail par espace (espaces sans manche inclus)
        $breakdown = [];
        foreach ($spaceNames as $spaceId => $name) {
            $stats = $spaceStats[$spaceId] ?? ['played' => 0, 'won' => 0];
            $breakdown[] = [
                'space_name' => $name,
                'played'     => $stats['played'],
                'won'        => $stats['won'],
                'rate'       => $stats['played'] > 0 ? round($stats['won'] * 100.0 / $stats['played'], 1) : null,
            ];
        }
        usort($breakdown, fn (array $a, array $b): int => $b['played'] <=> $a['played']);

        return [
            'rounds_played' => $totalPlayed,
            'rounds_won'    => $totalWon,
            'win_rate'      => round($totalWon * 100.0 / $totalPlayed, 2),
            'spaces_played' => count($spaceStats),
            'breakdown'     => $breakdown,
        ];
    }
}
