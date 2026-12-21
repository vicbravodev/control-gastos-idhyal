<?php

namespace App\Enums;

enum SatCfdiEstado: string
{
    case Vigente = 'vigente';

    case Cancelado = 'cancelado';

    case NoEncontrado = 'no_encontrado';

    public function label(): string
    {
        return match ($this) {
            self::Vigente => 'Vigente',
            self::Cancelado => 'Cancelado',
            self::NoEncontrado => 'No encontrado en el SAT',
        };
    }

    /**
     * Interpreta el texto que devuelve el servicio de consulta ("Vigente", "Cancelado", "No Encontrado").
     */
    public static function fromSatText(string $text): ?self
    {
        return match (mb_strtolower(trim($text))) {
            'vigente' => self::Vigente,
            'cancelado' => self::Cancelado,
            'no encontrado' => self::NoEncontrado,
            default => null,
        };
    }
}
