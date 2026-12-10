<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Historique des modifications faites depuis l'espace call center.
 *
 * L'historique est obligatoire : record() est appele dans la meme transaction que la modification
 * et leve une exception si l'ecriture echoue, ce qui annule la modification. Sans la table
 * (migrations non jouees), available() renvoie false et les ecrans refusent toute modification.
 */
class CallCenterActionLog
{
    public const TABLE = 'call_center_action_logs';

    public const ACTIONS = [
        'creation' => 'Création',
        'modification' => 'Modification',
        'suppression' => 'Suppression',
        'activation' => 'Activation',
        'desactivation' => 'Désactivation',
        'affichage' => 'Affichage',
        'masquage' => 'Masquage',
        'archivage' => 'Archivage',
        'desarchivage' => 'Désarchivage',
    ];

    public const CIBLES = [
        'annonce' => 'Annonce',
        'annonce_concessionnaire' => 'Annonce concessionnaire',
        'annonce_etablissement' => 'Annonce établissement',
        'article' => 'Article',
        'usager' => 'Usager',
    ];

    /** Libelles des champs affiches dans l'historique. */
    public const FIELDS = [
        'libelle' => 'Libellé',
        'description' => 'Description',
        'amount' => 'Montant',
        'image' => 'Image',
        'marque_id' => 'Marque',
        'type_de_piece_id' => 'Type de pièce',
        'type_de_demande_id' => 'Type de demande',
        'type_de_vehicule_id' => 'Type de véhicule',
        'modele' => 'Modèle',
        'mobile' => 'Mobile',
        'is_whatsapp' => 'WhatsApp',
        'statut' => 'Statut',
        'is_visible' => 'Visible',
        'call_center_archived_at' => 'Archivé le',
        'usager_id' => 'Usager',
        'user_id' => 'Usager',
        'concessionaire_id' => 'Concessionnaire',
        'etablissement_id' => 'Établissement',
    ];

    public static function available(): bool
    {
        return SchemaCache::hasColumn(self::TABLE, 'avant') && SchemaCache::hasColumn(self::TABLE, 'apres');
    }

    /**
     * @param  array|null  $avant  etat avant (null pour une creation)
     * @param  array|null  $apres  etat apres (null pour une suppression)
     * @param  array  $contexte  informations complementaires (etablissement concerne, image remplacee...)
     */
    public static function record(
        string $action,
        string $cibleType,
        int $cibleId,
        ?string $cibleLibelle,
        ?array $avant,
        ?array $apres,
        array $contexte = []
    ): void {
        if (! self::available()) {
            throw new \RuntimeException("Historique du call center indisponible : migrations non jouées.");
        }

        DB::table(self::TABLE)->insert([
            'call_center_user_id' => (int) Auth::guard('call_center')->id(),
            'action' => $action,
            'cible_type' => $cibleType,
            'cible_id' => $cibleId,
            'cible_libelle' => $cibleLibelle !== null ? mb_substr($cibleLibelle, 0, 255) : null,
            'avant' => self::encode($avant),
            'apres' => self::encode($apres),
            'details' => self::encode($contexte === [] ? null : $contexte),
            'ip' => request()?->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private static function encode(?array $value): ?string
    {
        return $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
