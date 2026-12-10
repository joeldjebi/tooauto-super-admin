<?php

namespace App\Http\Controllers;

use App\Services\WasabiService;
use App\Support\CallCenterActionLog;
use App\Support\SchemaCache;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Gestion des contenus depuis l'espace call center : annonces, annonces concessionnaires,
 * visibilite des annonces sur les etablissements et articles des etablissements.
 *
 * Tout est historise : chaque modification et sa ligne d'historique (agent, avant, apres) sont ecrites
 * dans la meme transaction. Si l'historique ne peut pas etre ecrit, la modification est annulee.
 */
class CallCenterContentController extends Controller
{
    private const COUNT_VERSION_KEY = 'call_center.count_version';
    private const ARTICLE_IMAGE_DIRECTORY = 'articles/image';
    private const ANNONCE_IMAGE_DIRECTORY = 'images/annonce';
    private const HISTORY_UNAVAILABLE = "Modification impossible : l'historique des modifications n'est pas encore installé (migrations à jouer).";

    /** Champs modifiables (colonne => regles). Les colonnes absentes du schema sont ignorees. */
    private const ANNONCE_FIELDS = [
        'libelle' => ['required', 'string', 'max:255'],
        'description' => ['nullable', 'string', 'max:5000'],
        'marque_id' => ['nullable', 'integer', 'fk:marques'],
        'type_de_piece_id' => ['nullable', 'integer', 'fk:type_de_pieces'],
        'modele' => ['nullable', 'string', 'max:255'],
        'mobile' => ['nullable', 'string', 'max:30'],
        'is_whatsapp' => ['boolean'],
    ];

    private const ANNONCE_CONCESSIONNAIRE_FIELDS = [
        'type_de_demande_id' => ['nullable', 'integer', 'fk:type_de_demandes'],
        'type_de_vehicule_id' => ['nullable', 'integer', 'fk:type_de_vehicules'],
        'type_de_piece_id' => ['nullable', 'integer', 'fk:type_de_pieces'],
        'marque_id' => ['nullable', 'integer', 'fk:marques'],
        'modele' => ['nullable', 'string', 'max:255'],
    ];

    private const ARTICLE_FIELDS = [
        'libelle' => ['required', 'string', 'max:255'],
        'description' => ['required', 'string', 'max:5000'],
        'amount' => ['nullable', 'string', 'max:255'],
    ];

    private const IMAGE_RULES = ['image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'];

    public function __construct(private WasabiService $wasabiService)
    {
    }

    /* ---------------------------------------------------------------- Annonces */

    public function updateAnnonce(Request $request, int $annonce): RedirectResponse
    {
        return $this->updateRecord($request, 'annonces', $annonce, 'annonce', 'Annonce', self::ANNONCE_FIELDS, self::ANNONCE_IMAGE_DIRECTORY);
    }

    public function toggleAnnonce(int $annonce): RedirectResponse
    {
        return $this->toggleStatut('annonces', $annonce, 'annonce', 'Annonce');
    }

    public function destroyAnnonce(int $annonce): RedirectResponse
    {
        if (! CallCenterActionLog::available()) {
            return $this->fail(self::HISTORY_UNAVAILABLE);
        }

        $row = DB::table('annonces')->where('id', $annonce)->first();

        if (! $row) {
            return $this->fail('Annonce introuvable.');
        }

        try {
            DB::transaction(function () use ($row, $annonce) {
                $links = SchemaCache::hasTable('annonce_etablissements')
                    ? DB::table('annonce_etablissements')->where('annonce_id', $annonce)->pluck('etablissement_id')->unique()->values()->all()
                    : [];

                if ($links !== []) {
                    DB::table('annonce_etablissements')->where('annonce_id', $annonce)->delete();
                }

                DB::table('annonces')->where('id', $annonce)->delete();

                CallCenterActionLog::record('suppression', 'annonce', $annonce, $this->annonceLabel($row), (array) $row, null, $links !== [] ? ['etablissements_retires' => $links] : []);
            });
        } catch (QueryException $exception) {
            return $this->fail("L'annonce est liée à d'autres données et ne peut pas être supprimée. Désactivez-la plutôt.");
        }

        // Comme l'API usager : l'image stockee sur Wasabi part avec l'annonce (apres validation de la suppression).
        $this->deleteRemoteFile($row->image ?? null);

        return $this->done('Annonce supprimée.');
    }

