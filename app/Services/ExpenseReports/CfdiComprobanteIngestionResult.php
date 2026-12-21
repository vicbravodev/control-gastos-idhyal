<?php

namespace App\Services\ExpenseReports;

use App\Services\Sat\SatCfdiVerification;

final class CfdiComprobanteIngestionResult
{
    public function __construct(
        public readonly CfdiComprobante $cfdi,
        public readonly int $resolvedAmountCents,
        // null cuando la marca no verifica con el SAT.
        public readonly ?SatCfdiVerification $sat = null,
    ) {}
}
