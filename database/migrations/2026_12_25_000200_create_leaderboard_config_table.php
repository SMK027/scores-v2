<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Réglages du classement global : la table était créée à la volée par le modèle.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leaderboard_config')) {
            Schema::create('leaderboard_config', function (Blueprint $table) {
                $table->increments('id');
                $table->string('setting_key', 100)->unique();
                $table->string('setting_value', 255);
                $table->string('label', 255)->nullable();
                $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            });
        }

        DB::table('leaderboard_config')->insertOrIgnore([
            ['setting_key' => 'min_rounds_played', 'setting_value' => '5', 'label' => 'Nombre minimum de manches jouees'],
            ['setting_key' => 'min_spaces_played', 'setting_value' => '2', 'label' => 'Nombre minimum d\'espaces distincts'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('leaderboard_config');
    }
};
