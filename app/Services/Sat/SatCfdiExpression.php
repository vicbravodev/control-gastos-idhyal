<?php

namespace App\Services\Sat;

use App\Services\ExpenseReports\CfdiComprobante;

/**
 * Arma la "expresión impresa" (el texto del código QR) que pide el servicio de consulta del SAT
 * para un CFDI 3.3 o 4.0.
 */
final class SatCfdiExpression
{
    /**
     * Devuelve null si al CFDI le falta algún dato que el SAT exige (UUID, RFCs, total o sello).
     */
    public static function for(CfdiComprobante $cfdi): ?string
    {
        if (
            $cfdi->uuid === null
            || $cfdi->emisorRfc === null
            || $cfdi->receptorRfc === null
            || $cfdi->selloTail === null
            || $cfdi->totalRaw === null
            || ! is_numeric($cfdi->totalRaw)
        ) {
            return null;
        }

        return 'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx'
            .'?id='.$cfdi->uuid
            .'&re='.htmlspecialchars($cfdi->emisorRfc, ENT_XML1)
            .'&rr='.htmlspecialchars($cfdi->receptorRfc, ENT_XML1)
            .'&tt='.self::formatTotal($cfdi->totalRaw)
            .'&fe='.$cfdi->selloTail;
    }

    /**
     * Total sin ceros no significativos y con al menos un decimal: 1250.50 → 1250.5, 300 → 300.0.
     */
    public static function formatTotal(string $total): string
    {
        $formatted = rtrim(number_format((float) $total, 6, '.', ''), '0');

        return str_ends_with($formatted, '.') ? $formatted.'0' : $formatted;
    }
}
