<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('scores:archive-logs')]
#[Description("Archive (chiffrés) les logs d'activité de plus de 3 mois et purge les archives de plus de 6 mois")]
class ArchiveActivityLogs extends Command
{
    public function handle(): int
    {
        try {
            DB::unprepared('CALL archive_activity_logs()');
        } catch (\Throwable $e) {
            $this->error('['.date('Y-m-d H:i:s').'] ERREUR archivage logs : '.$e->getMessage());

            return self::FAILURE;
        }

        $this->line('['.date('Y-m-d H:i:s').'] Archivage des logs exécuté avec succès.');

        return self::SUCCESS;
    }
}
