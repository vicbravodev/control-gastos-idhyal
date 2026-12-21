<?php

namespace App\Enums;

/**
 * Qué evidencia pide un concepto de gasto al comprobar. Lo asigna contabilidad
 * en el catálogo de conceptos.
 */
enum EvidenceProfile: string
{
    case Ninguno = 'ninguno';

    case Viaticos = 'viaticos';

    case Combustible = 'combustible';

    case Bienes = 'bienes';

    case Servicios = 'servicios';

    case AltoRiesgo = 'alto_riesgo';

    case Arrendamiento = 'arrendamiento';

    public function label(): string
    {
        return match ($this) {
            self::Ninguno => 'Solo el comprobante',
            self::Viaticos => 'Viáticos',
            self::Combustible => 'Combustible',
            self::Bienes => 'Compra de bienes',
            self::Servicios => 'Servicios simples',
            self::AltoRiesgo => 'Servicios de alto riesgo',
            self::Arrendamiento => 'Arrendamiento',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Ninguno => 'No pide evidencia adicional.',
            self::Viaticos => 'Pide destino, fechas y motivo del viaje al solicitar.',
            self::Combustible => 'Pide vehículo y recorrido por factura.',
            self::Bienes => 'Pide foto del bien recibido o acuse de entrega.',
            self::Servicios => 'Pide foto o reporte del trabajo hecho.',
            self::AltoRiesgo => 'Honorarios, consultoría, capacitación, publicidad o eventos: pide contrato y entregable.',
            self::Arrendamiento => 'Pide contrato o reservación.',
        };
    }

    /**
     * @return list<EvidenceKind>
     */
    public function requiredKinds(): array
    {
        return match ($this) {
            self::Ninguno, self::Viaticos => [],
            self::Combustible => [EvidenceKind::Recorrido],
            self::Bienes => [EvidenceKind::Entrega],
            self::Servicios => [EvidenceKind::Resultado],
            self::AltoRiesgo => [EvidenceKind::Contrato, EvidenceKind::Entregable],
            self::Arrendamiento => [EvidenceKind::Contrato],
        };
    }

    /**
     * @return list<EvidenceKind>
     */
    public function recommendedKinds(): array
    {
        return match ($this) {
            self::Viaticos => [EvidenceKind::Evento],
            self::Servicios => [EvidenceKind::Contrato],
            default => [],
        };
    }

    public function requiresTrip(): bool
    {
        return $this === self::Viaticos;
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $p): array => [
            'value' => $p->value,
            'label' => $p->label(),
            'description' => $p->description(),
        ], self::cases());
    }
}
