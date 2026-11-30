{{--
    Boutons de gestion d'une ligne (colonne "Gérer") : annonces, annonces concessionnaires,
    visibilite des annonces etablissements et articles.
--}}
@php
    $isActive = (string) ($item->statut ?? '') === '1';
@endphp
<div class="cc-manage">
    @switch($menu ?? '')
        @case('call-center-annonces')
        @case('call-center-annonce-concessionnaires')
            @php
                $prefix = ($menu === 'call-center-annonces') ? 'call-center.annonces' : 'call-center.annonce-concessionnaires';
            @endphp
            @if(!empty($item->row_id))
                <form action="{{ route($prefix . '.statut', $item->row_id) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-sm {{ $isActive ? 'btn-outline-secondary' : 'btn-outline-success' }}">{{ $isActive ? 'Désactiver' : 'Activer' }}</button>
                </form>
                <form action="{{ route($prefix . '.destroy', $item->row_id) }}" method="POST" onsubmit="return confirm('Supprimer définitivement cette annonce ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                </form>
            @endif
            @break

        @case('call-center-annonce-etablissements')
            @if(!empty($item->row_id))
                @php $isVisible = (string) ($item->is_visible ?? '') === '1'; @endphp
                <form action="{{ route('call-center.annonce-etablissements.visibilite', $item->row_id) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn btn-sm {{ $isVisible ? 'btn-outline-secondary' : 'btn-outline-success' }}">{{ $isVisible ? 'Masquer' : 'Afficher' }}</button>
                </form>
            @endif
            @break

        @case('call-center-etablissements')
            @if(!empty($articleEtablissementId) && !empty($item->row_id))
                <button type="button" class="btn btn-sm btn-outline-primary" data-cc-article="{{ json_encode([
                    'action' => route('call-center.etablissements.articles.update', [$articleEtablissementId, $item->row_id]),
                    'libelle' => $item->libelle ?? '',
                    'description' => $item->description ?? '',
                    'amount' => $item->amount ?? '',
                    'image_url' => $item->image_url ?? null,
                ]) }}">Modifier</button>
                <form action="{{ route('call-center.etablissements.articles.destroy', [$articleEtablissementId, $item->row_id]) }}" method="POST" onsubmit="return confirm('Supprimer définitivement cet article ?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                </form>
            @endif
            @break
    @endswitch
</div>
