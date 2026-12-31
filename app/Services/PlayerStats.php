<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Agrégats player_day_stats : manches terminées jouées / gagnées par joueur, espace et jour.
 *
 * Même règle que RoundTally : le gagnant d'une manche est celui qui a le meilleur score selon
 * la win_condition du type de jeu, tous les ex-aequo gagnent.
 *
 * Les écritures (manches, scores, parties, types de jeu, import) signalent ce qu'elles touchent
 * via mark*() ; les couples (espace, jour) concernés sont résolus avant l'écriture (une manche
 * supprimée garde ainsi son jour) puis recalculés en fin de requête ou de commande, une fois
 * l'écriture faite. Recalculer un jour d'un espace ne relit que les manches de ce jour.
 * La reconstruction nocturne (scores:rebuild-player-stats) rattrape tout chemin oublié.
 */
class PlayerStats
{
    /** Jour attribué aux manches terminées sans date de fin. */
    public const NO_DATE = '1970-01-01';

    /** @var array<string, true> clés "spaceId|jour" */
    private static array $dirtyDays = [];

    /** @var array<int, true> */
    private static array $dirtySpaces = [];

    /** @var array<int, true> manches à résoudre de nouveau après écriture (date de fin posée) */
    private static array $dirtyRounds = [];

    /** Appelé au démarrage de chaque application (une par requête, une par test). */
    public static function register(): void
    {
        self::$dirtyDays = [];
        self::$dirtySpaces = [];
        self::$dirtyRounds = [];
        app()->terminating(static fn () => self::flush());
    }

    public static function markRound(int $roundId): void
    {
        $row = DB::table('rounds as r')
            ->join('games as g', 'g.id', '=', 'r.game_id')
            ->where('r.id', $roundId)
            ->selectRaw('g.space_id, DATE(r.ended_at) AS day')
            ->first();
        if ($row !== null) {
            self::$dirtyDays[$row->space_id . '|' . ($row->day ?? self::NO_DATE)] = true;
        }
        self::$dirtyRounds[$roundId] = true;
    }

    public static function markGame(int $gameId): void
    {
        $rows = DB::table('rounds as r')
            ->join('games as g', 'g.id', '=', 'r.game_id')
            ->where('g.id', $gameId)
            ->where('r.status', 'completed')
            ->selectRaw('DISTINCT g.space_id, DATE(r.ended_at) AS day')
            ->get();
        foreach ($rows as $row) {
            self::$dirtyDays[$row->space_id . '|' . ($row->day ?? self::NO_DATE)] = true;
        }
    }

    public static function markSpace(int $spaceId): void
    {
        self::$dirtySpaces[$spaceId] = true;
    }

    /** Espaces ayant des parties de ce type (types globaux : plusieurs espaces). */
    public static function markGameType(int $gameTypeId): void
    {
        foreach (DB::table('games')->where('game_type_id', $gameTypeId)->distinct()->pluck('space_id') as $spaceId) {
            self::$dirtySpaces[(int) $spaceId] = true;
        }
    }

    /**
     * Recalcule ce qui a été signalé. Appelé en fin de requête ; utilisable directement
     * (tests, commandes) pour obtenir des agrégats à jour immédiatement.
     */
    public static function flush(): void
    {
        $rounds = array_keys(self::$dirtyRounds);
        self::$dirtyRounds = [];
        foreach (array_chunk($rounds, 500) as $chunk) {
            $rows = DB::table('rounds as r')
                ->join('games as g', 'g.id', '=', 'r.game_id')
                ->whereIn('r.id', $chunk)
                ->selectRaw('DISTINCT g.space_id, DATE(r.ended_at) AS day')
                ->get();
            foreach ($rows as $row) {
                self::$dirtyDays[$row->space_id . '|' . ($row->day ?? self::NO_DATE)] = true;
            }
        }

        $spaces = self::$dirtySpaces;
        $days = self::$dirtyDays;
        self::$dirtySpaces = [];
        self::$dirtyDays = [];

        foreach (array_keys($spaces) as $spaceId) {
            self::rebuildSpace($spaceId);
        }
        foreach (array_keys($days) as $key) {
            [$spaceId, $day] = explode('|', $key);
            if (!isset($spaces[(int) $spaceId])) {
                self::rebuildDay((int) $spaceId, $day);
            }
        }
    }

    public static function hasPending(): bool
    {
        return self::$dirtyDays !== [] || self::$dirtySpaces !== [] || self::$dirtyRounds !== [];
    }

    public static function rebuildSpace(int $spaceId): void
    {
        DB::transaction(function () use ($spaceId): void {
            DB::table('player_day_stats')->where('space_id', $spaceId)->delete();
            if (DB::table('spaces')->where('id', $spaceId)->exists()) {
                DB::insert(self::insertSql(''), [$spaceId]);
            }
        });
    }

    public static function rebuildDay(int $spaceId, string $day): void
    {
        DB::transaction(function () use ($spaceId, $day): void {
            DB::table('player_day_stats')->where('space_id', $spaceId)->where('day', $day)->delete();
            if ($day === self::NO_DATE) {
                DB::insert(self::insertSql('AND r.ended_at IS NULL'), [$spaceId]);
            } else {
                DB::insert(
                    self::insertSql('AND r.ended_at >= ? AND r.ended_at < ? + INTERVAL 1 DAY'),
                    [$spaceId, $day . ' 00:00:00', $day . ' 00:00:00'],
                );
            }
        });
    }

    /** Reconstruit toute la table, espace par espace. Retourne le nombre d'espaces traités. */
    public static function rebuildAll(?callable $progress = null): int
    {
        $spaceIds = DB::table('spaces')->orderBy('id')->pluck('id');
        DB::table('player_day_stats')->whereNotIn('space_id', DB::table('spaces')->select('id'))->delete();
        foreach ($spaceIds as $spaceId) {
            self::rebuildSpace((int) $spaceId);
            if ($progress !== null) {
                $progress((int) $spaceId);
            }
        }

        return $spaceIds->count();
    }

    private static function insertSql(string $roundFilter): string
    {
        $noDate = self::NO_DATE;

        return <<<SQL
            INSERT INTO player_day_stats (space_id, day, player_id, played, won)
            SELECT b.space_id, b.day, rs.player_id, COUNT(*), SUM(rs.score = b.best_score)
            FROM (
                SELECT g.space_id, COALESCE(DATE(MAX(r.ended_at)), '{$noDate}') AS day, r.id AS round_id,
                       CASE WHEN MAX(gt.win_condition) IN ('ranking', 'lowest_score') THEN MIN(rs2.score) ELSE MAX(rs2.score) END AS best_score
                FROM games g
                JOIN game_types gt ON gt.id = g.game_type_id
                JOIN rounds r ON r.game_id = g.id AND r.status = 'completed'
                JOIN round_scores rs2 ON rs2.round_id = r.id
                WHERE g.space_id = ? {$roundFilter}
                GROUP BY r.id
            ) b
            JOIN round_scores rs ON rs.round_id = b.round_id
            JOIN players p ON p.id = rs.player_id
            GROUP BY b.space_id, b.day, rs.player_id
            SQL;
    }
}
