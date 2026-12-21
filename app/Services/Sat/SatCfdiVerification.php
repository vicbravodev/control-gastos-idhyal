<?php

namespace App\Services\Sat;

use App\Enums\Sat69bSituacion;
use App\Enums\SatCfdiEstado;
use App\Models\ExpenseReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Resultado de revisar una factura contra el SAT: estado del CFDI y situación del emisor en 69-B.
 */
final class SatCfdiVerification
{
    public function __construct(
        // null = no se pudo consultar al SAT (se reintenta después).
        public readonly ?SatCfdiEstado $estado,
        public readonly ?bool $efos,
        public readonly ?Sat69bSituacion $emisor69b,
        public readonly ?CarbonInterface $checkedAt,
    ) {}

    public static function fromReport(ExpenseReport $report): self
    {
        return new self(
            estado: $report->sat_estado,
            efos: $report->sat_efos,
            emisor69b: $report->sat_emisor_69b,
            checkedAt: $report->sat_checked_at !== null ? CarbonImmutable::instance($report->sat_checked_at) : null,
        );
    }

    public function wasChecked(): bool
    {
        return $this->estado !== null;
    }

    /**
     * Motivo por el que la factura no puede aceptarse, o null si no hay impedimento.
     */
    public function blockingReason(): ?string
    {
        if ($this->estado === SatCfdiEstado::Cancelado) {
            return __('El SAT reporta esta factura como cancelada.');
        }

        if ($this->efos === true || $this->emisor69b === Sat69bSituacion::Definitivo) {
            return __('El emisor está en la lista definitiva del SAT de operaciones inexistentes (artículo 69-B del CFF).');
        }

        return null;
    }

    /**
     * Avisos para contabilidad que no impiden aceptar la factura.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        $warnings = [];

        if ($this->emisor69b === Sat69bSituacion::Presunto) {
            $warnings[] = __('El emisor aparece como presunto en la lista 69-B del SAT.');
        }

        if ($this->estado === SatCfdiEstado::NoEncontrado) {
            $warnings[] = __('El SAT no encontró esta factura. Revisa que los datos coincidan.');
        }

        if ($this->estado === null) {
            $warnings[] = __('Falta confirmar el estado de la factura con el SAT.');
        }

        return $warnings;
    }

    /**
     * @return array{sat_estado: ?SatCfdiEstado, sat_efos: ?bool, sat_emisor_69b: ?Sat69bSituacion, sat_checked_at: ?CarbonInterface}
     */
    public function toAttributes(): array
    {
        return [
            'sat_estado' => $this->estado,
            'sat_efos' => $this->efos,
            'sat_emisor_69b' => $this->emisor69b,
            'sat_checked_at' => $this->checkedAt,
        ];
    }
}
