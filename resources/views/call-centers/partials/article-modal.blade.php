{{--
    Fenetre d'ajout / de modification d'un article. Reprend le style de la fenetre "Enregistrer un appel".
    Ajout : bouton [data-cc-article-new]. Modification : bouton data-cc-article='{"action": "...", "libelle": "...", ...}'.
--}}
@php
    $articleOld = session()->hasOldInput('libelle');
    // Valeur renvoyee par le navigateur : on n'accepte qu'une URL d'article de cet etablissement.
    $articleOldAction = (string) old('_article_action', '');
    $articleActionBase = url('call-center/etablissements/' . $articleEtablissementId . '/articles/');
    if (! preg_match('#^' . preg_quote($articleActionBase, '#') . '/\d+$#', $articleOldAction)) {
        $articleOldAction = '';
    }
    $articleEditing = $articleOld && old('_method') === 'PUT' && $articleOldAction !== '';
@endphp
<dialog class="cc-log-dialog" id="cc-article-dialog" aria-labelledby="cc-article-title">
    <form method="POST" enctype="multipart/form-data" action="{{ $articleEditing ? $articleOldAction : route('call-center.etablissements.articles.store', $articleEtablissementId) }}" data-store-action="{{ route('call-center.etablissements.articles.store', $articleEtablissementId) }}">
        @csrf
        <input type="hidden" name="_method" value="{{ $articleEditing ? 'PUT' : 'POST' }}">
        <input type="hidden" name="_article_action" value="{{ $articleOldAction }}">
        <div class="cc-log-head">
            <div>
                <h5 id="cc-article-title">{{ $articleEditing ? "Modifier l'article" : 'Ajouter un article' }}</h5>
                <p>Visible par les usagers sur la fiche de l'établissement.</p>
            </div>
            <button type="button" class="cc-log-close" data-cc-article-close aria-label="Fermer">&times;</button>
        </div>
        <div class="cc-log-body">
            @if($articleOld && $errors->any())
                <div class="alert alert-danger py-2">
                    @foreach($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif
            <div class="cc-log-group">
                <label for="cc-article-libelle">Libellé</label>
                <input type="text" id="cc-article-libelle" name="libelle" class="form-control" maxlength="255" required value="{{ old('libelle') }}">
            </div>
            <div class="cc-log-group">
                <label for="cc-article-description">Description</label>
                <textarea id="cc-article-description" name="description" class="form-control" rows="4" maxlength="5000" required>{{ old('description') }}</textarea>
            </div>
            <div class="cc-log-group">
                <label for="cc-article-amount">Montant (facultatif)</label>
                <input type="text" id="cc-article-amount" name="amount" class="form-control" maxlength="255" value="{{ old('amount') }}" placeholder="Ex. 15 000">
            </div>
            <div class="cc-log-group">
                <label for="cc-article-image">Image</label>
                <img id="cc-article-preview" alt="" class="cc-article-thumb mb-2" hidden>
                <input type="file" id="cc-article-image" name="image" class="form-control" accept="image/jpeg,image/png,image/gif,image/webp">
                <small class="cc-muted" id="cc-article-image-help">JPG, PNG, GIF ou WEBP, 2 Mo maximum. Obligatoire pour un nouvel article.</small>
            </div>
        </div>
        <div class="cc-log-foot">
            <button type="button" class="btn btn-plain" data-cc-article-close>Annuler</button>
            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </div>
    </form>
</dialog>
<script>
    (function () {
        var dialog = document.getElementById('cc-article-dialog');
        if (!dialog || typeof dialog.showModal !== 'function') return;
        var form = dialog.querySelector('form');
        var method = form.querySelector('input[name="_method"]');
        var actionField = form.querySelector('input[name="_article_action"]');
        var title = document.getElementById('cc-article-title');
        var image = document.getElementById('cc-article-image');
        var help = document.getElementById('cc-article-image-help');
        var preview = document.getElementById('cc-article-preview');

        function open(data) {
            var editing = !!data;
            form.reset();
            form.action = editing ? data.action : form.getAttribute('data-store-action');
            method.value = editing ? 'PUT' : 'POST';
            actionField.value = editing ? data.action : '';
            title.textContent = editing ? "Modifier l'article" : 'Ajouter un article';
            form.libelle.value = editing ? (data.libelle || '') : '';
            form.description.value = editing ? (data.description || '') : '';
            form.amount.value = editing ? (data.amount || '') : '';
            image.required = !editing;
            help.textContent = editing
                ? "Laissez vide pour garder l'image actuelle. JPG, PNG, GIF ou WEBP, 2 Mo maximum."
                : 'JPG, PNG, GIF ou WEBP, 2 Mo maximum.';
            preview.hidden = !(editing && data.image_url);
            if (editing && data.image_url) preview.src = data.image_url;
            var alert = dialog.querySelector('.alert');
            if (alert) alert.remove();
            dialog.showModal();
        }

        document.addEventListener('click', function (event) {
            if (event.target.closest('[data-cc-article-new]')) {
                open(null);
                return;
            }
            var edit = event.target.closest('[data-cc-article]');
            if (edit) {
                open(JSON.parse(edit.getAttribute('data-cc-article')));
                return;
            }
            if (event.target.closest('[data-cc-article-close]') || event.target === dialog) dialog.close();
        });

        image.addEventListener('change', function () {
            var file = image.files && image.files[0];
            preview.hidden = !file;
            if (file) preview.src = URL.createObjectURL(file);
        });

        // Erreur de validation : on rouvre la fenetre avec la saisie de l'agent.
        @if($articleOld)
            image.required = method.value !== 'PUT';
            dialog.showModal();
        @endif
    })();
</script>
