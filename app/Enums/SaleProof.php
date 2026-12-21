<?php

namespace App\Enums;

/** Lo que debe probar el expediente de cada factura emitida. */
enum SaleProof: string
{
    case Acuerdo = 'acuerdo';

    case Entrega = 'entrega';

    case Cobro = 'cobro';

    public function label(): string
    {
        return match ($this) {
            self::Acuerdo => 'el acuerdo con el cliente',
            self::Entrega => 'la entrega del servicio',
            self::Cobro => 'el cobro',
        };
    }
}
