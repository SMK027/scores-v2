<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clés d'idempotence de l'API mobile (en-tête Idempotency-Key) : une action rejouée
 * après une coupure réseau renvoie la réponse mémorisée au lieu d'être appliquée deux fois.
 * Portée : « user:{id} » ou « referee:{session_id} ». Purge après 7 jours (scores:purge-idempotency-keys).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('idempotency_keys')) {
            return;
        }

        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('scope', 64);
            $table->string('idem_key', 80);
            $table->string('method', 8);
            $table->string('path', 255);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->mediumText('response_body')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('completed_at')->nullable();

            $table->unique(['scope', 'idem_key'], 'uniq_idempotency_scope_key');
            $table->index('created_at', 'idx_idempotency_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
