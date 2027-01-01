<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Competition;
use App\Models\Game;
use App\Models\GameType;
use App\Models\Player;
use App\Models\Space;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recherche globale : données de tous les espaces dont l'utilisateur est membre, et comptes
 * utilisateurs pour le personnel global. Partagée par la palette Ctrl+K et l'API mobile.
 *
 * Chaque résultat : { label, hint, url, target: { type, space_id, id } } ; target sert à l'appli
 * mobile pour ouvrir l'écran correspondant.
 */
class GlobalSearch
{
    private const PER_GROUP = 6;
    public const MAX_QUERY = 100;

    /** @return array{query: string, groups: list<array{key: string, label: string, items: list<array<string, mixed>>}>} */
    public function search(int $userId, string $q, bool $includeUsers): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2 || mb_strlen($q) > self::MAX_QUERY) {
            return ['query' => $q, 'groups' => []];
        }

        $like = '%' . addcslashes($q, '\\%_') . '%';
        $prefix = addcslashes($q, '\\%_') . '%';
        $spaceIds = $this->memberSpaceIds($userId);

        $groups = [];
        if ($spaceIds) {
            $groups[] = ['key' => 'spaces', 'label' => 'Espaces', 'items' => $this->spaces($spaceIds, $like, $prefix)];
            $groups[] = ['key' => 'players', 'label' => 'Joueurs', 'items' => $this->players($spaceIds, $like, $prefix, $q)];
            $groups[] = ['key' => 'game_types', 'label' => 'Types de jeu', 'items' => $this->gameTypes($spaceIds, $like, $prefix)];
            $groups[] = ['key' => 'competitions', 'label' => 'Compétitions', 'items' => $this->competitions($spaceIds, $like, $prefix)];
            $groups[] = ['key' => 'games', 'label' => 'Parties', 'items' => $this->games($spaceIds, $like, $q)];
        }
        if ($includeUsers) {
            $groups[] = ['key' => 'users', 'label' => 'Utilisateurs', 'items' => $this->users($like, $prefix)];
        }

        return [
            'query'  => $q,
            'groups' => array_values(array_filter($groups, fn (array $g) => $g['items'] !== [])),
        ];
    }

    /** @return list<int> */
    private function memberSpaceIds(int $userId): array
    {
        return array_map('intval', Space::query()
            ->from('space_members as sm')
            ->where('sm.user_id', $userId)
            ->pluck('sm.space_id')
            ->all());
    }

    /** Nom commençant par la saisie d'abord, puis ordre alphabétique. */
    private function ranked(Builder $query, string $column, string $prefix): Builder
    {
        return $query->orderByRaw("CASE WHEN {$column} LIKE ? THEN 0 ELSE 1 END", [$prefix])->orderBy($column);
    }

    /** @param list<int> $spaceIds */
    private function spaces(array $spaceIds, string $like, string $prefix): array
    {
        $rows = $this->ranked(Space::query()
            ->whereIn('id', $spaceIds)
            ->where('name', 'like', $like)
            ->select('id', 'name', 'description'), 'name', $prefix)
            ->limit(self::PER_GROUP)->get();

        return $rows->map(fn ($s) => [
            'label' => (string) $s->name,
            'hint'  => mb_strimwidth((string) ($s->description ?? ''), 0, 60, '…'),
            'url'   => "/spaces/{$s->id}",
            'target' => ['type' => 'space', 'space_id' => (int) $s->id, 'id' => (int) $s->id],
        ])->all();
    }

    /** @param list<int> $spaceIds */
    private function players(array $spaceIds, string $like, string $prefix, string $q): array
    {
        $rows = $this->ranked(Player::query()
            ->from('players as p')
            ->join('spaces as s', 's.id', '=', 'p.space_id')
            ->whereIn('p.space_id', $spaceIds)
            ->whereNull('p.deleted_at')
            ->where('p.name', 'like', $like)
            ->select('p.id', 'p.name', 'p.space_id', 's.name as space_name'), 'p.name', $prefix)
            ->limit(self::PER_GROUP)->toBase()->get();

        return $rows->map(fn ($p) => [
            'label' => (string) $p->name,
            'hint'  => (string) $p->space_name,
            'url'   => "/spaces/{$p->space_id}/players?" . http_build_query(['q' => $p->name]),
            'target' => ['type' => 'player', 'space_id' => (int) $p->space_id, 'id' => (int) $p->id],
        ])->all();
    }

    /** @param list<int> $spaceIds */
    private function gameTypes(array $spaceIds, string $like, string $prefix): array
    {
        // Types propres aux espaces de l'utilisateur ; les types globaux sont proposés une seule fois.
        $rows = $this->ranked(GameType::query()
            ->from('game_types as gt')
            ->leftJoin('spaces as s', 's.id', '=', 'gt.space_id')
            ->where(fn ($w) => $w->whereIn('gt.space_id', $spaceIds)->orWhere('gt.is_global', 1))
            ->where('gt.name', 'like', $like)
            ->select('gt.id', 'gt.name', 'gt.space_id', 'gt.is_global', 'gt.win_condition', 's.name as space_name'), 'gt.name', $prefix)
            ->limit(self::PER_GROUP)->toBase()->get();

        $firstSpace = $spaceIds[0];

        return $rows->map(fn ($t) => [
            'label' => (string) $t->name,
            'hint'  => ((int) $t->is_global === 1 ? 'Type global' : (string) $t->space_name) . ' · ' . win_condition_label((string) $t->win_condition),
            'url'   => '/spaces/' . ((int) $t->is_global === 1 ? $firstSpace : (int) $t->space_id) . '/game-types',
            'target' => ['type' => 'game_type', 'space_id' => (int) $t->is_global === 1 ? (int) $firstSpace : (int) $t->space_id, 'id' => (int) $t->id],
        ])->all();
    }

    /** @param list<int> $spaceIds */
    private function competitions(array $spaceIds, string $like, string $prefix): array
    {
        $rows = $this->ranked(Competition::query()
            ->from('competitions as c')
            ->join('spaces as s', 's.id', '=', 'c.space_id')
            ->whereIn('c.space_id', $spaceIds)
            ->where('c.name', 'like', $like)
            ->select('c.id', 'c.name', 'c.space_id', 'c.starts_at', 's.name as space_name'), 'c.name', $prefix)
            ->limit(self::PER_GROUP)->toBase()->get();

        return $rows->map(fn ($c) => [
            'label' => (string) $c->name,
            'hint'  => trim($c->space_name . ($c->starts_at ? ' · ' . format_date((string) $c->starts_at, 'd/m/Y') : '')),
            'url'   => "/spaces/{$c->space_id}/competitions/{$c->id}",
            'target' => ['type' => 'competition', 'space_id' => (int) $c->space_id, 'id' => (int) $c->id],
        ])->all();
    }

    /**
     * Parties : par numéro (« #45 » ou « 45 »), type de jeu, notes ou nom d'un participant.
     *
     * @param list<int> $spaceIds
     */
    private function games(array $spaceIds, string $like, string $q): array
    {
        $number = preg_match('/^#?(\d+)$/', $q, $m) ? (int) $m[1] : null;

        $rows = Game::query()
            ->from('games as g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->join('spaces as s', 's.id', '=', 'g.space_id')
            ->whereIn('g.space_id', $spaceIds)
            ->where(function ($w) use ($like, $number) {
                $w->where('gt.name', 'like', $like)
                    ->orWhere('g.notes', 'like', $like)
                    ->orWhereExists(fn ($e) => $e->selectRaw('1')
                        ->from('game_players as gp')
                        ->join('players as p', 'p.id', '=', 'gp.player_id')
                        ->whereColumn('gp.game_id', 'g.id')
                        ->where('p.name', 'like', $like));
                if ($number !== null) {
                    $w->orWhere('g.id', $number);
                }
            })
            ->when($number !== null, fn ($b) => $b->orderByRaw('CASE WHEN g.id = ? THEN 0 ELSE 1 END', [$number]))
            ->orderByRaw('COALESCE(g.started_at, g.created_at) DESC')
            ->select('g.id', 'g.space_id', 'g.status', 'g.started_at', 'g.created_at', 'gt.name as type_name', 's.name as space_name')
            ->limit(self::PER_GROUP)->toBase()->get();

        return $rows->map(fn ($g) => [
            'label' => $g->type_name . ' #' . $g->id,
            'hint'  => $g->space_name . ' · ' . format_date((string) ($g->started_at ?: $g->created_at), 'd/m/Y') . ' · ' . game_status_label((string) $g->status),
            'url'   => "/spaces/{$g->space_id}/games/{$g->id}",
            'target' => ['type' => 'game', 'space_id' => (int) $g->space_id, 'id' => (int) $g->id],
        ])->all();
    }

    private function users(string $like, string $prefix): array
    {
        $rows = $this->ranked(User::query()
            ->where(fn ($w) => $w->where('username', 'like', $like)->orWhere('email', 'like', $like))
            ->select('id', 'username', 'email', 'global_role'), 'username', $prefix)
            ->limit(self::PER_GROUP)->get();

        return $rows->map(fn (User $u) => [
            'label' => (string) $u->username,
            'hint'  => $u->email . ($u->global_role !== 'user' ? ' · ' . global_role_label((string) $u->global_role) : ''),
            'url'   => '/admin/users?' . http_build_query(['username' => $u->username]),
            'target' => ['type' => 'user', 'space_id' => null, 'id' => (int) $u->id],
        ])->all();
    }
}
