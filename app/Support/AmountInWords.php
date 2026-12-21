<?php

namespace App\Support;

use NumberFormatter;

/** Importe con letra, como en recibos mexicanos: "TREINTA Y TRES MIL NOVECIENTOS DOS PESOS 00/100 M.N." */
final class AmountInWords
{
    public static function pesos(int $cents): string
    {
        $pesos = intdiv($cents, 100);
        $words = (new NumberFormatter('es', NumberFormatter::SPELLOUT))->format($pesos);

        // "uno" se apocopa delante de "pesos": un peso, veintiún pesos, ciento un pesos.
        $words = preg_replace('/(^|\s|veinti)uno$/u', '$1un', $words);
        $words = str_replace('veintiun', 'veintiún', $words);
        // Millones redondos llevan "de": un millón de pesos.
        $unit = $pesos === 1 ? 'peso' : 'pesos';
        if (preg_match('/(millón|millones)$/u', $words)) {
            $unit = 'de '.$unit;
        }

        return mb_strtoupper(sprintf('%s %s %02d/100 M.N.', $words, $unit, $cents % 100));
    }
}
