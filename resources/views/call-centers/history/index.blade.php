@extends('call-centers.layout')

@php
    use App\Support\CallCenterActionLog;
    $activeFilters = collect($filters)->filter(fn ($value) => filled($value))->count();
    $actionTones = [
        'creation' => 'success', 'modification' => 'info', 'suppression' => 'danger',
        'activation' => 'success', 'desactivation' => 'secondary', 'affichage' => 'success', 'masquage' => 'secondary',
    ];
    $formatValue = function (string $field, $value) use ($lookups) {
        if ($value === null || $value === '') {
            return '—';
        }
        if ($field === 'statut') {
            return (string) $value === '1' ? 'Actif' : 'Inactif';
        }
        if (in_array($field, ['is_visible', 'is_whatsapp'], true)) {
            return (string) $value === '1' ? 'Oui' : 'Non';
        }
        if (isset($lookups[$field][(int) $value])) {
            return $lookups[$field][(int) $value] . ' (#' . $value . ')';
        }
        if ($field === 'image') {
            return basename((string) $value);
        }

        return \Illuminate\Support\Str::limit(is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE), 140);
    };
@endphp

@section('lead', "Toutes les modifications faites par les agents sur les annonces et les articles : qui, quand, avant et après.")

@section('content')
    <style>
        .cc-diff { list-style: none; margin: 0; padding: 0; font-size: 13px; }
        .cc-diff li + li { margin-top: 4px; }
        .cc-diff-field { color: var(--cc-label-2); font-weight: 600; }
        .cc-diff-old { color: #c0392b; text-decoration: line-through; }
        .cc-diff-new { color: #1e8449; }
    </style>

    <div class="cc-card">
        <div class="cc-card-header">
            <div>
                <h5 class="cc-card-title">Modifications enregistrées</h5>
                <p class="cc-card-subtitle">Chaque action des agents est historisée avec l'état avant et après.</p>
            </div>
            @if($logs)
                <span class="cc-count">{{ number_format($logs->total(), 0, ',', ' ') }} modification(s)</span>
            @endif
        </div>

        <form method="GET" class="cc-filter-panel">
            @if(filled($filters['cible_id'] ?? null))
                <input type="hidden" name="cible_id" value="{{ $filters['cible_id'] }}">
            @endif
            <div class="cc-filter-head">
                <span>
                    Filtres
                    @if($activeFilters > 0)
                        <span class="cc-filter-count">{{ $activeFilters }} actif(s)</span>
                    @endif
                </span>
                @if($activeFilters > 0)
                    <a href="{{ url()->current() }}">Tout effacer</a>
                @endif
            </div>
            <div class="cc-filter-grid">
                <div>
                    <label class="cc-field-label">Élément</label>
                    <input type="text" name="search" class="form-control cc-input-search" value="{{ $filters['search'] ?? '' }}" placeholder="Libellé de l'annonce ou de l'article">
                </div>
                <div>
                    <label class="cc-field-label">Type</label>
                    <select name="cible_type" class="form-control">
                        <option value="">Tous</option>
                        @foreach(CallCenterActionLog::CIBLES as $key => $label)
                            <option value="{{ $key }}" {{ ($filters['cible_type'] ?? '') === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="cc-field-label">Action</label>
                    <select name="action" class="form-control">
                        <option value="">Toutes</option>
                        @foreach(CallCenterActionLog::ACTIONS as $key => $label)
                            <option value="{{ $key }}" {{ ($filters['action'] ?? '') === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="cc-field-label">Agent</label>
                    <select name="agent_id" class="form-control">
                        <option value="">Tous</option>
                        @foreach($agents as $agent)
                            <option value="{{ $agent->id }}" {{ (string) ($filters['agent_id'] ?? '') === (string) $agent->id ? 'selected' : '' }}>{{ trim($agent->prenoms . ' ' . $agent->nom) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="cc-field-label">Du</label>
                    <input type="date" name="date_from" class="form-control" value="{{ $filters['date_from'] ?? '' }}">
                </div>
                <div>
                    <label class="cc-field-label">Au</label>
                    <input type="date" name="date_to" class="form-control" value="{{ $filters['date_to'] ?? '' }}">
                </div>
            </div>
            <div class="cc-filter-actions">
                <button type="submit" class="btn btn-primary">
                    @include('call-centers.partials.icon', ['name' => 'search'])
                    Filtrer
                </button>
                @if(filled($filters['cible_id'] ?? null))
                    <span class="cc-filter-chip">Élément #{{ $filters['cible_id'] }}</span>
                @endif
            </div>
        </form>

        @if(! $available)
            <div class="alert alert-warning mb-0">L'historique n'est pas encore installé : jouez les migrations <code>call_center_action_logs</code>. Tant qu'il ne l'est pas, aucune modification n'est possible.</div>
        @elseif($logs->count() === 0)
            <div class="cc-empty-state">
                @include('call-centers.partials.icon', ['name' => 'empty'])
                <strong>Aucune modification</strong>
                <span>{{ $activeFilters > 0 ? 'Aucune modification ne correspond à ces filtres.' : 'Les modifications faites par les agents apparaîtront ici.' }}</span>
            </div>
        @else
            <div class="cc-table-wrap">
                <table class="table table-hover cc-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Agent</th>
                            <th>Action</th>
                            <th>Élément</th>
                            <th>Détail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($logs as $log)
                            @php
                                $createdAt = \Carbon\Carbon::parse($log->created_at);
                                $avant = (array) ($log->avant ?? []);
                                $apres = (array) ($log->apres ?? []);
                                // Creation / suppression : on montre l'instantane complet ; sinon les seuls champs modifies.
                                $fields = collect(array_keys($avant + $apres))
                                    ->filter(fn ($field) => array_key_exists($field, CallCenterActionLog::FIELDS))
                                    ->values();
                                $agentName = trim(($log->agent_prenoms ?? '') . ' ' . ($log->agent_nom ?? '')) ?: 'Agent #' . $log->call_center_user_id;
                            @endphp
                            <tr>
                                <td data-label="Date" style="white-space: nowrap;">{{ $createdAt->format('d/m/Y H:i') }}</td>
                                <td data-label="Agent">
                                    {{ $agentName }}
                                    @if($log->ip)
                                        <div class="cc-muted" style="font-size: 12px;">{{ $log->ip }}</div>
                                    @endif
                                </td>
                                <td data-label="Action">
                                    <span class="badge badge-{{ $actionTones[$log->action] ?? 'light' }}"><span class="cc-dot"></span>{{ CallCenterActionLog::ACTIONS[$log->action] ?? $log->action }}</span>
                                </td>
                                <td data-label="Élément" style="min-width: 180px;">
                                    <a href="{{ route('call-center.historique', ['cible_type' => $log->cible_type, 'cible_id' => $log->cible_id]) }}">{{ $log->cible_libelle ?: '#' . $log->cible_id }}</a>
                                    <div class="cc-muted" style="font-size: 12px;">{{ CallCenterActionLog::CIBLES[$log->cible_type] ?? $log->cible_type }} #{{ $log->cible_id }}</div>
                                </td>
                                <td data-label="Détail" style="min-width: 260px;">
                                    @if($fields->isEmpty())
                                        <span class="cc-muted">&mdash;</span>
                                    @else
                                        <ul class="cc-diff">
                                            @foreach($fields as $field)
                                                <li>
                                                    <span class="cc-diff-field">{{ CallCenterActionLog::FIELDS[$field] }} :</span>
                                                    @if($log->action === 'creation')
                                                        <span class="cc-diff-new">{{ $formatValue($field, $apres[$field] ?? null) }}</span>
                                                    @elseif($log->action === 'suppression')
                                                        <span>{{ $formatValue($field, $avant[$field] ?? null) }}</span>
                                                    @else
                                                        <span class="cc-diff-old">{{ $formatValue($field, $avant[$field] ?? null) }}</span>
                                                        &rarr;
                                                        <span class="cc-diff-new">{{ $formatValue($field, $apres[$field] ?? null) }}</span>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if(!empty($log->details['etablissement_id']))
                                        <div class="cc-muted" style="font-size: 12px;">Établissement : {{ $formatValue('etablissement_id', $log->details['etablissement_id']) }}</div>
                                    @endif
                                    @if(!empty($log->details['etablissements_retires']))
                                        <div class="cc-muted" style="font-size: 12px;">Retirée de {{ count($log->details['etablissements_retires']) }} établissement(s)</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div>
                {{ $logs->links('call-centers.partials.pagination') }}
            </div>
        @endif
    </div>
@endsection