    /* ------------------------------------------------- Annonces concessionnaires */

    public function updateAnnonceConcessionnaire(Request $request, int $annonce): RedirectResponse
    {
        return $this->updateRecord($request, 'annonce_concessionnaires', $annonce, 'annonce_concessionnaire', 'Annonce concessionnaire', self::ANNONCE_CONCESSIONNAIRE_FIELDS);
    }

    public function toggleAnnonceConcessionnaire(int $annonce): RedirectResponse
    {
        return $this->toggleStatut('annonce_concessionnaires', $annonce, 'annonce_concessionnaire', 'Annonce concessionnaire');
    }

    public function destroyAnnonceConcessionnaire(int $annonce): RedirectResponse
    {
        if (! CallCenterActionLog::available()) {
            return $this->fail(self::HISTORY_UNAVAILABLE);
        }

        $row = DB::table('annonce_concessionnaires')->where('id', $annonce)->first();

        if (! $row) {
            return $this->fail('Annonce concessionnaire introuvable.');
        }

        try {
            DB::transaction(function () use ($row, $annonce) {
                DB::table('annonce_concessionnaires')->where('id', $annonce)->delete();
                CallCenterActionLog::record('suppression', 'annonce_concessionnaire', $annonce, $this->labelFor('annonce_concessionnaire', $row), (array) $row, null);
            });
        } catch (QueryException $exception) {
            return $this->fail("L'annonce est liée à d'autres données et ne peut pas être supprimée. Désactivez-la plutôt.");
        }

        return $this->done('Annonce concessionnaire supprimée.');
    }

    /* --------------------------------------------------- Annonces etablissements */

    public function toggleAnnonceEtablissement(int $lien): RedirectResponse
    {
        if (! CallCenterActionLog::available()) {
            return $this->fail(self::HISTORY_UNAVAILABLE);
        }

        $link = DB::table('annonce_etablissements')->where('id', $lien)->first(['annonce_id', 'etablissement_id', 'is_visible']);

        if (! $link) {
            return $this->fail('Annonce introuvable pour cet établissement.');
        }

        $visible = ! (bool) $link->is_visible;

        DB::transaction(function () use ($link, $visible) {
            // La table contient des doublons (meme annonce, meme etablissement) : on aligne toutes les lignes
            // de la paire, comme updateExistingPivot() dans l'espace etablissement.
            $updated = DB::table('annonce_etablissements')
                ->where('annonce_id', $link->annonce_id)
                ->where('etablissement_id', $link->etablissement_id)
                ->update($this->touch('annonce_etablissements', ['is_visible' => $visible]));

            $annonceLibelle = DB::table('annonces')->where('id', $link->annonce_id)->value('libelle');
            $etablissementNom = DB::table('etablissements')->where('id', $link->etablissement_id)->value('name');

            CallCenterActionLog::record(
                $visible ? 'affichage' : 'masquage',
                'annonce_etablissement',
                (int) $link->annonce_id,
                trim(($annonceLibelle ?: 'Annonce #' . $link->annonce_id) . ' · ' . ($etablissementNom ?: 'Établissement #' . $link->etablissement_id)),
                ['is_visible' => (int) $link->is_visible],
                ['is_visible' => (int) $visible],
                ['etablissement_id' => (int) $link->etablissement_id, 'lignes_mises_a_jour' => $updated]
            );
        });

        return $this->done($visible ? "Annonce affichée pour l'établissement." : "Annonce masquée pour l'établissement.");
    }

    /* ----------------------------------------------------------------- Articles */

