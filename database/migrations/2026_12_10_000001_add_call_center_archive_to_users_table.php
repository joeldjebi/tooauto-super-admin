<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CCA-01 : archivage des usagers deja contactes par le call center.
 * Un usager archive sort de la liste principale et apparait dans l'onglet "Archivés".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'call_center_archived_at')) {
                $table->timestamp('call_center_archived_at')->nullable()->index('users_cc_archived_at_index');
            }

            if (! Schema::hasColumn('users', 'call_center_archived_by')) {
                $table->unsignedBigInteger('call_center_archived_by')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'call_center_archived_at')) {
                $table->dropIndex('users_cc_archived_at_index');
                $table->dropColumn('call_center_archived_at');
            }

            if (Schema::hasColumn('users', 'call_center_archived_by')) {
                $table->dropColumn('call_center_archived_by');
            }
        });
    }
};
