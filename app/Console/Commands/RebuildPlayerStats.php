<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PlayerStats;
use Illuminate\Console\Command;

/**
 * Reconstruit la table player_day_stats à partir des manches et des scores.
 * Planifiée chaque nuit : rattrape toute écriture qui n'aurait pas signalé ses changements.
 */
class RebuildPlayerStats extends Command
{
    protected $signature = 'scores:rebuild-player-stats {--space= : Ne reconstruire qu\'un espace}';

    protected $description = 'Reconstruit les agrégats de manches jouées / gagnées par joueur (player_day_stats)';

    public function handle(): int
    {
        $start = microtime(true);

        if ($this->option('space') !== null) {
            PlayerStats::rebuildSpace((int) $this->option('space'));
            $this->info('Espace ' . (int) $this->option('space') . ' reconstruit.');

            return self::SUCCESS;
        }

        $count = PlayerStats::rebuildAll();
        $this->info(sprintf('%d espaces reconstruits en %.1f s.', $count, microtime(true) - $start));

        return self::SUCCESS;
    }
}
