<?php

namespace App\Http\Controllers;

use App\Services\CallCenterReportService;
use App\Services\CallCenterStatsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Statistiques du call center sur une periode choisie : usagers contactes et forfaits payes,
 * avec comparaison optionnelle a une seconde periode.
 * Ouvert a tous les agents (les rapports detailles restent reserves aux superviseurs).
 */
class CallCenterStatsController extends Controller
{
    public const COMPARISONS = [
        '' => 'Aucune comparaison',
        'precedente' => 'Période précédente',
        'annee_precedente' => "Même période l'an dernier",
        'autre' => 'Autre période…',
    ];

    public function index(Request $request)
    {
        [$from, $to, $period] = CallCenterReportService::resolvePeriod($request, '30j');
        $request->validate([
            'comparer' => ['nullable', 'in:' . implode(',', array_filter(array_keys(self::COMPARISONS)))],
            'cdu' => ['nullable', 'date'],
            'cau' => ['nullable', 'date'],
        ]);

        $stats = new CallCenterStatsService($from, $to);
        $main = $this->figures($stats);

        $comparison = null;
        if ($range = $this->comparisonRange($request, $from, $to, $period)) {
            [$cFrom, $cTo] = $range;
            $comparison = ['from' => $cFrom, 'to' => $cTo] + $this->figures(new CallCenterStatsService($cFrom, $cTo));
        }

        return view('call-centers.stats.index', [
            'title' => 'Statistiques',
            'menu' => 'call-center-statistiques',
            'user' => Auth::guard('call_center')->user(),
            'periods' => CallCenterReportService::PERIODS,
            'comparisons' => self::COMPARISONS,
            'period' => $period,
            'compare' => (string) $request->input('comparer', ''),
            'from' => $from,
            'to' => $to,
            'contacts' => $main['contacts'],
            'payments' => $main['payments'],
            'partApresContact' => $main['partApresContact'],
            'comparison' => $comparison,
            'timeline' => $stats->timeline(),
            'granularity' => $stats->granularity(),
        ]);
    }

    private function figures(CallCenterStatsService $stats): array
    {
        $payments = $stats->payments();

        return [
            'contacts' => $stats->contacts(),
            'payments' => $payments,
            // Part des forfaits payes par des usagers que le call center avait deja contactes.
            'partApresContact' => $payments['total'] > 0 ? (int) round($payments['apres_contact'] * 100 / $payments['total']) : null,
        ];
    }

    /** Seconde periode a comparer, ou null. */
    private function comparisonRange(Request $request, Carbon $from, Carbon $to, string $period): ?array
    {
        $range = match ((string) $request->input('comparer', '')) {
            'precedente' => $this->previousRange($from, $to, $period),
            'annee_precedente' => [$from->copy()->subYearNoOverflow(), $to->copy()->subYearNoOverflow()],
            'autre' => $request->filled('cdu') && $request->filled('cau')
                ? [Carbon::parse($request->input('cdu')), Carbon::parse($request->input('cau'))]
                : null,
            default => null,
        };

        if ($range === null) {
            return null;
        }

        [$cFrom, $cTo] = $range;
        if ($cFrom->gt($cTo)) {
            [$cFrom, $cTo] = [$cTo, $cFrom];
        }
        if ($cFrom->diffInDays($cTo) > 366) {
            $cFrom = $cTo->copy()->subDays(366);
        }

        return [$cFrom->startOfDay(), $cTo->endOfDay()];
    }

    /**
     * Periode precedente : le mois d'avant pour les periodes mensuelles (memes jours pour "ce mois-ci"),
     * l'annee d'avant pour "cette annee", sinon la meme duree juste avant.
     */
    private function previousRange(Carbon $from, Carbon $to, string $period): array
    {
        return match ($period) {
            'mois' => [
                $from->copy()->subMonthNoOverflow()->startOfMonth(),
                $from->copy()->subMonthNoOverflow()->startOfMonth()->addDays($to->day - 1)->min($from->copy()->subMonthNoOverflow()->endOfMonth()),
            ],
            'mois_precedent' => [$from->copy()->subMonthNoOverflow()->startOfMonth(), $from->copy()->subMonthNoOverflow()->endOfMonth()],
            'annee' => [$from->copy()->subYearNoOverflow(), $to->copy()->subYearNoOverflow()],
            default => (function () use ($from, $to) {
                // Mois entiers (ex. 1er au 31 octobre) : on recule du meme nombre de mois.
                if ($from->isSameDay($from->copy()->startOfMonth()) && $to->isSameDay($to->copy()->endOfMonth())) {
                    $months = ($to->year - $from->year) * 12 + $to->month - $from->month + 1;
                    $start = $from->copy()->subMonthsNoOverflow($months)->startOfMonth();

                    return [$start, $start->copy()->addMonthsNoOverflow($months - 1)->endOfMonth()];
                }

                $days = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;

                return [$from->copy()->subDays($days), $from->copy()->subDay()];
            })(),
        };
    }
}
