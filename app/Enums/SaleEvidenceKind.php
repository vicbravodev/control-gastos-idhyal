<?php

namespace App\Enums;

/**
 * Evidencia de que una venta (factura emitida) de verdad ocurrió: el acuerdo, la entrega y el cobro.
 */
enum SaleEvidenceKind: string
{
    case Contrato = 'contrato';

    case OrdenCompra = 'orden_compra';

    case Entregable = 'entregable';

    case ListaAsistencia = 'lista_asistencia';

    case Fotos = 'fotos';

    case ActaEntrega = 'acta_entrega';

    case Cobro = 'cobro';

    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Contrato => 'Contrato o convenio',
            self::OrdenCompra => 'Orden de compra o propuesta aceptada',
            self::Entregable => 'Entregable o informe del servicio',
            self::ListaAsistencia => 'Lista de asistencia',
            self::Fotos => 'Fotos del servicio',
            self::ActaEntrega => 'Acta de entrega o conformidad del cliente',
            self::Cobro => 'Comprobante de cobro (estado de cuenta o transferencia)',
            self::Otro => 'Otra evidencia',
        };
    }

    /** Qué prueba: el acuerdo, la entrega o el cobro. */
    public function proves(): ?SaleProof
    {
        return match ($this) {
            self::Contrato, self::OrdenCompra => SaleProof::Acuerdo,
            self::Entregable, self::ListaAsistencia, self::Fotos, self::ActaEntrega => SaleProof::Entrega,
            self::Cobro => SaleProof::Cobro,
            self::Otro => null,
        };
    }

    /**
     * @return list<array{value: string, label: string, proves: ?string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $k): array => [
            'value' => $k->value,
            'label' => $k->label(),
            'proves' => $k->proves()?->value,
        ], self::cases());
    }
}
