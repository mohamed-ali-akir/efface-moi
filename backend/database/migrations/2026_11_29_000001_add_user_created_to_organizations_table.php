<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            // true = ajouté par un utilisateur (et non par le seeder). On ne peut pas le déduire de
            // "created_by" : cette colonne repasse à null quand l'utilisateur supprime son compte,
            // et l'organisme aurait alors l'air de venir du seeder.
            $table->boolean('user_created')->default(false)->after('verified_at');
        });

        // Organismes déjà en base : ceux qui ont encore un auteur ont été ajoutés par un utilisateur.
        DB::table('organizations')->whereNotNull('created_by')->update(['user_created' => true]);
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('user_created');
        });
    }
};
