<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BIL-404 : une clé d'idempotence par commande, unique par utilisateur.
 * La contrainte d'unicité refuse un doublon même si deux envois arrivent au même instant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('idempotency_key')->nullable()->after('user_id');
            // Empreinte du corps de la requête : même clé + corps différent = 422.
            $table->char('request_hash', 64)->nullable()->after('idempotency_key');

            $table->unique(['user_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'idempotency_key']);
            $table->dropColumn(['idempotency_key', 'request_hash']);
        });
    }
};
