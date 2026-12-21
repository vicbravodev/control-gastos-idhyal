<?php

namespace App\Enums;

/**
 * Tipos de evidencia de materialidad que se adjuntan a una comprobación,
 * además del CFDI: prueban que el gasto de verdad ocurrió.
 */
enum EvidenceKind: string
{
    case Entrega = 'entrega';

    case Resultado = 'resultado';

    case Contrato = 'contrato';

    case Entregable = 'entregable';

    case Recorrido = 'recorrido';

    case Evento = 'evento';

    case MotivoSinCfdi = 'motivo_sin_cfdi';

    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Entrega => 'Foto del bien recibido o acuse de entrega',
            self::Resultado => 'Foto o reporte del trabajo hecho',
            self::Contrato => 'Contrato, propuesta aceptada o reservación',
            self::Entregable => 'Entregable: informe, material, lista de asistencia o fotos del evento',
            self::Recorrido => 'Vehículo y recorrido (bitácora o foto del odómetro)',
            self::Evento => 'Agenda, invitación o foto en el lugar',
            self::MotivoSinCfdi => 'Por qué no hay factura',
            self::Otro => 'Otra evidencia',
        };
    }

    /**
     * Si basta con escribirlo (sin archivo) para cumplir el requisito.
     */
    public function acceptsNoteOnly(): bool
    {
        return $this === self::Recorrido || $this === self::MotivoSinCfdi;
    }
}
