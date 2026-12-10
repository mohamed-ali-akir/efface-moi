<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mode structure : rôle et désactivation des comptes, invitations à usage unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 10)->default('agent')->after('password');
            $table->timestamp('deactivated_at')->nullable()->after('role');
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            // L'adresse invitée est une donnée personnelle : chiffrée (cast "encrypted").
            $table->text('email');
            $table->string('role', 10);
            // Seule l'empreinte SHA-256 du jeton est gardée : la base seule ne permet pas d'accepter.
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'deactivated_at']);
        });
    }
};
