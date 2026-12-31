<?php

declare(strict_types=1);

namespace App\Monitoring;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Requêtes SQL plus lentes que scores.monitoring.slow_query_ms, regroupées par forme
 * normalisée (valeurs et listes IN remplacées) dans slow_queries.
 */
class SlowQueryRecorder
{
    private static bool $recording = false;

    public static function register(): void
    {
        if (!config('scores.monitoring.enabled')) {
            return;
        }
        $threshold = (int) config('scores.monitoring.slow_query_ms', 1000);
        DB::listen(static function (QueryExecuted $query) use ($threshold): void {
            if ($query->time >= $threshold) {
                self::record($query->sql, (float) $query->time);
            }
        });
    }

    public static function record(string $sql, float $ms): void
    {
        if (self::$recording) {
            return;
        }
        self::$recording = true;

        try {
            $pattern = self::normalize($sql);
            $request = ErrorReporter::httpRequest();
            $url = $request !== null
                ? $request->fullUrl()
                : 'console: ' . implode(' ', array_slice($_SERVER['argv'] ?? [], 0, 4));
            $now = now()->format('Y-m-d H:i:s');
            $rounded = (int) round($ms);

            DB::statement(
                'INSERT INTO slow_queries (fingerprint, sql_pattern, occurrences, max_ms, total_ms, last_url, first_seen_at, last_seen_at)
                 VALUES (?, ?, 1, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE occurrences = occurrences + 1, max_ms = GREATEST(max_ms, VALUES(max_ms)),
                     total_ms = total_ms + VALUES(total_ms), last_url = VALUES(last_url), last_seen_at = VALUES(last_seen_at)',
                [sha1($pattern), mb_substr($pattern, 0, 20000), $rounded, $rounded, mb_substr($url, 0, 1000), $now, $now],
            );
        } catch (Throwable) {
            // Table absente (avant migration) : rien à faire.
        } finally {
            self::$recording = false;
        }
    }

    public static function normalize(string $sql): string
    {
        $sql = (string) preg_replace("/'(?:[^'\\\\]|\\\\.)*'/", '?', $sql);
        $sql = (string) preg_replace('/\b\d+(\.\d+)?\b/', '?', $sql);
        $sql = (string) preg_replace('/\(\s*\?(\s*,\s*\?)+\s*\)/', '(?…)', $sql);

        return trim((string) preg_replace('/\s+/', ' ', $sql));
    }
}