    public function storeArticle(Request $request, int $etablissement): RedirectResponse
    {
        if (! CallCenterActionLog::available()) {
            return $this->fail(self::HISTORY_UNAVAILABLE);
        }

        $owner = DB::table('etablissements')->where('id', $etablissement)->first(['id', 'professionnel_id']);

        if (! $owner) {
            return $this->fail('Établissement introuvable.');
        }

        $data = $request->validate(self::ARTICLE_FIELDS + ['image' => array_merge(['required'], self::IMAGE_RULES)]);
        $image = $this->wasabiService->uploadFile($request->file('image'), self::ARTICLE_IMAGE_DIRECTORY, 'article');

        $values = [
            'libelle' => $data['libelle'],
            'description' => $data['description'],
            'amount' => $data['amount'] ?? null,
            'image' => $image,
            'etablissement_id' => $etablissement,
            // created_by designe le compte pro proprietaire (meme valeur que l'espace etablissement).
            'created_by' => (int) ($owner->professionnel_id ?? 0),
        ];

        try {
            DB::transaction(function () use ($values) {
                $id = DB::table('articles')->insertGetId($values + ['created_at' => now(), 'updated_at' => now()]);
                CallCenterActionLog::record('creation', 'article', $id, $values['libelle'], null, $values);
            });
        } catch (\Throwable $exception) {
            $this->deleteRemoteFile($image);

            throw $exception;
        }

        return $this->done('Article ajouté.');
    }

    public function updateArticle(Request $request, int $etablissement, int $article): RedirectResponse
    {
        if (! DB::table('articles')->where('id', $article)->where('etablissement_id', $etablissement)->exists()) {
            return $this->fail('Article introuvable.');
        }

        return $this->updateRecord($request, 'articles', $article, 'article', 'Article', self::ARTICLE_FIELDS, self::ARTICLE_IMAGE_DIRECTORY, 'Article modifié.');
    }

    public function destroyArticle(int $etablissement, int $article): RedirectResponse
    {
        if (! CallCenterActionLog::available()) {
            return $this->fail(self::HISTORY_UNAVAILABLE);
        }

        $row = DB::table('articles')->where('id', $article)->where('etablissement_id', $etablissement)->first();

        if (! $row) {
            return $this->fail('Article introuvable.');
        }

        try {
            DB::transaction(function () use ($row, $article) {
                DB::table('articles')->where('id', $article)->delete();
                CallCenterActionLog::record('suppression', 'article', $article, $row->libelle ?? null, (array) $row, null);
            });
        } catch (QueryException $exception) {
            return $this->fail("L'article est lié à d'autres données et ne peut pas être supprimé.");
        }

        $this->deleteRemoteFile($row->image ?? null);

        return $this->done('Article supprimé.');
    }

    /* ------------------------------------------------------------ Usagers (CCA-01) */

    public function archiveUser(int $user): RedirectResponse
    {
        if (! CallCenterActionLog::available() || ! SchemaCache::hasColumn('users', 'call_center_archived_at')) {
            return $this->fail(self::HISTORY_UNAVAILABLE);
        }

        $row = DB::table('users')->where('id', $user)->first();

        if (! $row) {
            return $this->fail('Usager introuvable.');
        }

        if ($row->call_center_archived_at !== null) {
            return $this->fail('Cet usager est déjà archivé.');
        }

        if (! $this->wasContacted($row)) {
            return $this->fail("Un usager ne peut être archivé qu'après avoir été contacté (marqué « Déjà appelé » ou appel enregistré).");
        }

        $now = now();
        DB::transaction(function () use ($row, $now) {
            DB::table('users')->where('id', $row->id)->update([
                'call_center_archived_at' => $now,
                'call_center_archived_by' => (int) \Illuminate\Support\Facades\Auth::guard('call_center')->id(),
            ]);
            CallCenterActionLog::record('archivage', 'usager', (int) $row->id, $this->userLabel($row), ['call_center_archived_at' => null], ['call_center_archived_at' => $now->toDateTimeString()]);
        });

        return $this->done('Usager archivé. Il est maintenant dans l’onglet « Archivés ».');
    }

