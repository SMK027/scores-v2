<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Double authentification : application TOTP (secret chiffré, codes de secours hachés) et clés
 * de sécurité physiques WebAuthn (FIDO2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_two_factor', function (Blueprint $table) {
            $table->integer('user_id')->primary();
            $table->text('totp_secret')->nullable();
            $table->dateTime('totp_confirmed_at')->nullable();
            $table->unsignedBigInteger('totp_last_step')->nullable();
            $table->text('recovery_codes')->nullable();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('webauthn_credentials', function (Blueprint $table) {
            $table->id();
            $table->integer('user_id');
            $table->string('name', 60);
            $table->string('credential_id', 255)->unique('uniq_webauthn_credential');
            $table->text('public_key');
            $table->unsignedInteger('sign_count')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->dateTime('last_used_at')->nullable();
            $table->index('user_id', 'idx_webauthn_user');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webauthn_credentials');
        Schema::dropIfExists('user_two_factor');
    }
};
