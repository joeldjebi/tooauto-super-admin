@extends('call-centers.layout')

@php
    $fmt = fn ($n) => number_format((int) $n, 0, ',', ' ');
    $maxContacts = max(1, collect($timeline)->max('contacts'));
    $maxPaiements = max(1, collect($timeline)->max('paiements'));
    $maxForfait = max(1, collect($payments['par_forfait'])->max('nombre'));
    $granularityLabel = ['jour' => 'Par jour', 'semaine' => 'Par semaine', 'mois' => 'Par mois'][$granularity];
    $rangeLabel = fn ($a, $b) => $a->isSameDay($b) ? 'le ' . $a->format('d/m/Y') : 'du ' . $a->format('d/m/Y') . ' au ' . $b->format('d/m/Y');
    // Ecart entre la periode choisie et la periode comparee : valeur, pourcentage et sens.
    $delta = function ($current, $previous) {
        $diff = (int) $current - (int) $previous;
        $pct = (int) $previous > 0 ? round($diff * 100 / $previous) : null;

        return [
            'diff' => $diff,
            'text' => ($diff > 0 ? '+' : ($diff < 0 ? '−' : '')) . number_format(abs($diff), 0, ',', ' ') . ($pct !== null ? ' (' . ($pct > 0 ? '+' : ($pct < 0 ? '−' : '')) . abs($pct) . ' %)' : ''),
            'class' => $diff > 0 ? 'is-up' : ($diff < 0 ? 'is-down' : 'is-flat'),
        ];
    };
    $forfaitRows = collect($payments['par_forfait'])->keyBy('forfait');
    if ($comparison) {
        foreach ($comparison['payments']['par_forfait'] as $row) {
            $forfaitRows[$row['forfait']] = ($forfaitRows[$row['forfait']] ?? ['forfait' => $row['forfait'], 'nombre' => 0, 'montant' => 0]) + ['avant' => $row];
        }
    }
@endphp

@section('lead')
    {{ ucfirst($rangeLabel($from, $to)) }}{{ $comparison ? ', comparé ' . $rangeLabel($comparison['from'], $comparison['to']) : '' }}
@endsection

