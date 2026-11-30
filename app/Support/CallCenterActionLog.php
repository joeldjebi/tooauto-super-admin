<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Trace qui a modifie quoi depuis l'espace call center.
 * Tant que la migration n'est pas jouee, l'action reste possible : la trace part dans le log applicatif.
 */
class CallCenterActionLog
{
    public static function record(string $action, string $cibleType, int $cibleId, array $details = []): void
    {
        $agentId = (int) Auth::guard('call_center')->id();

        if (! SchemaCache::hasTable('call_center_action_logs')) {
            Log::info('Action call center', compact('agentId', 'action', 'cibleType', 'cibleId', 'details'));

            return;
        }

        try {
            DB::table('call_center_action_logs')->insert([
                'call_center_user_id' => $agentId,
                'action' => $action,
                'cible_type' => $cibleType,
                'cible_id' => $cibleId,
                'details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            // La modification est deja faite : un echec de journalisation ne doit pas la faire paraitre ratee.
            Log::warning('Journal call center indisponible', compact('agentId', 'action', 'cibleType', 'cibleId', 'details') + ['error' => $exception->getMessage()]);
        }
    }
}
