<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supervision locale (sans service externe) : erreurs serveur regroupées par empreinte
 * et requêtes SQL lentes regroupées par forme normalisée. Voir App\Monitoring.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_reports', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 40)->unique();
            $table->string('exception_class', 255);
            $table->text('message');
            $table->string('file', 500);
            $table->unsignedInteger('line');
            $table->mediumText('trace')->nullable();
            $table->string('last_url', 1000)->nullable();
            $table->string('last_method', 10)->nullable();
            $table->integer('last_user_id')->nullable();
            $table->unsignedInteger('occurrences')->default(1);
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at')->index();
            $table->dateTime('resolved_at')->nullable()->index();
        });

        Schema::create('slow_queries', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 40)->unique();
            $table->text('sql_pattern');
            $table->unsignedInteger('occurrences')->default(1);
            $table->unsignedInteger('max_ms');
            $table->unsignedBigInteger('total_ms');
            $table->string('last_url', 1000)->nullable();
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slow_queries');
        Schema::dropIfExists('error_reports');
    }
};
