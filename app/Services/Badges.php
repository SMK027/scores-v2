<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Badges d'un compte, calculés sur ses joueurs des espaces dont il est membre (ou propriétaire),
 * comme le taux de victoire global. Chaque badge a quatre paliers.
 */
class Badges
{
    public const TIERS = ['bronze' => 'Bronze', 'silver' => 'Argent', 'gold' => 'Or', 'platinum' => 'Platine'];

    /**
     * Définitions : clé => [libellé, description (avec %d), icône Bootstrap Icons, seuils des 4 paliers].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: array{int, int, int, int}}>
     */
    public const DEFINITIONS = [
        'games'   => ['Habitué', '%d parties terminées', 'controller', [10, 50, 200, 1000]],
        'wins'    => ['Vainqueur', '%d parties gagnées', 'trophy', [5, 25, 100, 500]],
        'rounds'  => ['Régulier', '%d manches gagnées', 'bullseye', [10, 100, 1000, 5000]],
        'streak'  => ['Inarrêtable', '%d victoires d\'affilée', 'fire', [3, 5, 10, 20]],
        'types'   => ['Touche-à-tout', '%d types de jeu différents', 'grid-3x3-gap', [3, 5, 10, 15]],
        'months'  => ['Fidèle', 'Actif sur %d mois différents', 'calendar-check', [3, 6, 12, 24]],
    ];

    /**
     * @return array{metrics: array<string, int>, badges: list<array{key: string, label: string, icon: string, tier: ?string, tier_label: ?string, value: int, description: string, next: ?int}>}
     */
    public function forUser(int $userId): array
    {
        $playerIds = DB::table('players as p')
            ->join('spaces as s', 's.id', '=', 'p.space_id')
            ->where('p.user_id', $userId)
            ->where(fn ($q) => $q
                ->whereExists(DB::table('space_members as sm')->selectRaw('1')->whereColumn('sm.space_id', 'p.space_id')->where('sm.user_id', $userId))
                ->orWhere('s.created_by', $userId))
            ->pluck('p.id')->map(fn ($id) => (int) $id)->all();

        return $this->forPlayers($playerIds);
    }

    /**
     * @param list<int> $playerIds
     * @return array{metrics: array<string, int>, badges: list<array{key: string, label: string, icon: string, tier: ?string, tier_label: ?string, value: int, description: string, next: ?int}>}
     */
    public function forPlayers(array $playerIds): array
    {
        $metrics = array_fill_keys(array_keys(self::DEFINITIONS), 0);

        if ($playerIds !== []) {
            $agg = DB::table('game_players as gp')
                ->join('games as g', 'g.id', '=', 'gp.game_id')
                ->whereIn('gp.player_id', $playerIds)->where('g.status', 'completed')
                ->selectRaw("COUNT(*) AS games, COALESCE(SUM(gp.is_winner = 1), 0) AS wins, COUNT(DISTINCT g.game_type_id) AS types,
                             COUNT(DISTINCT DATE_FORMAT(COALESCE(g.ended_at, g.created_at), '%Y-%m')) AS months")
                ->first();
            $metrics['games'] = (int) ($agg->games ?? 0);
            $metrics['wins'] = (int) ($agg->wins ?? 0);
            $metrics['types'] = (int) ($agg->types ?? 0);
            $metrics['months'] = (int) ($agg->months ?? 0);

            PlayerStats::flush();
            $metrics['rounds'] = (int) DB::table('player_day_stats')->whereIn('player_id', $playerIds)->sum('won');

            // Série de victoires sur toutes les parties du compte, dans l'ordre chronologique.
            $current = 0;
            $wins = DB::table('game_players as gp')
                ->join('games as g', 'g.id', '=', 'gp.game_id')
                ->whereIn('gp.player_id', $playerIds)->where('g.status', 'completed')
                ->orderByRaw('COALESCE(g.ended_at, g.created_at)')->orderBy('g.id')
                ->pluck('gp.is_winner');
            foreach ($wins as $won) {
                $current = (int) $won === 1 ? $current + 1 : 0;
                $metrics['streak'] = max($metrics['streak'], $current);
            }
        }

        $badges = [];
        $tierKeys = array_keys(self::TIERS);
        foreach (self::DEFINITIONS as $key => [$label, $description, $icon, $thresholds]) {
            $value = $metrics[$key];
            $reached = null;
            $next = null;
            foreach ($thresholds as $i => $threshold) {
                if ($value >= $threshold) {
                    $reached = $i;
                } elseif ($next === null) {
                    $next = $threshold;
                }
            }
            $badges[] = [
                'key'         => $key,
                'label'       => $label,
                'icon'        => $icon,
                'tier'        => $reached !== null ? $tierKeys[$reached] : null,
                'tier_label'  => $reached !== null ? self::TIERS[$tierKeys[$reached]] : null,
                'value'       => $value,
                'description' => sprintf($description, $reached !== null ? $thresholds[$reached] : $thresholds[0]),
                'next'        => $next,
            ];
        }

        return ['metrics' => $metrics, 'badges' => $badges];
    }
}
