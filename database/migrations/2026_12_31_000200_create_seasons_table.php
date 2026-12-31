<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saisons d'un espace : périodes nommées (jours entiers, sans chevauchement) qui bornent
 * le classement, les statistiques et les records.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seasons', function (Blueprint $table) {
            $table->id();
            $table->integer('space_id');
            $table->string('name', 100);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->integer('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['space_id', 'starts_on'], 'idx_seasons_space_start');
            $table->foreign('space_id')->references('id')->on('spaces')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seasons');
    }
};
