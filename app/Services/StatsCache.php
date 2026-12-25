<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Cache des calculs statistiques (leaderboard global, taux de victoire, tableaux de bord d'espace).
 *
 * Les clés portent un numéro de génération. Toute écriture SQL sur une table qui alimente les
 * statistiques (fin de partie, saisie ou suppression de manche, rattachement d'un joueur…) incrémente
 * ce numéro : les anciennes entrées ne sont plus lues et expirent d'elles-mêmes. Pour limiter les accès
 * au cache, l'incrémentation n'a lieu qu'à la première écriture qui suit une lecture des statistiques
 * dans le même processus, puis une dernière fois en fin de requête (lectures concurrentes d'autres
 * processus entre deux écritures). L'écoute porte sur
 * les requêtes elles-mêmes, ce qui couvre tous les chemins d'écriture (web, API, arbitrage, import).
 * Les changements indirects (statut d'un compte, adhésion) sont rattrapés par la durée de vie.
 */
class StatsCache
{
    public const TTL = 900;

    /** Tables dont la modification invalide les statistiques. */
    public const WATCHED_TABLES = [
        'games', 'game_players', 'rounds', 'round_scores', 'players',
        'space_members', 'spaces', 'game_types', 'leaderboard_config',
    ];

    private const GENERATION_KEY = 'stats:generation';

    /** Vrai tant qu'aucune incrémentation n'a suivi la dernière lecture (ou au démarrage). */
    private static bool $stale = true;

    /** Écriture surveillée depuis la dernière incrémentation. */
    private static bool $dirty = false;

    public static function register(): void
    {
        DB::listen(static function (QueryExecuted $query): void {
            if (!self::writesWatchedTable($query->sql)) {
                return;
            }
            self::$dirty = true;
            if (self::$stale) {
                self::flush();
            }
        });

        app()->terminating(static function (): void {
            if (self::$dirty) {
                self::flush();
            }
            self::$stale = true;
        });
    }

    /**
     * @template T
     * @param Closure(): T $callback
     * @return T
     */
    public static function remember(string $key, Closure $callback): mixed
    {
        self::$stale = true;
        $generation = (int) Cache::get(self::GENERATION_KEY, 0);

        return Cache::remember("stats:{$generation}:{$key}", self::TTL, $callback);
    }

    public static function flush(): void
    {
        self::$stale = false;
        self::$dirty = false;
        Cache::forever(self::GENERATION_KEY, (int) Cache::get(self::GENERATION_KEY, 0) + 1);
    }

    public static function writesWatchedTable(string $sql): bool
    {
        if (!preg_match('/^\s*(?:insert\s+(?:ignore\s+)?into|replace\s+into|update|delete\s+from)\s+`?(\w+)`?/i', $sql, $m)) {
            return false;
        }

        return in_array(strtolower($m[1]), self::WATCHED_TABLES, true);
    }
}
