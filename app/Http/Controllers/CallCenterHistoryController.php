<?php

namespace App\Http\Controllers;

use App\Support\CallCenterActionLog;
use App\Support\SchemaCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Historique des modifications faites par les agents du call center (annonces, articles...).
 */
class CallCenterHistoryController extends Controller
{
    private const PER_PAGE = 25;

    /** Champs references : l'historique stocke l'id, la page affiche le libelle. */
    private const LOOKUPS = [
        'marque_id' => ['marques', 'libelle'],
        'type_de_piece_id' => ['type_de_pieces', 'libelle'],
        'type_de_demande_id' => ['type_de_demandes', 'libelle'],
        'type_de_vehicule_id' => ['type_de_vehicules', 'libelle'],
        'concessionaire_id' => ['concessionnaires', 'name'],
        'etablissement_id' => ['etablissements', 'name'],
    ];

    public function index(Request $request)
    {
        $filters = $request->only(['agent_id', 'action', 'cible_type', 'cible_id', 'date_from', 'date_to', 'search']);
        $available = CallCenterActionLog::available();
        $logs = null;
        $lookups = [];

        if ($available) {
            $query = DB::table(CallCenterActionLog::TABLE . ' as h')
                ->leftJoin('call_center_users as a', 'a.id', '=', 'h.call_center_user_id')
                ->select('h.*', 'a.nom as agent_nom', 'a.prenoms as agent_prenoms')
                ->orderByDesc('h.id');

            if ($request->filled('agent_id')) {
                $query->where('h.call_center_user_id', (int) $request->input('agent_id'));
            }
            if (array_key_exists((string) $request->input('action'), CallCenterActionLog::ACTIONS)) {
                $query->where('h.action', $request->input('action'));
            }
            if (array_key_exists((string) $request->input('cible_type'), CallCenterActionLog::CIBLES)) {
                $query->where('h.cible_type', $request->input('cible_type'));
            }
            if ($request->filled('cible_id')) {
                $query->where('h.cible_id', (int) $request->input('cible_id'));
            }
            if ($request->filled('search')) {
                $query->where('h.cible_libelle', 'like', '%' . $request->input('search') . '%');
            }
            foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
                if ($request->filled($key) && strtotime((string) $request->input($key))) {
                    $query->whereDate('h.created_at', $operator, date('Y-m-d', strtotime((string) $request->input($key))));
                }
            }

            $logs = $query->paginate(self::PER_PAGE)->withQueryString();
            $logs->getCollection()->transform(function ($log) {
                foreach (['avant', 'apres', 'details'] as $column) {
                    $log->{$column} = $log->{$column} ? (json_decode($log->{$column}, true) ?: []) : null;
                }

                return $log;
            });
            $lookups = $this->lookups($logs->getCollection());
        }

        return view('call-centers.history.index', [
            'title' => 'Historique des modifications',
            'menu' => 'call-center-historique',
            'user' => Auth::guard('call_center')->user(),
            'available' => $available,
            'logs' => $logs,
            'lookups' => $lookups,
            'filters' => $filters,
            'agents' => SchemaCache::hasTable('call_center_users')
                ? DB::table('call_center_users')->orderBy('nom')->orderBy('prenoms')->get(['id', 'nom', 'prenoms'])
                : collect(),
        ]);
    }

    /** Charge en une requete par table les libelles des ids presents sur la page. */
    private function lookups($logs): array
    {
        $ids = [];
        foreach ($logs as $log) {
            foreach ([$log->avant, $log->apres, $log->details] as $values) {
                foreach ((array) $values as $field => $value) {
                    if (isset(self::LOOKUPS[$field]) && is_numeric($value)) {
                        $ids[$field][] = (int) $value;
                    }
                }
            }
        }

        $labels = [];
        foreach ($ids as $field => $values) {
            [$table, $column] = self::LOOKUPS[$field];
            if (SchemaCache::hasColumn($table, $column)) {
                $labels[$field] = DB::table($table)->whereIn('id', array_unique($values))->pluck($column, 'id')->all();
            }
        }

        return $labels;
    }
}
