<?php

namespace App\Services\Sat;

use App\Enums\SatCfdiEstado;

/**
 * Respuesta del servicio de consulta de estado de CFDI del SAT.
 */
final class SatCfdiStatus
{
    public function __construct(
        public readonly SatCfdiEstado $estado,
        // true si el SAT marca al emisor como EFOS (lista 69-B); null si no lo informa.
        public readonly ?bool $efos,
        public readonly ?string $esCancelable = null,
        public readonly ?string $estatusCancelacion = null,
    ) {}
}
