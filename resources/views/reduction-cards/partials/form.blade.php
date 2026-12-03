@php
    $selectedType = old('discount_type', optional($card)->discount_type ?? 'percentage');
    $avantages = array_values((array) old('avantages', optional($card)->avantages ?? []));
    if ($avantages === []) {
        $avantages = [''];
    }
@endphp

<div class="row">
    <div class="col-md-6">
        <div class="form-group">
            <label>Nom de la carte</label>
            <input type="text" name="name" class="form-control" value="{{ old('name', optional($card)->name) }}" required>
        </div>
    </div>
    <div class="col-md-6">
        <div class="form-group">
            <label>Forfait usager</label>
            <select name="forfait_usager_id" class="form-control" required>
                <option value="">Sélectionner</option>
                @foreach($forfait_usagers as $forfait)
                    <option value="{{ $forfait->id }}" {{ (string) old('forfait_usager_id', optional($card)->forfait_usager_id) === (string) $forfait->id ? 'selected' : '' }}>
                        {{ $forfait->libelle }} - {{ $forfait->duree }} mois
                    </option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="col-md-6">
        <div class="form-group">
            <label>Type de réduction</label>
            <select name="discount_type" class="form-control" required>
                <option value="percentage" {{ $selectedType === 'percentage' ? 'selected' : '' }}>Pourcentage</option>
                <option value="fixed" {{ $selectedType === 'fixed' ? 'selected' : '' }}>Montant fixe</option>
            </select>
        </div>
    </div>
    <div class="col-md-6">
        <div class="form-group">
            <label>Valeur de la réduction</label>
            <input type="number" step="0.01" min="0" name="discount_value" class="form-control" value="{{ old('discount_value', optional($card)->discount_value) }}" required>
        </div>
    </div>
    <div class="col-md-12">
        <div class="form-group">
            <label>Description</label>
            <textarea name="description" class="form-control" rows="3">{{ old('description', optional($card)->description) }}</textarea>
        </div>
    </div>
    <div class="col-md-12">
        <div class="form-group" data-avantages>
            <label>Avantages de la carte</label>
            <div data-avantages-list>
                @foreach($avantages as $avantage)
                    <div class="input-group mb-2" data-avantage-row>
                        <input type="text" name="avantages[]" class="form-control" maxlength="255" value="{{ $avantage }}" placeholder="Ex. : -10 % sur le lavage complet">
                        <div class="input-group-append">
                            <button type="button" class="btn btn-outline-danger" data-avantage-remove title="Retirer cet avantage">&times;</button>
                        </div>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary" data-avantage-add>+ Ajouter un avantage</button>
            <small class="form-text text-muted">Un avantage par ligne. Les lignes vides sont ignorées.</small>
        </div>
    </div>
    <div class="col-md-12">
        <div class="form-group">
            <label class="checkbox checkbox-primary">
                <input type="checkbox" name="statut" value="1" {{ (int) old('statut', optional($card)->statut ?? 1) === 1 ? 'checked' : '' }}>
                <span>Carte active</span>
                <span class="checkmark"></span>
            </label>
        </div>
    </div>
</div>

@once
    <script>
        // Avantages : ajout / retrait de lignes (partage par les fenetres de creation et de modification).
        document.addEventListener('click', function (event) {
            var add = event.target.closest('[data-avantage-add]');
            if (add) {
                var list = add.closest('[data-avantages]').querySelector('[data-avantages-list]');
                var row = list.querySelector('[data-avantage-row]').cloneNode(true);
                row.querySelector('input').value = '';
                list.appendChild(row);
                row.querySelector('input').focus();
                return;
            }

            var remove = event.target.closest('[data-avantage-remove]');
            if (remove) {
                var current = remove.closest('[data-avantage-row]');
                if (current.parentNode.querySelectorAll('[data-avantage-row]').length > 1) {
                    current.remove();
                } else {
                    current.querySelector('input').value = '';
                }
            }
        });
    </script>
@endonce
