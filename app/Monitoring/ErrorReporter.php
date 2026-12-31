<?php

declare(strict_types=1);

namespace App\Monitoring;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Enregistre les exceptions signalées (celles que Laravel journalise) dans error_reports,
 * regroupées par empreinte : classe, fichier, ligne et message sans ses nombres.
 * Une erreur résolue qui se reproduit est rouverte. Ne lève jamais d'exception elle-même.
 */
class ErrorReporter
{
    private static bool $recording = false;

    public static function record(Throwable $e): void
    {
        if (self::$recording || !config('scores.monitoring.enabled')) {
            return;
        }
        self::$recording = true;

        try {
            $message = mb_substr($e->getMessage(), 0, 2000);
            $file = self::relativePath($e->getFile());
            $fingerprint = sha1(get_class($e) . '|' . $file . '|' . $e->getLine() . '|' . self::normalize($message));
            $request = self::httpRequest();
            $url = $request !== null ? mb_substr($request->fullUrl(), 0, 1000) : 'console: ' . implode(' ', array_slice($_SERVER['argv'] ?? [], 0, 4));
            $now = now()->format('Y-m-d H:i:s');

            DB::statement(
                'INSERT INTO error_reports (fingerprint, exception_class, message, file, line, trace, last_url, last_method, last_user_id, occurrences, first_seen_at, last_seen_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
                 ON DUPLICATE KEY UPDATE occurrences = occurrences + 1, last_seen_at = VALUES(last_seen_at),
                     last_url = VALUES(last_url), last_method = VALUES(last_method), last_user_id = VALUES(last_user_id),
                     message = VALUES(message), resolved_at = NULL',
                [
                    $fingerprint, mb_substr(get_class($e), 0, 255), $message, mb_substr($file, 0, 500), $e->getLine(),
                    mb_substr(self::trace($e), 0, 60000), mb_substr($url, 0, 1000),
                    $request?->method(), $request !== null ? current_user_id() : null, $now, $now,
                ],
            );
        } catch (Throwable) {
            // Base indisponible ou table absente : le journal Laravel garde la trace.
        } finally {
            self::$recording = false;
        }
    }

    /** Requête HTTP en cours (y compris simulée en test), null en ligne de commande. */
    public static function httpRequest(): ?\Illuminate\Http\Request
    {
        if (!app()->bound('request')) {
            return null;
        }
        $request = request();

        return !app()->runningInConsole() || $request->route() !== null ? $request : null;
    }

    /** Message sans identifiants variables, pour regrouper les occurrences d'une même erreur. */
    public static function normalize(string $message): string
    {
        return (string) preg_replace(['/\'[^\']*\'/', '/"[^"]*"/', '/\b\d+(\.\d+)?\b/'], ['?', '?', 'N'], $message);
    }

    private static function relativePath(string $path): string
    {
        $base = base_path() . DIRECTORY_SEPARATOR;

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }

    private static function trace(Throwable $e): string
    {
        $lines = [];
        foreach (array_slice($e->getTrace(), 0, 40) as $i => $frame) {
            $where = isset($frame['file']) ? self::relativePath($frame['file']) . ':' . ($frame['line'] ?? '?') : '[interne]';
            $call = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');
            $lines[] = "#{$i} {$where} {$call}()";
        }
        if ($e->getPrevious() !== null) {
            $prev = $e->getPrevious();
            $lines[] = 'Cause : ' . get_class($prev) . ' — ' . mb_substr($prev->getMessage(), 0, 500)
                . ' (' . self::relativePath($prev->getFile()) . ':' . $prev->getLine() . ')';
        }

        return implode("\n", $lines);
    }
}
