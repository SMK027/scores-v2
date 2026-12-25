<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LeaderboardConfig;
use App\Models\Space;
use App\Models\SpaceMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Classement global des comptes par taux de victoire (pages web et API).
 */
class GlobalLeaderboard
{
    public const PERIODS = ['7d', '30d', '3m', '6m', '1y', 'custom', 'all'];

    public function __construct(private readonly WinRateCalculator $winRates = new WinRateCalculator())
    {
    }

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
     * @return list<array{user_id: int, username: string, avatar: ?string, rounds_played: int, rounds_won: int, win_rate: float, rank: int}>
     */
    public function rows(?string $dateFrom, ?string $dateTo): array
    {
        $criteria = $this->criteria();
        $rows = [];

        foreach ($this->eligibleUsers() as $user) {
            $stats = $this->winRates->forUser((int) $user->id, true, $dateFrom, $dateTo);
            if ($stats === null
                || $stats['rounds_played'] < $criteria['min_rounds_played']
                || $stats['spaces_played'] < $criteria['min_spaces_played']) {
                continue;
            }

            $rows[] = [
                'user_id'       => (int) $user->id,
                'username'      => (string) $user->username,
                'avatar'        => $user->avatar ?? null,
                'rounds_played' => $stats['rounds_played'],
                'rounds_won'    => $stats['rounds_won'],
                'win_rate'      => $stats['win_rate'],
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
     * Comptes actifs liés à au moins un espace (membre ou propriétaire).
     */
    private function eligibleUsers(): iterable
    {
        return User::query()
            ->from('users as u')
            ->where('u.account_status', 'active')
            ->where('u.is_anonymized', 0)
            ->where(fn (Builder $q) => $q
                ->whereExists(SpaceMember::query()->selectRaw('1')->whereColumn('space_members.user_id', 'u.id')->toBase())
                ->orWhereExists(Space::query()->selectRaw('1')->whereColumn('spaces.created_by', 'u.id')->toBase()))
            ->select('u.id', 'u.username', 'u.avatar')
            ->toBase()
            ->get();
    }
}
