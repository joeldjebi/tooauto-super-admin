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
 * Chaque modification est tracee avec l'agent qui l'a faite (CallCenterActionLog).
 */
class CallCenterContentController extends Controller
{
    private const COUNT_VERSION_KEY = 'call_center.count_version';
    private const ARTICLE_IMAGE_DIRECTORY = 'articles/image';

    public function __construct(private WasabiService $wasabiService)
    {
    }

    public function toggleAnnonce(int $annonce): RedirectResponse
    {
        return $this->toggleStatut('annonces', $annonce, 'annonce', 'Annonce');
    }

    public function destroyAnnonce(int $annonce): RedirectResponse
    {
        $row = DB::table('annonces')->where('id', $annonce)->first();

        if (! $row) {
            return $this->fail('Annonce introuvable.');
        }

        try {
            DB::transaction(function () use ($annonce) {
                if (SchemaCache::hasTable('annonce_etablissements')) {
                    DB::table('annonce_etablissements')->where('annonce_id', $annonce)->delete();
                }

                DB::table('annonces')->where('id', $annonce)->delete();
            });
        } catch (QueryException $exception) {
            return $this->fail("L'annonce est liée à d'autres données et ne peut pas être supprimée. Désactivez-la plutôt.");
        }

        // Comme l'API usager : l'image stockee sur Wasabi part avec l'annonce.
        $this->deleteRemoteFile($row->image ?? null);

        CallCenterActionLog::record('suppression', 'annonce', $annonce, $this->snapshot($row, ['libelle', 'usager_id', 'marque_id', 'type_de_piece_id', 'statut']));

        return $this->done('Annonce supprimée.');
    }

    public function toggleAnnonceConcessionnaire(int $annonce): RedirectResponse
    {
        return $this->toggleStatut('annonce_concessionnaires', $annonce, 'annonce_concessionnaire', 'Annonce concessionnaire');
    }

    public function destroyAnnonceConcessionnaire(int $annonce): RedirectResponse
    {
        $row = DB::table('annonce_concessionnaires')->where('id', $annonce)->first();

        if (! $row) {
            return $this->fail('Annonce concessionnaire introuvable.');
        }

        try {
            DB::table('annonce_concessionnaires')->where('id', $annonce)->delete();
        } catch (QueryException $exception) {
            return $this->fail("L'annonce est liée à d'autres données et ne peut pas être supprimée. Désactivez-la plutôt.");
        }

        CallCenterActionLog::record('suppression', 'annonce_concessionnaire', $annonce, $this->snapshot($row, ['user_id', 'concessionaire_id', 'marque_id', 'modele', 'statut']));

        return $this->done('Annonce concessionnaire supprimée.');
    }

    public function toggleAnnonceEtablissement(int $lien): RedirectResponse
    {
        $link = DB::table('annonce_etablissements')->where('id', $lien)->first(['annonce_id', 'etablissement_id', 'is_visible']);

        if (! $link) {
            return $this->fail('Annonce introuvable pour cet établissement.');
        }

        $visible = ! (bool) $link->is_visible;

        // La table contient des doublons (meme annonce, meme etablissement) : on aligne toutes les lignes
        // de la paire, comme updateExistingPivot() dans l'espace etablissement.
        DB::table('annonce_etablissements')
            ->where('annonce_id', $link->annonce_id)
            ->where('etablissement_id', $link->etablissement_id)
            ->update($this->touch('annonce_etablissements', ['is_visible' => $visible]));

        CallCenterActionLog::record($visible ? 'affichage' : 'masquage', 'annonce_etablissement', (int) $link->annonce_id, ['etablissement_id' => (int) $link->etablissement_id]);

        return $this->done($visible ? "Annonce affichée pour l'établissement." : "Annonce masquée pour l'établissement.");
    }

