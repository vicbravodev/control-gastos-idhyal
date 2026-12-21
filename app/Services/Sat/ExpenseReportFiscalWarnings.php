<?php

namespace App\Services\Sat;

use App\Enums\ExpenseReportDocumentType;
use App\Models\ExpenseReport;

/**
 * Avisos fiscales de una factura comprobada para mostrar a contabilidad.
 */
final class ExpenseReportFiscalWarnings
{
    // Art. 27 fr. III LISR: pagos de más de $2,000 deben hacerse por transferencia, cheque o tarjeta.
    public const CASH_PAYMENT_LIMIT_CENTS = 200_000;

    // Clave SAT de forma de pago "Efectivo".
    private const FORMA_PAGO_EFECTIVO = '01';

    /**
     * @return list<string>
     */
    public static function for(ExpenseReport $report): array
    {
        if (
            ! CfdiSatVerifier::enabled()
            || $report->document_type !== ExpenseReportDocumentType::Factura
            || $report->cfdi_uuid === null
        ) {
            return [];
        }

        $verification = SatCfdiVerification::fromReport($report);
        $warnings = array_values(array_filter([$verification->blockingReason()]));
        array_push($warnings, ...$verification->warnings());

        if (
            $report->cfdi_forma_pago === self::FORMA_PAGO_EFECTIVO
            && (int) $report->reported_amount_cents > self::CASH_PAYMENT_LIMIT_CENTS
        ) {
            $warnings[] = __('Pagada en efectivo por más de $2,000: no es deducible (artículo 27, fracción III de la LISR).');
        }

        return $warnings;
    }
}
