<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\Player;
use App\Models\Round;
use App\Models\RoundPause;
use App\Models\RoundScore;

/**
 * Classement et bilan d'une compétition (pages web et API).
 * Une manche est gagnée par le ou les joueurs au meilleur score selon la win_condition.
 */
class CompetitionStatistics
{
    /**
     * Manches terminées jouées et gagnées par joueur.
     *
     * @return array{played: array<int, int>, won: array<int, int>}
     */
    public function roundTallies(int $competitionId): array
    {
        $scores = RoundScore::query()
            ->from('round_scores as rs')
            ->join('rounds as r', 'r.id', '=', 'rs.round_id')
            ->join('games as g', 'g.id', '=', 'r.game_id')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.competition_id', $competitionId)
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

    /**
     * Classement des joueurs de l'espace ayant joué : manches gagnées puis taux.
     */
    public function rankings(int $competitionId, int $spaceId): array
    {
        ['played' => $played, 'won' => $won] = $this->roundTallies($competitionId);

        $result = [];
        foreach (Player::query()->where('space_id', $spaceId)->select('id', 'name')->toBase()->get() as $player) {
            $pid = (int) $player->id;
            if (!isset($played[$pid])) {
                continue;
            }
            $result[] = [
                'name'          => $player->name,
                'rounds_played' => $played[$pid],
                'rounds_won'    => $won[$pid] ?? 0,
                'win_rate'      => round(($won[$pid] ?? 0) * 100.0 / $played[$pid], 1),
            ];
        }

        usort($result, fn (array $a, array $b): int => [$b['rounds_won'], $b['win_rate']] <=> [$a['rounds_won'], $a['win_rate']]);

        return $result;
    }

    /**
     * Compteurs des parties : total, terminées, sessions et types de jeu utilisés.
     */
    public function gameStats(int $competitionId): array
    {
        $row = Game::query()
            ->where('competition_id', $competitionId)
            ->selectRaw('COUNT(*) AS total_games')
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_games")
            ->selectRaw('COUNT(DISTINCT session_id) AS sessions_used')
            ->selectRaw('COUNT(DISTINCT game_type_id) AS game_types_used')
            ->toBase()
            ->first();

        return [
            'total_games'     => (int) ($row->total_games ?? 0),
            'completed_games' => (int) ($row->completed_games ?? 0),
            'sessions_used'   => (int) ($row->sessions_used ?? 0),
            'game_types_used' => (int) ($row->game_types_used ?? 0),
        ];
    }

    /**
     * Nombre de manches terminées et temps de jeu cumulé (pauses déduites).
     */
    public function roundStats(int $competitionId): array
    {
        $pauses = RoundPause::query()
            ->groupBy('round_id')
            ->select('round_id')
            ->selectRaw(RoundPause::TOTAL_PAUSE . ' AS pause_seconds');

        $row = Round::query()
            ->from('rounds as r')
            ->join('games as g', 'g.id', '=', 'r.game_id')
            ->leftJoinSub($pauses, 'rp', 'rp.round_id', '=', 'r.id')
            ->where('g.competition_id', $competitionId)
            ->where('r.status', 'completed')
            ->selectRaw('COUNT(*) AS total_rounds')
            ->selectRaw('COALESCE(SUM(GREATEST(0, TIMESTAMPDIFF(SECOND, r.started_at, COALESCE(r.ended_at, NOW())) - COALESCE(rp.pause_seconds, 0))), 0) AS total_play_seconds')
            ->toBase()
            ->first();

        return [
            'total_rounds'       => (int) ($row->total_rounds ?? 0),
            'total_play_seconds' => (int) ($row->total_play_seconds ?? 0),
        ];
    }

    /**
     * Bilan d'une compétition clôturée.
     */
    public function summary(int $competitionId, array $rankings): array
    {
        $playerCount = count($rankings);
        $roundsPlayedTotal = array_sum(array_column($rankings, 'rounds_played'));
        $winsTotal = array_sum(array_column($rankings, 'rounds_won'));
        $winRateTotal = (float) array_sum(array_column($rankings, 'win_rate'));

        return $this->gameStats($competitionId) + $this->roundStats($competitionId) + [
            'player_count'              => $playerCount,
            'avg_rounds_per_player'     => $playerCount > 0 ? round($roundsPlayedTotal / $playerCount, 2) : 0.0,
            'avg_win_rate'              => $playerCount > 0 ? round($winRateTotal / $playerCount, 1) : 0.0,
            'avg_round_wins_per_player' => $playerCount > 0 ? round($winsTotal / $playerCount, 2) : 0.0,
        ];
    }
}
