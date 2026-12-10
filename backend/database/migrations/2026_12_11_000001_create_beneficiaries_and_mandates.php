<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Mode structure : dossiers d'usagers (la personne aidée, distincte de l'agent) et mandats signés.
 * Identité et coordonnées chiffrées (cast "encrypted") ; le PDF du mandat est chiffré sur le disque.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficiaries', function (Blueprint $table) {
            $table->id();
            // Agent qui suit le dossier : seul à le voir, comme pour les demandes.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('first_name');
            $table->text('last_name');
            $table->text('email')->nullable();
            $table->text('postal_address')->nullable();
            $table->text('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('mandates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('beneficiary_id')->constrained()->cascadeOnDelete();
            // Chemin du fichier chiffré sur le disque "local" (jamais servi tel quel).
            $table->string('path');
            $table->text('original_name');
            $table->date('signed_on');
            $table->date('expires_on');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('erasure_requests', function (Blueprint $table) {
            $table->foreignId('beneficiary_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('scans', function (Blueprint $table) {
            $table->foreignId('beneficiary_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('scans', fn (Blueprint $table) => $table->dropConstrainedForeignId('beneficiary_id'));
        Schema::table('erasure_requests', fn (Blueprint $table) => $table->dropConstrainedForeignId('beneficiary_id'));
        Schema::dropIfExists('mandates');
        Schema::dropIfExists('beneficiaries');
    }
};
