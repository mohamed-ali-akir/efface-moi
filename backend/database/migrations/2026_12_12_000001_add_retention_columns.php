<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conservation exacte (config/retention.php) :
 * - erasure_requests.closed_at : date de clôture, d'où part la durée de conservation (et non updated_at, qu'une
 *   simple relecture ou correction repousserait) ; les demandes déjà clôturées reprennent leur updated_at ;
 * - users.last_login_at : dernière connexion, pour repérer les comptes d'agents inutilisés ;
 * - users.inactivity_notified_at : date à laquelle l'admin a été prévenu (l'anonymisation suit après un délai) ;
 * - users.anonymized_at : compte anonymisé (nom et adresse remplacés, connexion impossible).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erasure_requests', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('due_at');
            $table->index(['status', 'closed_at']);
        });
        DB::table('erasure_requests')->where('status', 'closed')->update(['closed_at' => DB::raw('updated_at')]);

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable()->after('deactivated_at');
            $table->timestamp('inactivity_notified_at')->nullable()->after('last_login_at');
            $table->timestamp('anonymized_at')->nullable()->after('inactivity_notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_login_at', 'inactivity_notified_at', 'anonymized_at']);
        });
        Schema::table('erasure_requests', function (Blueprint $table) {
            $table->dropIndex(['status', 'closed_at']);
            $table->dropColumn('closed_at');
        });
    }
};
