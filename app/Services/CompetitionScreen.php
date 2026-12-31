<?php

declare(strict_types=1);

namespace App\Services;

use App\Realtime\Realtime;
use Illuminate\Support\Facades\DB;

/**
 * Écran géant d'une compétition : page publique en lecture seule ouverte par un lien secret
 * révocable, mise à jour par un signal temps réel (canal public screen.{jeton}) ou, à défaut,
 * par polling.
 */
class CompetitionScreen
{
    public static function newToken(): string
    {
        return bin2hex(random_bytes(20));
    }

    /** Une partie de compétition a changé : prévenir les écrans ouverts. */
    public static function touchGame(int $gameId): void
    {
        // Plusieurs signaux d'une même requête sont regroupés par Realtime (un envoi par canal).
        if (!Realtime::enabled()) {
            return;
        }
        $token = DB::table('games as g')
            ->join('competitions as c', 'c.id', '=', 'g.competition_id')
            ->where('g.id', $gameId)
            ->value('c.screen_token');
        if (is_string($token) && $token !== '') {
            Realtime::screen($token);
        }
    }

    /** @return array<string, mixed>|null */
    public static function findByToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $token)) {
            return null;
        }
        $row = DB::table('competitions as c')
            ->join('spaces as s', 's.id', '=', 'c.space_id')
            ->where('c.screen_token', $token)
            ->select('c.id', 'c.space_id', 'c.name', 'c.status', 'c.starts_at', 'c.ends_at', 's.name as space_name')
            ->first();

        return $row === null ? null : (array) $row;
    }

    /**
     * État affiché : classement, parties en cours (totaux courants), derniers résultats.
     *
     * @param array<string, mixed> $competition
     * @return array<string, mixed>
     */
    public function data(array $competition): array
    {
        $competitionId = (int) $competition['id'];
        $rankings = (new CompetitionStatistics())->rankings($competitionId, (int) $competition['space_id']);

        $live = DB::table('games as g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.competition_id', $competitionId)
            ->whereIn('g.status', ['in_progress', 'paused', 'pending'])
            ->orderBy('g.started_at')
            ->limit(6)
            ->get(['g.id', 'g.status', 'gt.name as game_type', 'gt.win_condition']);
        $finished = DB::table('games as g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.competition_id', $competitionId)
            ->where('g.status', 'completed')
            ->orderByDesc('g.ended_at')->orderByDesc('g.id')
            ->limit(3)
            ->get(['g.id', 'g.ended_at', 'gt.name as game_type']);

        $gameIds = array_merge($live->pluck('id')->all(), $finished->pluck('id')->all());
        $players = $gameIds === [] ? collect() : DB::table('game_players as gp')
            ->join('players as p', 'p.id', '=', 'gp.player_id')
            ->whereIn('gp.game_id', $gameIds)
            ->orderBy('gp.rank')->orderBy('p.name')
            ->get(['gp.game_id', 'p.name', 'gp.total_score', 'gp.rank', 'gp.is_winner'])
            ->groupBy('game_id');
        $rounds = $live->isEmpty() ? collect() : DB::table('rounds')->whereIn('game_id', $live->pluck('id')->all())
            ->groupBy('game_id')->selectRaw('game_id, COUNT(*) AS n')->pluck('n', 'game_id');

        $format = static fn ($v): string => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
        $people = static fn (int $gameId) => ($players[$gameId] ?? collect())->map(static fn ($p) => [
            'name' => (string) $p->name, 'score' => $format($p->total_score), 'winner' => (int) $p->is_winner === 1,
        ])->values()->all();

        return [
            'competition' => [
                'name' => (string) $competition['name'], 'space' => (string) $competition['space_name'],
                'status' => (string) $competition['status'],
            ],
            'rankings' => array_slice(array_map(static fn (array $r, int $i): array => $r + ['position' => $i + 1], $rankings, array_keys($rankings)), 0, 15),
            'live' => $live->map(static fn ($g) => [
                'id' => (int) $g->id, 'game_type' => (string) $g->game_type, 'status' => (string) $g->status,
                'round' => (int) ($rounds[$g->id] ?? 0), 'players' => $people((int) $g->id),
            ])->values()->all(),
            'finished' => $finished->map(static fn ($g) => [
                'id' => (int) $g->id, 'game_type' => (string) $g->game_type, 'ended_at' => $g->ended_at,
                'players' => $people((int) $g->id),
            ])->values()->all(),
            'updated_at' => now()->format('H:i:s'),
        ];
    }
}
