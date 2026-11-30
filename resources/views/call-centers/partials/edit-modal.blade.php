{{--
    Fenetre de modification generique (annonces, annonces concessionnaires).
    $editForm = ['title' => ..., 'action_base' => url(...), 'fields' => [['name', 'label', 'type' => text|textarea|select|checkbox|image, 'options', 'required']]]
    Ouverture : bouton data-cc-edit='{"action": "...", "values": {...}, "image_url": "..."}'.
--}}
@php
    // Valeur renvoyee par le navigateur apres une erreur de validation : seule une URL de cette liste est acceptee.
    $editOldAction = (string) old('_edit_action', '');
    if (! preg_match('#^' . preg_quote($editForm['action_base'], '#') . '/\d+$#', $editOldAction)) {
        $editOldAction = '';
    }
    $editReopen = $editOldAction !== '';
@endphp
<dialog class="cc-log-dialog" id="cc-edit-dialog" aria-labelledby="cc-edit-title">
    <form method="POST" enctype="multipart/form-data" action="{{ $editOldAction }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="_edit_action" value="{{ $editOldAction }}">
        <div class="cc-log-head">
            <div>
                <h5 id="cc-edit-title">{{ $editForm['title'] }}</h5>
                <p>Chaque modification est historisée avec votre nom.</p>
            </div>
            <button type="button" class="cc-log-close" data-cc-edit-close aria-label="Fermer">&times;</button>
        </div>
        <div class="cc-log-body">
            @if($editReopen && $errors->any())
                <div class="alert alert-danger py-2" data-cc-edit-errors>
                    @foreach($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            @foreach($editForm['fields'] as $field)
                @php
                    $fieldId = 'cc-edit-' . $field['name'];
                    $oldValue = $editReopen ? old($field['name']) : null;
                @endphp
                <div class="cc-log-group">
                    @switch($field['type'])
                        @case('textarea')
                            <label for="{{ $fieldId }}">{{ $field['label'] }}</label>
                            <textarea id="{{ $fieldId }}" name="{{ $field['name'] }}" class="form-control" rows="4" maxlength="5000" {{ !empty($field['required']) ? 'required' : '' }}>{{ $oldValue }}</textarea>
                            @break
                        @case('select')
                            <label for="{{ $fieldId }}">{{ $field['label'] }}</label>
                            <select id="{{ $fieldId }}" name="{{ $field['name'] }}" class="form-control">
                                <option value="">&mdash;</option>
                                @foreach($field['options'] as $option)
                                    <option value="{{ $option['value'] }}" {{ (string) $oldValue === (string) $option['value'] ? 'selected' : '' }}>{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                            @break
                        @case('checkbox')
                            <label class="d-flex align-items-center mb-0" style="gap: 8px; text-transform: none; font-size: 14px; font-weight: 500;">
                                <input type="checkbox" id="{{ $fieldId }}" name="{{ $field['name'] }}" value="1" {{ $oldValue ? 'checked' : '' }}>
                                {{ $field['label'] }}
                            </label>
                            @break
                        @case('image')
                            <label for="{{ $fieldId }}">{{ $field['label'] }}</label>
                            <img alt="" class="cc-article-thumb mb-2" data-cc-edit-preview hidden>
                            <input type="file" id="{{ $fieldId }}" name="{{ $field['name'] }}" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp">
                            <small class="cc-muted">Laissez vide pour garder l'image actuelle. JPG, PNG, GIF ou WEBP, 2 Mo maximum.</small>
                            @break
                        @default
                            <label for="{{ $fieldId }}">{{ $field['label'] }}</label>
                            <input type="text" id="{{ $fieldId }}" name="{{ $field['name'] }}" class="form-control" maxlength="255" value="{{ $oldValue }}" {{ !empty($field['required']) ? 'required' : '' }}>
                    @endswitch
                </div>
            @endforeach
        </div>
        <div class="cc-log-foot">
            <button type="button" class="btn btn-plain" data-cc-edit-close>Annuler</button>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>
</dialog>
<script>
    (function () {
        var dialog = document.getElementById('cc-edit-dialog');
        if (!dialog || typeof dialog.showModal !== 'function') return;
        var form = dialog.querySelector('form');
        var actionField = form.querySelector('input[name="_edit_action"]');
        var preview = dialog.querySelector('[data-cc-edit-preview]');
        var fileInput = dialog.querySelector('input[type="file"]');

        function open(data) {
            form.reset();
            form.action = data.action;
            actionField.value = data.action;
            var errors = dialog.querySelector('[data-cc-edit-errors]');
            if (errors) errors.remove();
            Object.keys(data.values || {}).forEach(function (name) {
                var input = form.elements[name];
                if (!input) return;
                var value = data.values[name];
                if (input.type === 'checkbox') {
                    input.checked = String(value) === '1';
                    return;
                }
                value = value === null || value === undefined ? '' : String(value);
                // Valeur absente de la liste (reference supprimee) : on la garde pour ne pas l'effacer par erreur.
                if (input.tagName === 'SELECT' && value !== '' && !Array.prototype.some.call(input.options, function (o) { return o.value === value; })) {
                    input.add(new Option('#' + value + ' (introuvable)', value));
                }
                input.value = value;
            });
            if (preview) {
                preview.hidden = !data.image_url;
                if (data.image_url) preview.src = data.image_url;
            }
            dialog.showModal();
        }

        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-cc-edit]');
            if (button) {
                open(JSON.parse(button.getAttribute('data-cc-edit')));
                return;
            }
            if (event.target.closest('[data-cc-edit-close]') || event.target === dialog) dialog.close();
        });

        if (fileInput && preview) {
            fileInput.addEventListener('change', function () {
                var file = fileInput.files && fileInput.files[0];
                preview.hidden = !file;
                if (file) preview.src = URL.createObjectURL(file);
            });
        }

        @if($editReopen)
            dialog.showModal();
        @endif
    })();
</script>