    public function unarchiveUser(int $user): RedirectResponse
    {
        if (! CallCenterActionLog::available() || ! SchemaCache::hasColumn('users', 'call_center_archived_at')) {
            return $this->fail(self::HISTORY_UNAVAILABLE);
        }

        $row = DB::table('users')->where('id', $user)->first();

        if (! $row || $row->call_center_archived_at === null) {
            return $this->fail('Usager introuvable dans les archives.');
        }

        DB::transaction(function () use ($row) {
            DB::table('users')->where('id', $row->id)->update(['call_center_archived_at' => null, 'call_center_archived_by' => null]);
            CallCenterActionLog::record('desarchivage', 'usager', (int) $row->id, $this->userLabel($row), ['call_center_archived_at' => (string) $row->call_center_archived_at], ['call_center_archived_at' => null]);
        });

        return $this->done('Usager désarchivé : il est de retour dans la liste des usagers.');
    }

    /** Contacte = marque "Deja appele" ou au moins un appel enregistre dans le journal. */
    private function wasContacted(object $user): bool
    {
        if ((string) ($user->call_center_deja_appele ?? '0') === '1') {
            return true;
        }

        return SchemaCache::hasTable('call_center_interactions')
            && DB::table('call_center_interactions')->where('cible_type', 'users')->where('cible_id', $user->id)->exists();
    }

    private function userLabel(object $user): string
    {
        return trim(($user->nom ?? '') . ' ' . ($user->prenoms ?? ''))
            ?: trim((string) ($user->name ?? ''))
            ?: trim((string) ($user->mobile ?? ''))
            ?: 'Usager #' . $user->id;
    }

    /* ------------------------------------------------------------------ Commun */

    /**
     * Mise a jour generique : valide les champs presents dans le schema, n'ecrit que ce qui change
     * et historise l'etat avant / apres des seuls champs modifies.
     */
    private function updateRecord(Request $request, string $table, int $id, string $cibleType, string $label, array $fields, ?string $imageDirectory = null, ?string $doneMessage = null): RedirectResponse
    {
        if (! CallCenterActionLog::available()) {
            return $this->fail(self::HISTORY_UNAVAILABLE);
        }

        $row = DB::table($table)->where('id', $id)->first();

        if (! $row) {
            return $this->fail("{$label} introuvable.");
        }

        $fields = array_filter($fields, fn ($rules, $column) => SchemaCache::hasColumn($table, $column), ARRAY_FILTER_USE_BOTH);
        $rules = array_map(fn ($columnRules) => $this->resolveRules($columnRules), $fields);
        $withImage = $imageDirectory !== null && SchemaCache::hasColumn($table, 'image');

        if ($withImage) {
            $rules['image'] = array_merge(['nullable'], self::IMAGE_RULES);
        }

        $data = $request->validate($rules, [], CallCenterActionLog::FIELDS);

        // Une cle etrangere inchangee est acceptee meme si la ligne referencee n'existe plus.
        foreach ($fields as $column => $columnRules) {
            $fk = collect($columnRules)->first(fn ($rule) => str_starts_with($rule, 'fk:'));
            $value = $data[$column] ?? null;
            if ($fk && $value !== null && (string) $value !== (string) ($row->{$column} ?? '')
                && ! DB::table(substr($fk, 3))->where('id', $value)->exists()) {
                return back()->withInput()->withErrors([$column => (CallCenterActionLog::FIELDS[$column] ?? $column) . ' : valeur inconnue.']);
            }
        }

        $changes = [];
        foreach (array_keys($fields) as $column) {
            $value = in_array('boolean', $fields[$column], true) ? (int) $request->boolean($column) : ($data[$column] ?? null);
            $value = is_string($value) ? trim($value) : $value;
            $value = $value === '' ? null : $value;

            if ((string) ($value ?? '') !== (string) ($row->{$column} ?? '')) {
                $changes[$column] = $value;
            }
        }

        $newImage = null;
        if ($withImage && $request->hasFile('image')) {
            $newImage = $this->wasabiService->uploadFile($request->file('image'), $imageDirectory, Str::before($cibleType, '_'));
            $changes['image'] = $newImage;
        }

        if ($changes === []) {
            return back()->with(['type' => 'alert-info', 'message' => 'Aucune modification à enregistrer.']);
        }

        $avant = array_intersect_key((array) $row, $changes);

        try {
            DB::transaction(function () use ($table, $id, $changes, $cibleType, $row, $avant) {
                DB::table($table)->where('id', $id)->update($this->touch($table, $changes));
                CallCenterActionLog::record('modification', $cibleType, $id, $this->labelFor($cibleType, (object) ($changes + (array) $row)), $avant, $changes);
            });
        } catch (\Throwable $exception) {
            $this->deleteRemoteFile($newImage);

            throw $exception;
        }

        if ($newImage !== null) {
            $this->deleteRemoteFile($row->image ?? null);
        }

        return $this->done($doneMessage ?? "{$label} modifiée.");
    }

