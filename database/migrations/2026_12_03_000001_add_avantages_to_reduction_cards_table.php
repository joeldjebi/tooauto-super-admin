<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avantages d'une carte de reduction : liste de libelles (JSON) saisie par l'admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('reduction_cards', 'avantages')) {
            return;
        }

        Schema::table('reduction_cards', function (Blueprint $table) {
            $table->text('avantages')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('reduction_cards', 'avantages')) {
            Schema::table('reduction_cards', function (Blueprint $table) {
                $table->dropColumn('avantages');
            });
        }
    }
};
