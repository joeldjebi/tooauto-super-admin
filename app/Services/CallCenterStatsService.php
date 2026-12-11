<?php

namespace App\Services;

use App\Support\SchemaCache;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques du call center sur une periode : usagers contactes et forfaits payes.
 *
 * - Usager contacte : appel enregistre dans le journal (call_center_interactions, cible "users")
 *   ou usager marque "Deja appele" (users.call_center_called_at) pendant la periode. Un usager compte une fois.
 * - Forfait paye : paiement reussi (paiements.statut = "success") cree pendant la periode.
 */
class CallCenterStatsService
{
    public const PAID_STATUS = 'success';

    public function __construct(private Carbon $from, private Carbon $to)
    {
        $this->from = $from->copy()->startOfDay();
        $this->to = $to->copy()->endOfDay();
    }

    /** Granularite de l'evolution selon la longueur de la periode. */
    public function granularity(): string
    {
        $days = $this->from->diffInDays($this->to) + 1;

        return $days <= 31 ? 'jour' : ($days <= 120 ? 'semaine' : 'mois');
    }

    public function contacts(): array
    {
        $journal = $this->journalContacts();
        $marked = $this->markedContacts();

        $count = fn (?Builder $query) => $query ? (int) DB::query()->fromSub($query, 'c')->selectRaw('COUNT(DISTINCT c.uid) as n')->value('n') : 0;
        $union = $this->contactsUnion();

        return [
            'total' => $count($union),
            'journal' => $count($journal),
            'marques' => $count($marked),
        ];
    }

    public function payments(): array
    {
        $empty = ['total' => 0, 'montant' => 0, 'apres_contact' => 0, 'par_forfait' => []];
        if (! $this->paymentsAvailable()) {
            return $empty;
        }

        $row = $this->paidQuery()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(SUM(' . $this->amountSql() . '), 0) as montant')
            ->first();

        $afterContact = $this->paidQuery()->where(fn ($q) => $this->whereContactedBefore($q))->count();

        return [
            'total' => (int) $row->total,
            'montant' => (int) round((float) $row->montant),
            'apres_contact' => $afterContact,
            'par_forfait' => $this->paymentsByForfait(),
        ];
    }

    /**
     * Evolution par jour / semaine / mois : usagers contactes et forfaits payes.
     *
     * @return array<int, array{periode: string, label: string, contacts: int, paiements: int, montant: int}>
     */
    public function timeline(): array
    {
        $buckets = [];
        $cursor = $this->bucketStart($this->from->copy());
        while ($cursor->lte($this->to)) {
            $key = $cursor->toDateString();
            $buckets[$key] = ['periode' => $key, 'label' => $this->bucketLabel($cursor), 'contacts' => 0, 'paiements' => 0, 'montant' => 0];
            $cursor = match ($this->granularity()) {
                'jour' => $cursor->addDay(),
                'semaine' => $cursor->addWeek(),
                default => $cursor->addMonthNoOverflow(),
            };
        }

        if (($union = $this->contactsUnion()) !== null) {
            $rows = DB::query()->fromSub($union, 'c')
                ->selectRaw($this->bucketSql('c.at') . ' as periode, COUNT(DISTINCT c.uid) as n')
                ->groupBy('periode')
                ->get();
            foreach ($rows as $row) {
                if (isset($buckets[$row->periode])) {
                    $buckets[$row->periode]['contacts'] = (int) $row->n;
                }
            }
        }

        if ($this->paymentsAvailable()) {
            $rows = $this->paidQuery()
                ->selectRaw($this->bucketSql('p.created_at') . ' as periode, COUNT(*) as n, COALESCE(SUM(' . $this->amountSql() . '), 0) as montant')
                ->groupBy('periode')
                ->get();
            foreach ($rows as $row) {
                if (isset($buckets[$row->periode])) {
                    $buckets[$row->periode]['paiements'] = (int) $row->n;
                    $buckets[$row->periode]['montant'] = (int) round((float) $row->montant);
                }
            }
        }

        return array_values($buckets);
    }

    /* ----------------------------------------------------------------- Contacts */

    /** Usagers appeles d'apres le journal des appels (uid, at). */
    private function journalContacts(): ?Builder
    {
        if (! SchemaCache::hasTable('call_center_interactions')) {
            return null;
        }

        return DB::table('call_center_interactions')
            ->where('cible_type', 'users')
            ->whereBetween('created_at', [$this->from, $this->to])
            ->select('cible_id as uid', 'created_at as at');
    }

