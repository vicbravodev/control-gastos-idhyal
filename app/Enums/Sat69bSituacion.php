<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * Situación de un contribuyente en la lista del artículo 69-B del CFF
 * (emisores de comprobantes de operaciones inexistentes).
 */
enum Sat69bSituacion: string
{
    case Presunto = 'presunto';

    case Definitivo = 'definitivo';

    case Desvirtuado = 'desvirtuado';

    case SentenciaFavorable = 'sentencia_favorable';

    public function label(): string
    {
        return match ($this) {
            self::Presunto => 'Presunto',
            self::Definitivo => 'Definitivo',
            self::Desvirtuado => 'Desvirtuado',
            self::SentenciaFavorable => 'Sentencia favorable',
        };
    }

    /**
     * Solo presunto y definitivo afectan a quien recibió la factura.
     */
    public function isRisk(): bool
    {
        return $this === self::Presunto || $this === self::Definitivo;
    }

    public static function fromSatText(string $text): ?self
    {
        return match (Str::of($text)->ascii()->lower()->squish()->toString()) {
            'presunto' => self::Presunto,
            'definitivo' => self::Definitivo,
            'desvirtuado' => self::Desvirtuado,
            'sentencia favorable' => self::SentenciaFavorable,
            default => null,
        };
    }
}
