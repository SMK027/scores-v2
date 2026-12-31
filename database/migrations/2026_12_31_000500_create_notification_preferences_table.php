<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Préférences de notification par compte et par catégorie d'événement (dans l'appli, push, email).
 * Seuls les choix qui diffèrent des valeurs par défaut sont enregistrés (App\Services\NotificationPreferences).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->integer('user_id');
            $table->string('category', 40);
            $table->boolean('in_app');
            $table->boolean('push');
            $table->boolean('email');
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->primary(['user_id', 'category']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
    }
};