    /** Usagers marques "Deja appele" pendant la periode (uid, at). */
    private function markedContacts(): ?Builder
    {
        if (! SchemaCache::hasColumn('users', 'call_center_called_at')) {
            return null;
        }

        return DB::table('users')
            ->whereBetween('call_center_called_at', [$this->from, $this->to])
            ->select('id as uid', 'call_center_called_at as at');
    }

    private function contactsUnion(): ?Builder
    {
        $sources = array_values(array_filter([$this->journalContacts(), $this->markedContacts()]));
        if ($sources === []) {
            return null;
        }

        $union = array_shift($sources);
        foreach ($sources as $source) {
            $union->unionAll($source);
        }

        return $union;
    }

    /* --------------------------------------------------------------- Paiements */

    private function paymentsAvailable(): bool
    {
        return SchemaCache::hasColumn('paiements', 'statut');
    }

    private function paidQuery(): Builder
    {
        return DB::table('paiements as p')
            ->where('p.statut', self::PAID_STATUS)
            ->whereBetween('p.created_at', [$this->from, $this->to]);
    }

    /** montant_final n'est pas toujours renseigne : on retombe sur amount. */
    private function amountSql(): string
    {
        return SchemaCache::hasColumn('paiements', 'montant_final')
            ? 'COALESCE(p.montant_final, p.amount + 0, 0)'
            : 'COALESCE(p.amount + 0, 0)';
    }

    /** Paiement d'un usager deja contacte par le call center avant la date du paiement. */
    private function whereContactedBefore(Builder $query): void
    {
        $query->whereRaw('1 = 0');

        if (SchemaCache::hasTable('call_center_interactions')) {
            $query->orWhereExists(fn ($q) => $q->from('call_center_interactions as i')
                ->where('i.cible_type', 'users')
                ->whereColumn('i.cible_id', 'p.user_id')
                ->whereColumn('i.created_at', '<=', 'p.created_at'));
        }

        if (SchemaCache::hasColumn('users', 'call_center_called_at')) {
            $query->orWhereExists(fn ($q) => $q->from('users as u')
                ->whereColumn('u.id', 'p.user_id')
                ->whereColumn('u.call_center_called_at', '<=', 'p.created_at'));
        }
    }

    private function paymentsByForfait(): array
    {
        $query = $this->paidQuery();
        $labels = [];

        if (SchemaCache::hasTable('forfait_usagers') && SchemaCache::hasColumn('paiements', 'forfait_id')) {
            $query->leftJoin('forfait_usagers as fu', function ($join) {
                $join->on('fu.id', '=', 'p.forfait_id')->whereNotNull('p.user_id');
            });
            $labels[] = 'fu.libelle';
        }
        if (SchemaCache::hasTable('forfait_pros') && SchemaCache::hasColumn('paiements', 'forfait_pro_id')) {
            $query->leftJoin('forfait_pros as fp', 'fp.id', '=', 'p.forfait_pro_id');
            $labels[] = "CONCAT(fp.nom, ' (pro)')";
        }
        $labels[] = "'Forfait inconnu'";

        return $query
            ->selectRaw('COALESCE(' . implode(', ', $labels) . ') as forfait')
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(' . $this->amountSql() . '), 0) as montant')
            ->groupBy('forfait')
            ->orderByDesc('n')
            ->get()
            ->map(fn ($row) => ['forfait' => $row->forfait, 'nombre' => (int) $row->n, 'montant' => (int) round((float) $row->montant)])
            ->all();
    }

    /* ------------------------------------------------------------------ Periodes */

    private function bucketSql(string $column): string
    {
        return match ($this->granularity()) {
            'jour' => "DATE({$column})",
            'semaine' => "DATE(DATE_SUB({$column}, INTERVAL WEEKDAY({$column}) DAY))",
            default => "DATE(DATE_FORMAT({$column}, '%Y-%m-01'))",
        };
    }

    private function bucketStart(Carbon $date): Carbon
    {
        return match ($this->granularity()) {
            'jour' => $date->startOfDay(),
            'semaine' => $date->startOfWeek(Carbon::MONDAY),
            default => $date->startOfMonth(),
        };
    }

    private function bucketLabel(Carbon $date): string
    {
        return match ($this->granularity()) {
            'jour' => $date->locale('fr')->isoFormat('ddd D MMM'),
            'semaine' => 'Sem. du ' . $date->format('d/m'),
            default => ucfirst($date->locale('fr')->isoFormat('MMMM YYYY')),
        };
    }
}
