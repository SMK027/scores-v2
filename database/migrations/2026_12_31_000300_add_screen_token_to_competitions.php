<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lien secret de l'écran géant d'une compétition (/screen/{token}) : null = désactivé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->char('screen_token', 40)->nullable()->unique('uniq_competitions_screen_token');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropUnique('uniq_competitions_screen_token');
            $table->dropColumn('screen_token');
        });
    }
};
