<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CCA-03 : le filtre "véhicule enregistré" de la liste des usagers cherche les véhicules par user_id.
 * alerts, autodocs et abonnement_usagers ont deja cet index ; vehicules non.
 */
return new class extends Migration
{
    private const INDEX = 'vehicules_user_id_index';

    public function up(): void
    {
        if (! Schema::hasTable('vehicules') || ! Schema::hasColumn('vehicules', 'user_id') || $this->hasUserIdIndex()) {
            return;
        }

        Schema::table('vehicules', function (Blueprint $table) {
            $table->index('user_id', self::INDEX);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('vehicules') && collect(DB::select('SHOW INDEX FROM vehicules'))->contains('Key_name', self::INDEX)) {
            Schema::table('vehicules', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }
    }

    /** N'importe quel index commencant par user_id suffit (y compris une cle etrangere). */
    private function hasUserIdIndex(): bool
    {
        return collect(DB::select('SHOW INDEX FROM vehicules'))
            ->contains(fn ($index) => $index->Column_name === 'user_id' && (int) $index->Seq_in_index === 1);
    }
};
