<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Un résultat de scan appartient à la personne recherchée, pas seulement à l'agent : la même page peut citer deux
 * usagers d'un même agent, et chacun garde son résultat, sa décision et son export. « subject » vaut « self »
 * (recherche de l'utilisateur sur lui-même) ou « b:<id> » (usager), pour une clé unique sans valeur NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('findings', function (Blueprint $table) {
            $table->foreignId('beneficiary_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 30)->default('self')->after('beneficiary_id');
        });

        // Résultats existants : rattachés à l'usager du scan qui les a trouvés.
        DB::table('findings')->whereNotNull('scan_id')->orderBy('id')->each(function (object $finding) {
            $beneficiaryId = DB::table('scans')->where('id', $finding->scan_id)->value('beneficiary_id');
            if ($beneficiaryId !== null) {
                DB::table('findings')->where('id', $finding->id)->update(['beneficiary_id' => $beneficiaryId, 'subject' => 'b:'.$beneficiaryId]);
            }
        });

        // Nouvel index d'abord : il commence par user_id et sert la clé étrangère quand l'ancien disparaît (MySQL).
        Schema::table('findings', function (Blueprint $table) {
            $table->unique(['user_id', 'subject', 'url_hash']);
        });
        Schema::table('findings', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'url_hash']);
        });
    }

    public function down(): void
    {
        // Retour à une page par agent : on garde le résultat le plus ancien de chaque page.
        $duplicates = DB::table('findings')->select('user_id', 'url_hash', DB::raw('min(id) as keep'))
            ->groupBy('user_id', 'url_hash')->havingRaw('count(*) > 1')->get();
        foreach ($duplicates as $row) {
            DB::table('findings')->where('user_id', $row->user_id)->where('url_hash', $row->url_hash)->where('id', '!=', $row->keep)->delete();
        }

        Schema::table('findings', function (Blueprint $table) {
            $table->unique(['user_id', 'url_hash']);
        });
        Schema::table('findings', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'subject', 'url_hash']);
            $table->dropConstrainedForeignId('beneficiary_id');
            $table->dropColumn('subject');
        });
    }
};
