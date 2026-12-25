<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Competition;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameType;
use App\Models\Model;
use App\Models\Space;
use Illuminate\Database\Eloquent\Builder;

/**
 * Historique et calendrier des parties et compétitions d'un compte (pages profil).
 */
class UserGameHistory
{
    /**
     * Espaces dont l'utilisateur est membre.
     *
     * @return list<array{id: int, name: string}>
     */
    public function spaces(int $userId): array
    {
        return Model::rows(Space::query()
            ->from('spaces as s')
            ->join('space_members as sm', 'sm.space_id', '=', 's.id')
            ->where('sm.user_id', $userId)
            ->orderBy('s.name')
            ->select('s.id', 's.name'));
    }

    /**
     * Types de jeux visibles par l'utilisateur (globaux ou de ses espaces), éventuellement pour un espace.
     */
    public function gameTypes(int $userId, ?int $spaceId): array
    {
        return Model::rows(GameType::query()
            ->from('game_types as gt')
            ->leftJoin('spaces as s', 's.id', '=', 'gt.space_id')
            ->leftJoin('space_members as sm', fn ($join) => $join->on('sm.space_id', '=', 's.id')->where('sm.user_id', '=', $userId))
            ->where(fn (Builder $q) => $q->whereNotNull('sm.user_id')->orWhere('gt.is_global', 1))
            ->when($spaceId !== null, fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('gt.space_id', $spaceId)->orWhere('gt.is_global', 1)))
            ->orderByDesc('gt.is_global')
            ->orderBy('s.name')
            ->orderBy('gt.name')
            ->select('gt.id', 'gt.name', 'gt.space_id')
            ->selectRaw("COALESCE(s.name, 'Global') AS space_name"));
    }

    /**
     * Historique paginé des parties jouées par l'utilisateur.
     *
     * @param array{space_id: ?int, status: string, game_type_id: ?int, period: string, from: string, to: string} $filters
     */
    public function history(int $userId, array $filters, int $page, int $perPage): array
    {
        $filtered = $this->myGames($userId)
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->when($filters['space_id'] !== null, fn (Builder $q) => $q->where('g.space_id', $filters['space_id']))
            ->when(!empty($filters['status']), fn (Builder $q) => $q->where('g.status', $filters['status']))
            ->when($filters['game_type_id'] !== null, fn (Builder $q) => $q->where('g.game_type_id', $filters['game_type_id']));
        $this->applyPeriod($filtered, $filters);

        $total = (clone $filtered)->distinct()->count('g.id');

        $winners = GamePlayer::query()
            ->from('game_players as gpw')
            ->join('players as pw', 'pw.id', '=', 'gpw.player_id')
            ->whereColumn('gpw.game_id', 'g.id')
            ->where('gpw.is_winner', 1)
            ->selectRaw("GROUP_CONCAT(pw.name SEPARATOR ', ')");

        $rows = Model::rows($filtered
            ->leftJoin('users as u', 'u.id', '=', 'g.created_by')
            ->select(
                'g.id', 'g.space_id', 'g.status', 'g.created_at', 'g.started_at', 'g.ended_at',
                's.name as space_name', 'gt.name as game_type_name', 'u.username as creator_name',
                'gp_me.total_score as my_total_score', 'gp_me.rank as my_rank', 'gp_me.is_winner as my_is_winner',
                'p_me.name as my_player_name',
            )
            ->selectSub($this->playerCount(), 'player_count')
            ->selectSub($winners, 'winner_names')
            ->groupBy('g.id')
            ->orderByRaw('COALESCE(g.started_at, g.created_at) DESC')
            ->orderByDesc('g.id')
            ->forPage(max(1, $page), $perPage));

        return [
            'data'     => $rows,
            'total'    => $total,
            'page'     => $page,
            'perPage'  => $perPage,
            'lastPage' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Parties à afficher dans le calendrier (FullCalendar).
     */
    public function calendarGames(int $userId, ?int $spaceId, string $status, ?int $gameTypeId, ?string $dateStart, ?string $dateEnd): array
    {
        return Model::rows($this->myGames($userId)
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->when($spaceId !== null, fn (Builder $q) => $q->where('g.space_id', $spaceId))
            ->when($status !== '', fn (Builder $q) => $q->where('g.status', $status))
            ->when($gameTypeId !== null, fn (Builder $q) => $q->where('g.game_type_id', $gameTypeId))
            ->when($dateStart !== null, fn (Builder $q) => $q->whereRaw('COALESCE(g.started_at, g.created_at) >= ?', [$dateStart]))
            ->when($dateEnd !== null, fn (Builder $q) => $q->whereRaw('COALESCE(g.started_at, g.created_at) <= ?', [$dateEnd]))
            ->select(
                'g.id', 'g.space_id', 'g.status', 'g.started_at', 'g.ended_at', 'g.created_at',
                's.name as space_name', 'gt.name as game_type_name',
                'gp_me.is_winner as my_is_winner', 'gp_me.rank as my_rank',
            )
            ->selectSub($this->playerCount(), 'player_count')
            ->groupBy('g.id')
            ->orderByRaw('COALESCE(g.started_at, g.created_at) ASC')
            ->limit(1000));
    }

    /**
     * Compétitions où l'utilisateur a joué ou arbitré, avec ses rôles (as_player, as_referee).
     */
    public function calendarCompetitions(int $userId, ?int $spaceId, ?string $dateStart, ?string $dateEnd): array
    {
        return Model::rows(Competition::query()
            ->from('competitions as c')
            ->join('spaces as s', 's.id', '=', 'c.space_id')
            ->join('space_members as sm', fn ($join) => $join->on('sm.space_id', '=', 'c.space_id')->where('sm.user_id', '=', $userId))
            ->leftJoin('games as g_cp', 'g_cp.competition_id', '=', 'c.id')
            ->leftJoin('game_players as gp_me', 'gp_me.game_id', '=', 'g_cp.id')
            ->leftJoin('players as p_me', fn ($join) => $join->on('p_me.id', '=', 'gp_me.player_id')->where('p_me.user_id', '=', $userId))
            ->leftJoin('competition_sessions as cs', fn ($join) => $join->on('cs.competition_id', '=', 'c.id')->where('cs.referee_user_id', '=', $userId))
            ->when($spaceId !== null, fn (Builder $q) => $q->where('c.space_id', $spaceId))
            ->when($dateStart !== null, fn (Builder $q) => $q->where('c.ends_at', '>=', $dateStart))
            ->when($dateEnd !== null, fn (Builder $q) => $q->where('c.starts_at', '<=', $dateEnd))
            ->where(fn (Builder $q) => $q->whereNotNull('p_me.id')->orWhereNotNull('cs.id'))
            ->select('c.id', 'c.space_id', 'c.name', 'c.status', 'c.starts_at', 'c.ends_at', 's.name as space_name')
            ->selectRaw('MAX(CASE WHEN p_me.id IS NOT NULL THEN 1 ELSE 0 END) AS as_player')
            ->selectRaw('MAX(CASE WHEN cs.id IS NOT NULL THEN 1 ELSE 0 END) AS as_referee')
            ->groupBy('c.id')
            ->orderBy('c.starts_at')
            ->limit(1000));
    }

    /**
     * Parties de l'utilisateur dans ses espaces : alias g, s, sm, gp_me (sa participation), p_me (son joueur).
     */
    private function myGames(int $userId): Builder
    {
        return Game::query()
            ->from('games as g')
            ->join('spaces as s', 's.id', '=', 'g.space_id')
            ->join('space_members as sm', fn ($join) => $join->on('sm.space_id', '=', 's.id')->where('sm.user_id', '=', $userId))
            ->join('game_players as gp_me', 'gp_me.game_id', '=', 'g.id')
            ->join('players as p_me', fn ($join) => $join->on('p_me.id', '=', 'gp_me.player_id')->where('p_me.user_id', '=', $userId));
    }

    private function playerCount(): Builder
    {
        return GamePlayer::query()->selectRaw('COUNT(*)')->whereColumn('game_players.game_id', 'g.id');
    }

    /**
     * Filtre temporel de l'historique : 7d, 30d, 90d, 365d, custom (from/to) ou all.
     */
    private function applyPeriod(Builder $query, array $filters): void
    {
        $period = $filters['period'] ?? '30d';

        if ($period === 'custom') {
            if (!empty($filters['from'])) {
                $query->whereRaw('DATE(COALESCE(g.started_at, g.created_at)) >= ?', [$filters['from']]);
            }
            if (!empty($filters['to'])) {
                $query->whereRaw('DATE(COALESCE(g.started_at, g.created_at)) <= ?', [$filters['to']]);
            }
            return;
        }

        $days = ['7d' => 7, '30d' => 30, '90d' => 90, '365d' => 365][$period] ?? null;
        if ($days !== null) {
            $query->whereRaw('COALESCE(g.started_at, g.created_at) >= ?', [date('Y-m-d H:i:s', strtotime('-' . $days . ' days'))]);
        }
    }
}