    public function storeArticle(Request $request, int $etablissement): RedirectResponse
    {
        $owner = DB::table('etablissements')->where('id', $etablissement)->first(['id', 'professionnel_id']);

        if (! $owner) {
            return $this->fail('Établissement introuvable.');
        }

        $data = $request->validate($this->articleRules(true));

        $image = $this->wasabiService->uploadFile($request->file('image'), self::ARTICLE_IMAGE_DIRECTORY, 'article');

        $id = DB::table('articles')->insertGetId([
            'libelle' => $data['libelle'],
            'description' => $data['description'],
            'amount' => $data['amount'] ?? null,
            'image' => $image,
            'etablissement_id' => $etablissement,
            // created_by designe le compte pro proprietaire (meme valeur que l'espace etablissement).
            'created_by' => (int) ($owner->professionnel_id ?? 0),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        CallCenterActionLog::record('creation', 'article', $id, ['etablissement_id' => $etablissement, 'libelle' => $data['libelle']]);

        return $this->done('Article ajouté.');
    }

    public function updateArticle(Request $request, int $etablissement, int $article): RedirectResponse
    {
        $row = $this->findArticle($etablissement, $article);

        if (! $row) {
            return $this->fail('Article introuvable.');
        }

        $data = $request->validate($this->articleRules(false));

        $changes = [
            'libelle' => $data['libelle'],
            'description' => $data['description'],
            'amount' => $data['amount'] ?? null,
            'updated_at' => now(),
        ];

        if ($request->hasFile('image')) {
            $changes['image'] = $this->wasabiService->uploadFile($request->file('image'), self::ARTICLE_IMAGE_DIRECTORY, 'article');
        }

        DB::table('articles')->where('id', $article)->update($changes);

        if (isset($changes['image'])) {
            $this->deleteRemoteFile($row->image ?? null);
        }

        CallCenterActionLog::record('modification', 'article', $article, [
            'etablissement_id' => $etablissement,
            'avant' => $this->snapshot($row, ['libelle', 'description', 'amount']),
            'image_remplacee' => isset($changes['image']),
        ]);

        return $this->done('Article modifié.');
    }

    public function destroyArticle(int $etablissement, int $article): RedirectResponse
    {
        $row = $this->findArticle($etablissement, $article);

        if (! $row) {
            return $this->fail('Article introuvable.');
        }

        try {
            DB::table('articles')->where('id', $article)->delete();
        } catch (QueryException $exception) {
            return $this->fail("L'article est lié à d'autres données et ne peut pas être supprimé.");
        }

        $this->deleteRemoteFile($row->image ?? null);

        CallCenterActionLog::record('suppression', 'article', $article, ['etablissement_id' => $etablissement] + $this->snapshot($row, ['libelle', 'description', 'amount']));

        return $this->done('Article supprimé.');
    }

    private function toggleStatut(string $table, int $id, string $cibleType, string $label): RedirectResponse
    {
        $row = DB::table($table)->where('id', $id)->first(['id', 'statut']);

        if (! $row) {
            return $this->fail("{$label} introuvable.");
        }

        $active = (string) $row->statut !== '1';

        DB::table($table)->where('id', $id)->update($this->touch($table, ['statut' => $active ? 1 : 0]));

        CallCenterActionLog::record($active ? 'activation' : 'desactivation', $cibleType, $id);

        return $this->done($active ? "{$label} activée." : "{$label} désactivée.");
    }

    private function touch(string $table, array $changes): array
    {
        return SchemaCache::hasColumn($table, 'updated_at') ? $changes + ['updated_at' => now()] : $changes;
    }

    private function articleRules(bool $creating): array
    {
        return [
            'libelle' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'amount' => ['nullable', 'string', 'max:255'],
            'image' => [$creating ? 'required' : 'nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
        ];
    }

    private function findArticle(int $etablissement, int $article): ?object
    {
        return DB::table('articles')
            ->where('id', $article)
            ->where('etablissement_id', $etablissement)
            ->first();
    }

    private function snapshot(object $row, array $fields): array
    {
        return collect($fields)
            ->filter(fn ($field) => property_exists($row, $field))
            ->mapWithKeys(fn ($field) => [$field => $row->{$field}])
            ->all();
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
