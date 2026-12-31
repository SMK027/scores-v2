<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tableau à élimination directe d'une compétition : paramètres du tableau et matchs
 * (tour, position, joueurs placés, partie jouée, vainqueur qualifié pour le tour suivant).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_brackets', function (Blueprint $table) {
            $table->integer('competition_id')->primary();
            $table->integer('game_type_id');
            $table->unsignedSmallInteger('size');
            $table->boolean('third_place')->default(false);
            $table->integer('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->foreign('competition_id')->references('id')->on('competitions')->cascadeOnDelete();
            $table->foreign('game_type_id')->references('id')->on('game_types')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('bracket_matches', function (Blueprint $table) {
            $table->id();
            $table->integer('competition_id');
            $table->unsignedTinyInteger('round');
            $table->unsignedSmallInteger('position');
            $table->boolean('is_third_place')->default(false);
            $table->integer('player1_id')->nullable();
            $table->integer('player2_id')->nullable();
            $table->unsignedSmallInteger('seed1')->nullable();
            $table->unsignedSmallInteger('seed2')->nullable();
            $table->integer('game_id')->nullable();
            $table->integer('winner_id')->nullable();
            $table->enum('decided_by', ['game', 'bye', 'manual'])->nullable();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->unique(['competition_id', 'round', 'position'], 'uniq_bracket_match_slot');
            $table->index('game_id', 'idx_bracket_matches_game');
            $table->foreign('competition_id')->references('id')->on('competitions')->cascadeOnDelete();
            $table->foreign('player1_id')->references('id')->on('players')->nullOnDelete();
            $table->foreign('player2_id')->references('id')->on('players')->nullOnDelete();
            $table->foreign('winner_id')->references('id')->on('players')->nullOnDelete();
            $table->foreign('game_id')->references('id')->on('games')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bracket_matches');
        Schema::dropIfExists('competition_brackets');
    }
};
