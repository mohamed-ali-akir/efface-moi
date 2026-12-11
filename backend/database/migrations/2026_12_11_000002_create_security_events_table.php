<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Journal de sécurité : qui (identifiant), quoi, sur quoi (type + identifiant), d'où (empreinte d'IP).
 * Jamais d'e-mail, de nom ni d'IP en clair : seulement des identifiants et des empreintes (HMAC).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40)->index();
            // Pas de clé étrangère : le journal survit à la suppression du compte (l'identifiant seul reste).
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->char('ip_hash', 16)->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
    }
};
