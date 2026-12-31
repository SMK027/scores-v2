<?php

declare(strict_types=1);

namespace App\Monitoring;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Vérifications de santé : base de données, serveur temps réel (Reverb), planificateur, disque.
 * Statuts : ok, warn (dégradé, l'application fonctionne), fail (service indisponible), off (désactivé).
 */
class HealthCheck
{
    public const SCHEDULER_KEY = 'monitoring:scheduler_heartbeat';

    /** Délai (s) au-delà duquel le planificateur est considéré arrêté. */
    private const SCHEDULER_MAX_AGE = 300;

    /**
     * @return array{status: 'ok'|'warn'|'fail', checks: array<string, array{status: string, detail: string}>}
     */
    public static function run(): array
    {
        $checks = [
            'database'  => self::database(),
            'realtime'  => self::realtime(),
            'scheduler' => self::scheduler(),
            'disk'      => self::disk(),
        ];

        $statuses = array_column($checks, 'status');
        $status = in_array('fail', $statuses, true) ? 'fail' : (in_array('warn', $statuses, true) ? 'warn' : 'ok');

        return ['status' => $status, 'checks' => $checks];
    }

    /** @return array{status: string, detail: string} */
    public static function database(): array
    {
        try {
            $start = microtime(true);
            DB::select('SELECT 1');

            return ['status' => 'ok', 'detail' => sprintf('%.0f ms', (microtime(true) - $start) * 1000)];
        } catch (Throwable) {
            return ['status' => 'fail', 'detail' => 'Connexion impossible'];
        }
    }

    /** @return array{status: string, detail: string} */
    public static function realtime(): array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return ['status' => 'off', 'detail' => 'Désactivé (polling seul)'];
        }
        $host = (string) config('broadcasting.connections.reverb.options.host', 'localhost');
        $port = (int) config('broadcasting.connections.reverb.options.port', 8080);
        $socket = @fsockopen($host, $port, $errno, $errstr, 1.0);
        if ($socket === false) {
            // Le site reste utilisable : les pages repassent en polling.
            return ['status' => 'warn', 'detail' => "Injoignable ({$host}:{$port})"];
        }
        fclose($socket);

        return ['status' => 'ok', 'detail' => "{$host}:{$port}"];
    }

    /** @return array{status: string, detail: string} */
    public static function scheduler(): array
    {
        $last = Cache::get(self::SCHEDULER_KEY);
        if ($last === null) {
            return ['status' => 'warn', 'detail' => 'Aucune exécution enregistrée'];
        }
        $age = time() - (int) $last;

        return $age > self::SCHEDULER_MAX_AGE
            ? ['status' => 'warn', 'detail' => sprintf('Dernière exécution il y a %d min', intdiv($age, 60))]
            : ['status' => 'ok', 'detail' => sprintf('Dernière exécution il y a %d s', $age)];
    }

    /** @return array{status: string, detail: string} */
    public static function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if ($free === false || $total === false || $total <= 0) {
            return ['status' => 'warn', 'detail' => 'Espace disque inconnu'];
        }
        $percent = $free * 100 / $total;
        $detail = sprintf('%.1f Go libres (%.0f %%)', $free / 1073741824, $percent);

        return ['status' => $percent < 5 ? 'fail' : ($percent < 10 ? 'warn' : 'ok'), 'detail' => $detail];
    }
}
