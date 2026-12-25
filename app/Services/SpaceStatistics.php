<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameType;
use App\Models\Model;
use App\Models\Player;
use App\Models\Round;
use App\Models\RoundScore;
use Illuminate\Database\Eloquent\Builder;

/**
 * Statistiques d'un espace (tableau de bord /spaces/{id}/stats).
 */
class SpaceStatistics
{
    /**
     * Toutes les données du tableau de bord.
     */
    public function dashboard(int $spaceId): array
    {
        $performance = $this->roundPerformance($spaceId);

        return [
            'overview'         => $this->overview($spaceId),
            'topPlayers'       => $this->topPlayers($performance, 10),
            'recentGames'      => $this->recentGames($spaceId, 5),
            'statsByGameType'  => $this->statsByGameType($spaceId),
            'monthlyActivity'  => $this->monthlyActivity($spaceId, 12),
            'mostActivePlayer' => $this->mostActivePlayer($performance),
        ];
    }

    /**
     * Vue d'ensemble chiffrée de l'espace.
     */
    public function overview(int $spaceId): array
    {
        $games = Game::query()->where('space_id', $spaceId);

        return [
            'total_games'      => (clone $games)->count(),
            'completed_games'  => (clone $games)->where('status', 'completed')->count(),
            'active_games'     => (clone $games)->where('status', 'in_progress')->count(),
            'total_players'    => Player::query()->where('space_id', $spaceId)->count(),
            'total_game_types' => GameType::query()->where(fn (Builder $q) => $q->where('space_id', $spaceId)->orWhere('is_global', 1))->count(),
            'total_rounds'     => Round::query()->join('games', 'games.id', '=', 'rounds.game_id')->where('games.space_id', $spaceId)->count(),
        ];
    }

    /**
     * Dernières parties (terminées ou en cours) avec le ou les gagnants.
     */
    public function recentGames(int $spaceId, int $limit): array
    {
        $winners = GamePlayer::query()
            ->from('game_players as gp2')
            ->join('players as p', 'p.id', '=', 'gp2.player_id')
            ->whereColumn('gp2.game_id', 'g.id')
            ->where('gp2.rank', 1)
            ->selectRaw("GROUP_CONCAT(p.name SEPARATOR ', ')");

        return Model::rows(Game::query()
            ->from('games as g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.space_id', $spaceId)
            ->select('g.id', 'g.status', 'g.created_at', 'gt.name as game_type_name')
            ->selectSub(GamePlayer::query()->selectRaw('COUNT(*)')->whereColumn('game_players.game_id', 'g.id'), 'player_count')
            ->selectSub($winners, 'winner_name')
            ->orderByDesc('g.created_at')
            ->limit($limit));
    }

    /**
     * Statistiques par type de jeu propre à l'espace.
     */
    public function statsByGameType(int $spaceId): array
    {
        return Model::rows(GameType::query()
            ->from('game_types as gt')
            ->leftJoin('games as g', 'g.game_type_id', '=', 'gt.id')
            ->where('gt.space_id', $spaceId)
            ->groupBy('gt.id', 'gt.name', 'gt.win_condition')
            ->select('gt.id', 'gt.name', 'gt.win_condition')
            ->selectRaw('COUNT(g.id) AS total_games')
            ->selectRaw("SUM(CASE WHEN g.status = 'completed' THEN 1 ELSE 0 END) AS completed_games")
            ->selectRaw('ROUND(AVG((SELECT COUNT(*) FROM rounds r WHERE r.game_id = g.id)), 1) AS avg_rounds')
            ->orderByDesc('total_games'));
    }

