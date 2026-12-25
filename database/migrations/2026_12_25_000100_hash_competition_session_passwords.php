<?php

use App\Models\CompetitionSession;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Les mots de passe des sessions d'arbitrage étaient stockés en clair :
 * on agrandit la colonne et on remplace chaque valeur par son empreinte.
 * Les arbitres gardent le même mot de passe ; il n'est simplement plus affichable.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `competition_sessions` MODIFY COLUMN `password` VARCHAR(255) NOT NULL');

        DB::table('competition_sessions')->select(['id', 'password'])->orderBy('id')->chunkById(200, function ($sessions): void {
            foreach ($sessions as $session) {
                if (password_get_info((string) $session->password)['algo'] !== null) {
                    continue; // déjà haché
                }
                DB::table('competition_sessions')
                    ->where('id', $session->id)
                    ->update(['password' => CompetitionSession::hashPassword((string) $session->password)]);
            }
        });
    }

    public function down(): void
    {
        // Irréversible : les mots de passe en clair ne sont plus connus.
    }
};