    private function toggleStatut(string $table, int $id, string $cibleType, string $label): RedirectResponse
    {
        if (! CallCenterActionLog::available()) {
            return $this->fail(self::HISTORY_UNAVAILABLE);
        }

        $row = DB::table($table)->where('id', $id)->first();

        if (! $row) {
            return $this->fail("{$label} introuvable.");
        }

        $active = (string) $row->statut !== '1';

        DB::transaction(function () use ($table, $id, $active, $cibleType, $row) {
            DB::table($table)->where('id', $id)->update($this->touch($table, ['statut' => $active ? 1 : 0]));
            CallCenterActionLog::record($active ? 'activation' : 'desactivation', $cibleType, $id, $this->labelFor($cibleType, $row), ['statut' => $row->statut], ['statut' => $active ? 1 : 0]);
        });

        return $this->done($active ? "{$label} activée." : "{$label} désactivée.");
    }

    /** Remplace la regle interne "fk:table" (verifiee a part) et garde les regles Laravel. */
    private function resolveRules(array $rules): array
    {
        return array_values(array_filter($rules, fn ($rule) => ! str_starts_with($rule, 'fk:')));
    }

    private function labelFor(string $cibleType, object $row): string
    {
        return match ($cibleType) {
            'annonce' => $this->annonceLabel($row),
            'annonce_concessionnaire' => trim(implode(' ', array_filter([
                DB::table('marques')->where('id', $row->marque_id ?? 0)->value('libelle'),
                $row->modele ?? null,
            ]))) ?: 'Annonce concessionnaire #' . $row->id,
            default => (string) (($row->libelle ?? null) ?: ucfirst(str_replace('_', ' ', $cibleType)) . ' #' . $row->id),
        };
    }

    private function annonceLabel(object $row): string
    {
        return (string) (($row->libelle ?? null) ?: 'Annonce #' . $row->id);
    }

    private function touch(string $table, array $changes): array
    {
        return SchemaCache::hasColumn($table, 'updated_at') ? $changes + ['updated_at' => now()] : $changes;
    }

    /**
     * Seuls les chemins Wasabi ("dossier/fichier") ou les URL sont supprimes ;
     * un ancien nom de fichier seul designe un stockage local d'une autre application.
     */
    private function deleteRemoteFile(?string $path): void
    {
        if (empty($path) || (! Str::contains($path, '/') && ! filter_var($path, FILTER_VALIDATE_URL))) {
            return;
        }

        try {
            $this->wasabiService->deleteFile($path);
        } catch (\Throwable $exception) {
            Log::warning('Suppression du fichier Wasabi impossible', ['path' => $path, 'error' => $exception->getMessage()]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        // Les totaux des listes sont en cache : on les invalide pour refleter la modification.
        Cache::forever(self::COUNT_VERSION_KEY, (int) Cache::get(self::COUNT_VERSION_KEY, 0) + 1);

        return back()->with(['type' => 'alert-success', 'message' => $message]);
    }

    private function fail(string $message): RedirectResponse
    {
        return back()->with(['type' => 'alert-danger', 'message' => $message]);
    }
}
