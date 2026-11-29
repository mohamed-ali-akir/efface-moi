<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prépare le chiffrement du nom du compte, des lettres et de l'historique (migration suivante).
 *
 * Une valeur chiffrée est bien plus longue que le texte d'origine (environ 2 fois, plus 150 caractères) :
 * un objet de 255 caractères ne tient plus dans une colonne "string", et une lettre de 20 000 caractères
 * accentués dépasse les 65 535 octets d'une colonne "text" de MySQL. Et une colonne "json" de MySQL
 * refuse un texte chiffré, qui n'est pas du JSON.
 *
 * Cette migration ne change que les types : les données restent telles quelles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('name')->change();
        });

        Schema::table('erasure_requests', function (Blueprint $table) {
            $table->text('subject')->change();
            $table->mediumText('body')->change();
        });

        Schema::table('request_events', function (Blueprint $table) {
            $table->text('payload')->nullable()->change();
        });
    }

    /**
     * Retour aux types d'origine. À ce moment-là, la migration suivante a déjà été annulée :
     * les données sont de nouveau en clair (et "payload" contient de nouveau du JSON).
     */
    public function down(): void
    {
        Schema::table('request_events', function (Blueprint $table) {
            $table->json('payload')->nullable()->change();
        });

        Schema::table('erasure_requests', function (Blueprint $table) {
            $table->string('subject')->change();
            $table->text('body')->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->change();
        });
    }
};