@section('content')
    @include('call-centers.reports.partials.styles')
    <style>
        .cc-s-bar { background: var(--cc-fill); border-radius: 4px; height: 8px; min-width: 60px; overflow: hidden; }
        .cc-s-bar span { border-radius: 4px; display: block; height: 100%; }
        .cc-s-bar .is-contacts { background: var(--cc-blue); }
        .cc-s-bar .is-paid { background: var(--cc-green, #34c759); }
        .cc-s-num { font-variant-numeric: tabular-nums; font-weight: 600; white-space: nowrap; }
        .cc-s-cell { align-items: center; display: grid; gap: 10px; grid-template-columns: 44px minmax(60px, 1fr); }
        .cc-s-compare { border-top: 1px solid var(--cc-separator); display: flex; flex-wrap: wrap; font-size: 12.5px; gap: 4px 8px; justify-content: space-between; margin-top: 10px; padding-top: 8px; }
        .cc-s-compare-label { color: var(--cc-label-3); }
        .cc-s-delta { border-radius: 999px; font-size: 12px; font-variant-numeric: tabular-nums; font-weight: 600; padding: 1px 8px; white-space: nowrap; }
        .cc-s-delta.is-up { background: rgba(52, 199, 89, .14); color: #1e8449; }
        .cc-s-delta.is-down { background: rgba(255, 59, 48, .12); color: #c0392b; }
        .cc-s-delta.is-flat { background: var(--cc-fill); color: var(--cc-label-2); }
    </style>

    {{-- Choix de la periode --}}
    <div class="cc-card mb-0">
        <form method="GET" class="cc-r-filters">
            <div>
                <label class="cc-field-label" for="cc-s-periode">Période</label>
                <select id="cc-s-periode" name="periode" class="form-control" onchange="document.querySelectorAll('[data-cc-custom]').forEach(function (el) { el.hidden = this.value !== 'personnalisee'; }, this)">
                    @foreach($periods as $key => $label)
                        <option value="{{ $key }}" {{ $period === $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div data-cc-custom {{ $period === 'personnalisee' ? '' : 'hidden' }}>
                <label class="cc-field-label" for="cc-s-du">Du</label>
                <input id="cc-s-du" type="date" name="du" class="form-control" value="{{ $from->toDateString() }}">
            </div>
            <div data-cc-custom {{ $period === 'personnalisee' ? '' : 'hidden' }}>
                <label class="cc-field-label" for="cc-s-au">Au</label>
                <input id="cc-s-au" type="date" name="au" class="form-control" value="{{ $to->toDateString() }}">
            </div>
            <div>
                <label class="cc-field-label" for="cc-s-comparer">Comparer à</label>
                <select id="cc-s-comparer" name="comparer" class="form-control" onchange="document.querySelectorAll('[data-cc-compare]').forEach(function (el) { el.hidden = this.value !== 'autre'; }, this)">
                    @foreach($comparisons as $key => $label)
                        <option value="{{ $key }}" {{ $compare === (string) $key ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div data-cc-compare {{ $compare === 'autre' ? '' : 'hidden' }}>
                <label class="cc-field-label" for="cc-s-cdu">Comparer du</label>
                <input id="cc-s-cdu" type="date" name="cdu" class="form-control" value="{{ $comparison && $compare === 'autre' ? $comparison['from']->toDateString() : request('cdu') }}">
            </div>
            <div data-cc-compare {{ $compare === 'autre' ? '' : 'hidden' }}>
                <label class="cc-field-label" for="cc-s-cau">au</label>
                <input id="cc-s-cau" type="date" name="cau" class="form-control" value="{{ $comparison && $compare === 'autre' ? $comparison['to']->toDateString() : request('cau') }}">
            </div>
            <div>
                <button type="submit" class="btn btn-primary w-100">Afficher</button>
            </div>
        </form>
        @if($compare === 'autre' && ! $comparison)
            <p class="cc-r-note mb-0">Choisissez les deux dates de la période à comparer.</p>
        @endif
    </div>

    {{-- Indicateurs --}}
    <div class="cc-r-tiles">
        <div class="cc-r-tile">
            <span class="cc-r-tile-label">Usagers contactés</span>
            <span class="cc-r-tile-value">{{ $fmt($contacts['total']) }}</span>
            <span class="cc-r-tile-hint">{{ $fmt($contacts['marques']) }} marqués « Déjà appelé » · {{ $fmt($contacts['journal']) }} via le journal des appels</span>
            @if($comparison)
                @php $d = $delta($contacts['total'], $comparison['contacts']['total']); @endphp
                <div class="cc-s-compare">
                    <span class="cc-s-compare-label">Avant : {{ $fmt($comparison['contacts']['total']) }}</span>
                    <span class="cc-s-delta {{ $d['class'] }}">{{ $d['text'] }}</span>
                </div>
            @endif
        </div>
        <div class="cc-r-tile">
            <span class="cc-r-tile-label">Forfaits payés</span>
            <span class="cc-r-tile-value">{{ $fmt($payments['total']) }}</span>
            <span class="cc-r-tile-hint">Paiements réussis sur la période</span>
            @if($comparison)
                @php $d = $delta($payments['total'], $comparison['payments']['total']); @endphp
                <div class="cc-s-compare">
                    <span class="cc-s-compare-label">Avant : {{ $fmt($comparison['payments']['total']) }}</span>
                    <span class="cc-s-delta {{ $d['class'] }}">{{ $d['text'] }}</span>
                </div>
            @endif
        </div>
        <div class="cc-r-tile">
            <span class="cc-r-tile-label">Montant encaissé</span>
            <span class="cc-r-tile-value">{{ $fmt($payments['montant']) }} <small style="font-size: 15px; font-weight: 600;">FCFA</small></span>
            <span class="cc-r-tile-hint">Forfaits payés sur la période</span>
            @if($comparison)
                @php $d = $delta($payments['montant'], $comparison['payments']['montant']); @endphp
                <div class="cc-s-compare">
                    <span class="cc-s-compare-label">Avant : {{ $fmt($comparison['payments']['montant']) . ' FCFA' }}</span>
                    <span class="cc-s-delta {{ $d['class'] }}">{{ $d['text'] }}</span>
                </div>
            @endif
        </div>
        <div class="cc-r-tile">
            <span class="cc-r-tile-label">Payés après un contact</span>
            <span class="cc-r-tile-value">{{ $fmt($payments['apres_contact']) }}</span>
            <span class="cc-r-tile-hint">{{ $partApresContact === null ? 'Aucun forfait payé' : $partApresContact . ' % des forfaits payés : usager déjà contacté par le call center' }}</span>
            @if($comparison)
                @php $d = $delta($payments['apres_contact'], $comparison['payments']['apres_contact']); @endphp
                <div class="cc-s-compare">
                    <span class="cc-s-compare-label">Avant : {{ $fmt($comparison['payments']['apres_contact']) }}</span>
                    <span class="cc-s-delta {{ $d['class'] }}">{{ $d['text'] }}</span>
                </div>
            @endif
        </div>
    </div>

    <div class="cc-r-two">
        {{-- Evolution --}}
        <div class="cc-card mb-0">
            <div class="cc-card-header">
                <div>
                    <h5 class="cc-card-title">Évolution</h5>
                    <p class="cc-card-subtitle">{{ $granularityLabel }} sur la période choisie.</p>
                </div>
            </div>
            <div class="cc-table-wrap">
                <table class="table cc-table cc-r-table">
                    <thead>
                        <tr>
                            <th>Période</th>
                            <th>Usagers contactés</th>
                            <th>Forfaits payés</th>
                            <th style="text-align: right;">Montant</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach(array_reverse($timeline) as $row)
                            <tr>
                                <td data-label="Période" style="white-space: nowrap;">{{ $row['label'] }}</td>
                                <td data-label="Usagers contactés">
                                    <div class="cc-s-cell">
                                        <span class="cc-s-num">{{ $fmt($row['contacts']) }}</span>
                                        <div class="cc-s-bar"><span class="is-contacts" style="width: {{ round($row['contacts'] * 100 / $maxContacts) }}%;"></span></div>
                                    </div>
                                </td>
                                <td data-label="Forfaits payés">
                                    <div class="cc-s-cell">
                                        <span class="cc-s-num">{{ $fmt($row['paiements']) }}</span>
                                        <div class="cc-s-bar"><span class="is-paid" style="width: {{ round($row['paiements'] * 100 / $maxPaiements) }}%;"></span></div>
                                    </div>
                                </td>
                                <td data-label="Montant" style="text-align: right;" class="cc-s-num">{{ $row['montant'] ? $fmt($row['montant']) . ' FCFA' : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Repartition par forfait --}}
        <div class="cc-card mb-0">
            <div class="cc-card-header">
                <div>
                    <h5 class="cc-card-title">Forfaits payés par forfait</h5>
                    <p class="cc-card-subtitle">Nombre de paiements réussis et montant encaissé{{ $comparison ? ', comparés à la seconde période' : '' }}.</p>
                </div>
            </div>
            @if($forfaitRows->isEmpty())
                <div class="cc-empty-state">
                    @include('call-centers.partials.icon', ['name' => 'empty'])
                    <strong>Aucun forfait payé</strong>
                    <span>Aucun paiement réussi sur {{ $comparison ? 'ces périodes' : 'cette période' }}.</span>
                </div>
            @else
                <div class="cc-r-hbars">
                    @foreach($forfaitRows as $forfait)
                        <div>
                            <div class="cc-r-hbar-head">
                                <span>{{ $forfait['forfait'] }}</span>
                                <span class="cc-s-num">{{ $fmt($forfait['nombre']) }} · {{ $fmt($forfait['montant']) }} FCFA</span>
                            </div>
                            <div class="cc-r-hbar-track"><div class="cc-r-hbar-fill" style="width: {{ round($forfait['nombre'] * 100 / $maxForfait) }}%;"></div></div>
                            @if($comparison)
                                @php $avant = $forfait['avant'] ?? ['nombre' => 0, 'montant' => 0]; $d = $delta($forfait['nombre'], $avant['nombre']); @endphp
                                <div class="cc-r-sub mt-1">
                                    Avant : {{ $fmt($avant['nombre']) }} · {{ $fmt($avant['montant']) }} FCFA
                                    <span class="cc-s-delta {{ $d['class'] }} ml-1">{{ $d['text'] }}</span>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
            <p class="cc-r-note">
                Usager contacté : appel enregistré dans le journal ou usager marqué « Déjà appelé » pendant la période (compté une seule fois).
                Forfait payé : paiement au statut « réussi » ; les paiements en attente ou échoués ne sont pas comptés.
            </p>
        </div>
    </div>
@endsection
