<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Support\Maintenance;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Pilote le mode maintenance applicatif depuis le serveur (secours si l'interface d'administration est inaccessible).
 * Différent de `php artisan down`, qui coupe tout, staff compris.
 */
#[Signature('scores:maintenance {action : on, off ou status} {--message= : Message affiché aux visiteurs} {--until= : Heure de retour estimée (ex. "2027-01-02 18:00" ou "+2 hours")}')]
#[Description('Active, désactive ou affiche le mode maintenance (le staff garde l\'accès)')]
class MaintenanceMode extends Command
{
    public function handle(): int
    {
        $action = (string) $this->argument('action');

        if ($action === 'on') {
            $until = null;
            if ($this->option('until')) {
                try {
                    $until = new \DateTimeImmutable((string) $this->option('until'));
                } catch (\Exception) {
                    $this->error('Date --until invalide.');

                    return self::INVALID;
                }
            }
            Maintenance::enable($this->option('message') ?: null, null, $until);
            ActivityLog::logAdmin('site.maintenance_on', null, null, null, ['source' => 'cli']);
            $this->info('Mode maintenance activé.');
        } elseif ($action === 'off') {
            Maintenance::disable();
            ActivityLog::logAdmin('site.maintenance_off', null, null, null, ['source' => 'cli']);
            $this->info('Mode maintenance désactivé.');
        } elseif ($action !== 'status') {
            $this->error('Action inconnue : utilisez on, off ou status.');

            return self::INVALID;
        }

        $state = Maintenance::state();
        $this->line('État : ' . ($state['active'] ? 'en maintenance' : ($state['scheduled'] ? 'programmée le ' . $state['starts_at'] : 'ouvert')));
        if ($state['message'] !== '') {
            $this->line('Message : ' . $state['message']);
        }
        if ($state['ends_at']) {
            $this->line('Retour estimé : ' . $state['ends_at']);
        }

        return self::SUCCESS;
    }
}
