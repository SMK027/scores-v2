<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Space;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('scores:purge-spaces')]
#[Description('Supprime les espaces dont la suppression programmée est échue')]
class PurgeScheduledSpaces extends Command
{
    public function handle(): int
    {
        $spaceModel = new Space();
        $due = $spaceModel->findDueForDeletion();

        if ($due === []) {
            $this->line($this->stamp().' Aucun espace à purger.');

            return self::SUCCESS;
        }

        foreach ($due as $space) {
            $this->line($this->stamp()." Suppression de l'espace #{$space['id']} \"{$space['name']}\""
                ." (prévu le {$space['scheduled_deletion_at']}, motif : {$space['deletion_reason']})");

            ActivityLog::logAdmin('space.auto_deleted', (int) ($space['deletion_scheduled_by'] ?? 0), 'space', (int) $space['id'], [
                'name' => $space['name'],
                'reason' => $space['deletion_reason'],
                'scheduled_at' => $space['scheduled_deletion_at'],
            ]);

            $spaceModel->deleteRow((int) $space['id']);
            $this->line($this->stamp()." ✓ Espace #{$space['id']} supprimé.");
        }

        $this->line($this->stamp().' Purge terminée : '.count($due).' espace(s) supprimé(s).');

        return self::SUCCESS;
    }

    private function stamp(): string
    {
        return '['.date('Y-m-d H:i:s').']';
    }
}
