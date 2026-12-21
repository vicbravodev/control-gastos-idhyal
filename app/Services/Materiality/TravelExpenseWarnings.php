<?php

namespace App\Services\Materiality;

use App\Enums\EvidenceProfile;
use App\Enums\ExpenseReportDocumentType;
use App\Enums\ExpenseReportStatus;
use App\Models\ExpenseReport;
use App\Models\ExpenseRequest;
use App\Support\DocumentFormat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Avisos para contabilidad sobre los límites de viáticos de la LISR
 * (art. 28 fr. V y art. 93 fr. XVII). Solo en conceptos con perfil de viáticos.
 *
 * Son avisos, no bloqueos: contabilidad decide si lo deduce o lo manda a nómina.
 */
final class TravelExpenseWarnings
{
    // Alimentos en territorio nacional: $750 por día.
    public const FOOD_PER_DAY_CENTS = 75_000;

    // Sin comprobante fiscal se acepta hasta el 20 % de los viáticos, con tope anual de $15,000.
    public const NO_CFDI_SHARE = 0.20;

    public const NO_CFDI_YEARLY_CENTS = 1_500_000;

    // Una factura puede emitirse un día antes de salir o unos días después de volver.
    private const DAYS_BEFORE_TRIP = 1;

    private const DAYS_AFTER_TRIP = 3;

    /** Prefijos de ClaveProdServ del SAT para clasificar cada factura. */
    private const CATEGORY_PREFIXES = [
        'alimentos' => ['9010'],
        'hospedaje' => ['9011'],
        'transporte' => ['7811', '7810', '1510'],
    ];

    /**
     * @return list<string>
     */
    public static function for(ExpenseRequest $expenseRequest): array
    {
        if (! self::applies($expenseRequest)) {
            return [];
        }

        $reports = self::liveReports($expenseRequest);

        if ($reports->isEmpty()) {
            return [];
        }

        $warnings = [];
        $start = $expenseRequest->trip_starts_on;
        $end = $expenseRequest->trip_ends_on;

        if ($start !== null && $end !== null) {
            foreach ($reports as $report) {
                if ($report->cfdi_fecha === null) {
                    continue;
                }

                $date = Carbon::parse($report->cfdi_fecha)->startOfDay();

                if ($date->lt($start->copy()->subDays(self::DAYS_BEFORE_TRIP)) || $date->gt($end->copy()->addDays(self::DAYS_AFTER_TRIP))) {
                    $warnings[] = __('La factura :name es del :date, fuera de las fechas del viaje (:start al :end).', [
                        'name' => $report->cfdi_emisor_nombre ?? $report->label ?? '#'.$report->id,
                        'date' => DocumentFormat::date($date),
                        'start' => DocumentFormat::date($start),
                        'end' => DocumentFormat::date($end),
                    ]);
                }
            }
        }

        $byCategory = $reports->groupBy(fn (ExpenseReport $r): string => self::category($r));
        $food = (int) ($byCategory->get('alimentos')?->sum('reported_amount_cents') ?? 0);

        if ($food > 0 && ! $byCategory->has('hospedaje') && ! $byCategory->has('transporte')) {
            $warnings[] = __('Hay alimentos sin factura de hospedaje ni de transporte: no son deducibles como viáticos (art. 28, fr. V de la LISR).');
        }

        if ($food > 0 && $start !== null && $end !== null) {
            $days = (int) $start->diffInDays($end) + 1;
            $cap = $days * self::FOOD_PER_DAY_CENTS;

            if ($food > $cap) {
                $warnings[] = __('Alimentos por :food en :days: pasan de $750 por día (:cap). El excedente no es deducible y para el trabajador es ingreso gravable por nómina.', [
                    'food' => DocumentFormat::money($food),
                    'days' => trans_choice('{1} :count día|[2,*] :count días', $days),
                    'cap' => DocumentFormat::money($cap),
                ]);
            }
        }

        $total = (int) $reports->sum('reported_amount_cents');
        $noCfdi = (int) ($byCategory->get('sin_cfdi')?->sum('reported_amount_cents') ?? 0);

        if ($total > 0 && $noCfdi > $total * self::NO_CFDI_SHARE) {
            $warnings[] = __('Gastos sin factura por :amount (:pct de los viáticos): pasan del 20 % que se acepta sin comprobante fiscal (art. 93, fr. XVII de la LISR).', [
                'amount' => DocumentFormat::money($noCfdi),
                'pct' => (int) round($noCfdi / $total * 100).' %',
            ]);
        }

        if ($noCfdi > 0) {
            $year = ($expenseRequest->trip_starts_on ?? $expenseRequest->created_at ?? now())->year;
            $yearly = self::yearlyNoCfdiCents($expenseRequest, $year);

            if ($yearly > self::NO_CFDI_YEARLY_CENTS) {
                $warnings[] = __('En :year, :name lleva :amount en viáticos sin factura: pasa del tope anual de $15,000.', [
                    'year' => $year,
                    'name' => $expenseRequest->user?->name ?? __('esta persona'),
                    'amount' => DocumentFormat::money($yearly),
                ]);
            }
        }

        return $warnings;
    }

    private static function applies(ExpenseRequest $expenseRequest): bool
    {
        return ExpenseEvidenceRequirements::enabled()
            && ExpenseEvidenceRequirements::profileFor($expenseRequest) === EvidenceProfile::Viaticos;
    }

    /**
     * @return Collection<int, ExpenseReport>
     */
    private static function liveReports(ExpenseRequest $expenseRequest): Collection
    {
        $expenseRequest->loadMissing('expenseReports');

        return $expenseRequest->expenseReports
            ->reject(fn (ExpenseReport $r): bool => in_array($r->status, [ExpenseReportStatus::Rejected, ExpenseReportStatus::Cancelled], true))
            ->values();
    }

    /**
     * Clasifica la comprobación por el concepto de mayor importe de su CFDI.
     */
    public static function category(ExpenseReport $report): string
    {
        if ($report->document_type !== ExpenseReportDocumentType::Factura) {
            return 'sin_cfdi';
        }

        $main = collect($report->cfdi_conceptos ?? [])
            ->sortByDesc(fn (array $c): float => (float) ($c['importe'] ?? 0))
            ->first();
        $clave = (string) ($main['clave_prod_serv'] ?? '');

        foreach (self::CATEGORY_PREFIXES as $category => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($clave, $prefix)) {
                    return $category;
                }
            }
        }

        return 'otro';
    }

    private static function yearlyNoCfdiCents(ExpenseRequest $expenseRequest, int $year): int
    {
        return (int) ExpenseReport::query()
            ->where('document_type', ExpenseReportDocumentType::Recibo)
            ->whereNotIn('status', [ExpenseReportStatus::Rejected, ExpenseReportStatus::Cancelled])
            ->whereHas('expenseRequest', fn ($q) => $q
                ->where('user_id', $expenseRequest->user_id)
                ->whereHas('expenseConcept', fn ($c) => $c->where('evidence_profile', EvidenceProfile::Viaticos))
                ->where(fn ($d) => $d
                    ->whereYear('trip_starts_on', $year)
                    ->orWhere(fn ($n) => $n->whereNull('trip_starts_on')->whereYear('created_at', $year))))
            ->sum('reported_amount_cents');
    }
}
