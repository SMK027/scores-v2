<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LeaderboardConfig;
use Illuminate\Support\Facades\DB;

/**
 * Classement global des comptes par taux de victoire (pages web et API).
 */
class GlobalLeaderboard
{
    public const PERIODS = ['7d', '30d', '3m', '6m', '1y', 'custom', 'all'];

    /**
     * Bornes de la période demandée (heure de Paris).
     *
     * @return array{period: string, date_from: ?string, date_to: ?string, custom_from: string, custom_to: string}
     */
    public function resolvePeriod(string $period, string $rawFrom = '', string $rawTo = ''): array
    {
        if (!in_array($period, self::PERIODS, true)) {
            $period = 'all';
        }

        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
        $range = ['period' => $period, 'date_from' => null, 'date_to' => null, 'custom_from' => '', 'custom_to' => ''];

        if ($period === 'custom') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawFrom)) {
                $range['date_from'] = $rawFrom . ' 00:00:00';
                $range['custom_from'] = $rawFrom;
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTo)) {
                $range['date_to'] = $rawTo . ' 23:59:59';
                $range['custom_to'] = $rawTo;
            }
        } elseif ($period !== 'all') {
            $range['date_from'] = $now->modify(match ($period) {
                '7d'  => '-7 days',
                '30d' => '-30 days',
                '3m'  => '-3 months',
                '6m'  => '-6 months',
                '1y'  => '-1 year',
            })->format('Y-m-d H:i:s');
            $range['date_to'] = $now->format('Y-m-d H:i:s');
        }

        return $range;
    }

    /**
     * Critères d'éligibilité configurés par l'administration.
     *
     * @return array{min_rounds_played: int, min_spaces_played: int}
     */
    public function criteria(): array
    {
        $config = (new LeaderboardConfig())->getConfig();

        return [
            'min_rounds_played' => max(1, (int) ($config['min_rounds_played'] ?? 5)),
            'min_spaces_played' => max(1, (int) ($config['min_spaces_played'] ?? 2)),
        ];
    }

    /**
     * Classement de la période résolue par resolvePeriod(), mis en cache (voir StatsCache).
     * Les périodes glissantes sont mises en cache sous leur nom : leur borne « maintenant »
     * peut avoir jusqu'à StatsCache::TTL de retard.
     *
     * @param array{period: string, date_from: ?string, date_to: ?string, custom_from: string, custom_to: string} $range
     * @return list<array{user_id: int, username: string, avatar: ?string, rounds_played: int, rounds_won: int, win_rate: float, rank: int}>
     */
    public function cachedRows(array $range): array
    {
        $key = 'leaderboard:' . $range['period'] . ':' . $range['custom_from'] . ':' . $range['custom_to'];

        return StatsCache::remember($key, fn () => $this->rows($range['date_from'], $range['date_to']));
    }

    /**
     * Lignes du classement triées (taux, manches gagnées, manches jouées, nom), avec leur rang.
     *
     * Même résultat que WinRateCalculator::forUser(…, includeOwnedSpaces: true) appliqué à chaque
     * compte actif, mais calculé en une requête sur les agrégats player_day_stats. Seul le premier
     * jour d'une période glissante (borne avec une heure) est relu dans les manches elles-mêmes.
     *
     * @return list<array{user_id: int, username: string, avatar: ?string, rounds_played: int, rounds_won: int, win_rate: float, rank: int}>
     */
    public function rows(?string $dateFrom, ?string $dateTo): array
    {
        PlayerStats::flush();
        $criteria = $this->criteria();
        [$perSpaceSql, $bindings] = $this->perSpaceSql($dateFrom, $dateTo);

        $stats = DB::select(<<<SQL
            SELECT p.user_id, u.username, u.avatar,
                   SUM(x.played) AS rounds_played, SUM(x.won) AS rounds_won, COUNT(*) AS spaces_played
            FROM ({$perSpaceSql}) x
            JOIN players p ON p.id = x.player_id AND p.user_id IS NOT NULL
            JOIN spaces s ON s.id = x.space_id
            JOIN users u ON u.id = p.user_id AND u.account_status = 'active' AND u.is_anonymized = 0
            WHERE EXISTS (SELECT 1 FROM space_members sm WHERE sm.space_id = x.space_id AND sm.user_id = p.user_id)
               OR s.created_by = p.user_id
            GROUP BY p.user_id, u.username, u.avatar
            SQL, $bindings);

        $rows = [];
        foreach ($stats as $stat) {
            $played = (int) $stat->rounds_played;
            if ($played < $criteria['min_rounds_played'] || (int) $stat->spaces_played < $criteria['min_spaces_played']) {
                continue;
            }
            $rows[] = [
                'user_id'       => (int) $stat->user_id,
                'username'      => (string) $stat->username,
                'avatar'        => $stat->avatar ?? null,
                'rounds_played' => $played,
                'rounds_won'    => (int) $stat->rounds_won,
                'win_rate'      => round((int) $stat->rounds_won * 100.0 / $played, 2),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$b['win_rate'], $b['rounds_won'], $b['rounds_played'], $a['username']]
            <=> [$a['win_rate'], $a['rounds_won'], $a['rounds_played'], $b['username']]);

        $rank = 0;
        $lastKey = null;
        foreach ($rows as $index => &$row) {
            $key = $row['win_rate'] . ':' . $row['rounds_won'] . ':' . $row['rounds_played'];
            if ($key !== $lastKey) {
                $rank = $index + 1;
                $lastKey = $key;
            }
            $row['rank'] = $rank;
        }
        unset($row);

        return $rows;
    }

    /**
     * Manches jouées / gagnées par (espace, joueur) sur la période.
     *
     * @return array{0: string, 1: list<string>}
     */
    private function perSpaceSql(?string $dateFrom, ?string $dateTo): array
    {
        $where = [];
        $bindings = [];
        $partialFrom = null;

        if ($dateFrom !== null) {
            $fromDay = substr($dateFrom, 0, 10);
            if (substr($dateFrom, 11) !== '' && substr($dateFrom, 11) !== '00:00:00') {
                // Premier jour entamé : relu dans les manches, les agrégats partent du lendemain.
                $partialFrom = $dateFrom;
                $where[] = 'a.day > ?';
            } else {
                $where[] = 'a.day >= ?';
            }
            $bindings[] = $fromDay;
        }
        if ($dateTo !== null) {
            $where[] = 'a.day <= ?';
            $bindings[] = substr($dateTo, 0, 10);
        }
        $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $noDate = PlayerStats::NO_DATE;
        if ($dateFrom !== null || $dateTo !== null) {
            // Les manches sans date de fin ne comptent que pour « tout ».
            $whereSql .= ($whereSql === '' ? 'WHERE ' : ' AND ') . "a.day <> '{$noDate}'";
        }

        $sql = "SELECT a.space_id, a.player_id, a.played, a.won FROM player_day_stats a {$whereSql}";

        if ($partialFrom !== null) {
            $sql .= <<<SQL

                UNION ALL
                SELECT b.space_id, rs.player_id, COUNT(*) AS played, SUM(rs.score = b.best_score) AS won
                FROM (
                    SELECT g.space_id, r.id AS round_id,
                           CASE WHEN MAX(gt.win_condition) IN ('ranking', 'lowest_score') THEN MIN(rs2.score) ELSE MAX(rs2.score) END AS best_score
                    -- STRAIGHT_JOIN : partir des manches du jour (index ended_at), sinon MariaDB
                    -- parcourt toutes les parties par type de jeu (0,9 s au lieu de 0,05 s).
                    FROM rounds r
                    STRAIGHT_JOIN games g ON g.id = r.game_id
                    STRAIGHT_JOIN game_types gt ON gt.id = g.game_type_id
                    STRAIGHT_JOIN round_scores rs2 ON rs2.round_id = r.id
                    WHERE r.status = 'completed' AND r.ended_at >= ? AND r.ended_at < ? + INTERVAL 1 DAY
                    GROUP BY r.id
                ) b
                JOIN round_scores rs ON rs.round_id = b.round_id
                GROUP BY b.space_id, rs.player_id
                SQL;
            $bindings[] = $partialFrom;
            $bindings[] = substr($partialFrom, 0, 10) . ' 00:00:00';
        }

        return [
            "SELECT space_id, player_id, SUM(played) AS played, SUM(won) AS won FROM ({$sql}) u GROUP BY space_id, player_id",
            $bindings,
        ];
    }
}
