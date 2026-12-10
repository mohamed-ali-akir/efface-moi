<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Délai compté depuis la réception (art. 12.3) et base légale déclarée (art. 6.1).
 * Les demandes déjà envoyées gardent leur échéance : leur date de réception reprend la date d'envoi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erasure_requests', function (Blueprint $table) {
            $table->string('send_method', 10)->nullable()->after('sent_at');
            $table->timestamp('received_at')->nullable()->after('send_method');
            $table->string('processing_basis', 30)->default('unknown')->after('legal_grounds');
            $table->boolean('marketing')->default(false)->after('processing_basis');
            $table->boolean('identity_block')->default(false)->after('marketing');
        });

        DB::table('erasure_requests')->whereNotNull('sent_at')->update(['received_at' => DB::raw('sent_at')]);
        DB::table('erasure_requests')->whereNotNull('sent_at')->where('channel', 'gmail')->update(['send_method' => 'email']);
    }

    public function down(): void
    {
        Schema::table('erasure_requests', function (Blueprint $table) {
            $table->dropColumn(['send_method', 'received_at', 'processing_basis', 'marketing', 'identity_block']);
        });
    }
};
