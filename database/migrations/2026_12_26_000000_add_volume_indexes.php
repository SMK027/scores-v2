<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index composites mesurés sur un jeu de 165 000 parties / 740 000 manches
 * (commande scores:seed-volume) : compteurs et durées moyennes par type de jeu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->index(['space_id', 'game_type_id'], 'idx_games_space_type');
        });
        Schema::table('rounds', function (Blueprint $table) {
            $table->index(['game_id', 'status', 'started_at', 'ended_at'], 'idx_rounds_game_status_times');
        });
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->dropIndex('idx_games_space_type'));
        Schema::table('rounds', fn (Blueprint $table) => $table->dropIndex('idx_rounds_game_status_times'));
    }
};
