<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historique complet des modifications du call center : etat avant / apres, libelle lisible
 * de l'element (conserve apres une suppression) et adresse IP de l'agent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('call_center_action_logs')) {
            return;
        }

        Schema::table('call_center_action_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('call_center_action_logs', 'cible_libelle')) {
                $table->string('cible_libelle')->nullable()->after('cible_id');
            }
            if (! Schema::hasColumn('call_center_action_logs', 'avant')) {
                $table->json('avant')->nullable()->after('cible_libelle');
            }
            if (! Schema::hasColumn('call_center_action_logs', 'apres')) {
                $table->json('apres')->nullable()->after('avant');
            }
            if (! Schema::hasColumn('call_center_action_logs', 'ip')) {
                $table->string('ip', 45)->nullable()->after('details');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('call_center_action_logs')) {
            return;
        }

        Schema::table('call_center_action_logs', function (Blueprint $table) {
            foreach (['cible_libelle', 'avant', 'apres', 'ip'] as $column) {
                if (Schema::hasColumn('call_center_action_logs', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
