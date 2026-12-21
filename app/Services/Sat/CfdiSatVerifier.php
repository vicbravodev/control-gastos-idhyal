<?php

namespace App\Services\Sat;

use App\Models\Sat69bTaxpayer;
use App\Services\ExpenseReports\CfdiComprobante;
use App\Support\Brand;
use Illuminate\Support\Facades\Log;

/**
 * Revisa una factura contra el SAT: estado del CFDI (servicio de consulta) y situación
 * del emisor en la copia local de la lista 69-B. Nunca lanza por fallas del SAT.
 */
final class CfdiSatVerifier
{
    public function __construct(
        private readonly SatCfdiStatusClient $client,
    ) {}

    public static function enabled(): bool
    {
        return Brand::current()['verifies_cfdi_with_sat'] && (bool) config('expense_reports.sat.verify');
    }

    public function verify(CfdiComprobante $cfdi): SatCfdiVerification
    {
        $emisor69b = Sat69bTaxpayer::situationFor($cfdi->emisorRfc);
        $emisor69b = $emisor69b?->isRisk() ? $emisor69b : null;

        $expression = SatCfdiExpression::for($cfdi);
        if ($expression === null) {
            return new SatCfdiVerification(null, null, $emisor69b, null);
        }

        try {
            $status = $this->client->consult($expression);
        } catch (SatServiceUnavailableException $e) {
            Log::warning('No se pudo consultar el CFDI en el SAT.', [
                'uuid' => $cfdi->uuid,
                'error' => $e->getMessage(),
            ]);

            return new SatCfdiVerification(null, null, $emisor69b, null);
        }

        return new SatCfdiVerification($status->estado, $status->efos, $emisor69b, now());
    }
}