    /**
     * Nombre de parties par mois sur les $months derniers mois (mois vides inclus).
     */
    public function monthlyActivity(int $spaceId, int $months): array
    {
        $countsByMonth = Game::query()
            ->where('space_id', $spaceId)
            ->whereRaw('COALESCE(started_at, created_at) >= DATE_SUB(NOW(), INTERVAL ? MONTH)', [$months])
            ->groupByRaw("DATE_FORMAT(COALESCE(started_at, created_at), '%Y-%m')")
            ->selectRaw("DATE_FORMAT(COALESCE(started_at, created_at), '%Y-%m') AS month, COUNT(*) AS game_count")
            ->toBase()
            ->pluck('game_count', 'month');

        $monthLabels = [
            '01' => 'Jan', '02' => 'Fev', '03' => 'Mar', '04' => 'Avr',
            '05' => 'Mai', '06' => 'Jun', '07' => 'Jul', '08' => 'Aou',
            '09' => 'Sep', '10' => 'Oct', '11' => 'Nov', '12' => 'Dec',
        ];

        $series = [];
        $start = new \DateTimeImmutable('first day of -' . max($months - 1, 0) . ' month');
        for ($i = 0; $i < $months; $i++) {
            $dt = $start->modify('+' . $i . ' month');
            $key = $dt->format('Y-m');
            $series[] = [
                'month'      => $key,
                'label'      => ($monthLabels[$dt->format('m')] ?? $dt->format('m')) . ' ' . $dt->format('y'),
                'game_count' => (int) ($countsByMonth[$key] ?? 0),
            ];
        }

        return $series;
    }

    /**
     * Performances des joueurs sur les manches terminées de l'espace :
     * manches jouées, gagnées (meilleur score selon la win_condition, ex-aequo inclus) et taux.
     *
     * @return list<array{id: int, name: string, rounds_played: int, rounds_won: int, win_rate: float}>
     */
    public function roundPerformance(int $spaceId): array
    {
        $scores = RoundScore::query()
            ->from('round_scores as rs')
            ->join('rounds as r', 'r.id', '=', 'rs.round_id')
            ->join('games as g', 'g.id', '=', 'r.game_id')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.space_id', $spaceId)
            ->where('r.status', 'completed')
            ->select('rs.round_id', 'rs.player_id', 'rs.score', 'gt.win_condition')
            ->toBase()
            ->get()
            ->groupBy('round_id');

        $roundsPlayed = [];
        $roundsWon = [];

        foreach ($scores as $roundScores) {
            $values = $roundScores->map(fn ($s) => (float) $s->score);
            $winCondition = (string) $roundScores->first()->win_condition;
            $best = in_array($winCondition, ['ranking', 'lowest_score'], true) ? $values->min() : $values->max();

            foreach ($roundScores as $score) {
                $pid = (int) $score->player_id;
                $roundsPlayed[$pid] = ($roundsPlayed[$pid] ?? 0) + 1;
                if ((float) $score->score === $best) {
                    $roundsWon[$pid] = ($roundsWon[$pid] ?? 0) + 1;
                }
            }
        }

        $result = [];
        foreach (Player::query()->where('space_id', $spaceId)->select('id', 'name')->toBase()->get() as $player) {
            $pid = (int) $player->id;
            $played = $roundsPlayed[$pid] ?? 0;
            if ($played === 0) {
                continue;
            }

            $won = $roundsWon[$pid] ?? 0;
            $result[] = [
                'id'            => $pid,
                'name'          => $player->name,
                'rounds_played' => $played,
                'rounds_won'    => $won,
                'win_rate'      => round(($won * 100.0) / $played, 1),
            ];
        }

        return $result;
    }

    /**
     * Meilleurs joueurs : manches gagnées puis taux.
     */
    public function topPlayers(array $performance, int $limit): array
    {
        usort($performance, fn (array $a, array $b): int => [$b['rounds_won'], $b['win_rate']] <=> [$a['rounds_won'], $a['win_rate']]);

        return array_slice($performance, 0, $limit);
    }

    /**
     * Joueur ayant disputé le plus de manches (départage : taux, victoires, nom).
     */
    public function mostActivePlayer(array $performance): ?array
    {
        usort($performance, fn (array $a, array $b): int => [$b['rounds_played'], $b['win_rate'], $b['rounds_won'], $a['name']]
            <=> [$a['rounds_played'], $a['win_rate'], $a['rounds_won'], $b['name']]);

        return $performance[0] ?? null;
    }
}
