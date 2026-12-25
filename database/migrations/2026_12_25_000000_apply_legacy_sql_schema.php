<?php

use App\Support\LegacySqlMigrator;
use Illuminate\Database\Migrations\Migration;

/**
 * Point de départ du schéma : rejoue les migrations SQL historiques non appliquées.
 * Les évolutions suivantes du schéma se font en migrations Laravel.
 */
return new class extends Migration
{
    public function up(): void
    {
        LegacySqlMigrator::run(output: function (string $line): void {
            if (! app()->runningUnitTests()) {
                fwrite(STDOUT, "  [legacy-sql] {$line}\n");
            }
        });
    }

    public function down(): void
    {
        // Schéma historique : pas de retour arrière automatique.
    }
};
