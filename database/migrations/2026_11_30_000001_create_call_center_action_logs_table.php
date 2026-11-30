<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal des modifications faites par les agents du call center sur les contenus
 * (annonces, annonces concessionnaires, visibilite des annonces etablissements, articles).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('call_center_action_logs')) {
            return;
        }

        Schema::create('call_center_action_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('call_center_user_id');
            $table->string('action', 40);
            $table->string('cible_type', 40);
            $table->unsignedBigInteger('cible_id');
            $table->json('details')->nullable();
            $table->timestamps();

            $table->index(['call_center_user_id', 'created_at'], 'ccal_agent_date_idx');
            $table->index(['cible_type', 'cible_id'], 'ccal_cible_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_center_action_logs');
    }
};
