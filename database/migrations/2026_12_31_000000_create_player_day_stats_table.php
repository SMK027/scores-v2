<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manches terminées jouées et gagnées par joueur, par espace et par jour (date de fin de manche).
 * Table dérivée de rounds / round_scores, tenue à jour par App\Services\PlayerStats et
 * reconstruite chaque nuit (scores:rebuild-player-stats). Elle alimente le classement global
 * et les compteurs de la page Joueurs sans relire tous les scores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_day_stats', function (Blueprint $table) {
            $table->integer('space_id');
            // Manches terminées sans date de fin (données anciennes) : 1970-01-01.
            $table->date('day');
            $table->integer('player_id');
            $table->unsignedInteger('played');
            $table->unsignedInteger('won');
            $table->primary(['space_id', 'day', 'player_id']);
            $table->index(['day', 'player_id'], 'idx_pds_day_player');
            $table->index('player_id', 'idx_pds_player');
            $table->foreign('space_id')->references('id')->on('spaces')->cascadeOnDelete();
            $table->foreign('player_id')->references('id')->on('players')->cascadeOnDelete();
        });
        // Classement sur une période glissante : manches du premier jour (partiel) relues directement.
        Schema::table('rounds', function (Blueprint $table) {
            $table->index('ended_at', 'idx_rounds_ended_at');
        });
    }

    public function down(): void
    {
        Schema::table('rounds', fn (Blueprint $table) => $table->dropIndex('idx_rounds_ended_at'));
        Schema::dropIfExists('player_day_stats');
    }
};
