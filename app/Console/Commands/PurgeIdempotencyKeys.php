<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('scores:purge-idempotency-keys {--days=7 : Âge maximal des clés conservées}')]
#[Description("Supprime les clés d'idempotence de l'API mobile plus anciennes que le délai de conservation")]
class PurgeIdempotencyKeys extends Command
{
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $deleted = DB::table('idempotency_keys')->where('created_at', '<', now()->subDays($days))->delete();

        $this->line('['.date('Y-m-d H:i:s')."] {$deleted} clé(s) d'idempotence supprimée(s).");

        return self::SUCCESS;
    }
}
