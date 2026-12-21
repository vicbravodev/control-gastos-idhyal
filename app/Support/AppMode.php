<?php

namespace App\Support;

use InvalidArgumentException;

class AppMode
{
    public static function current(): string
    {
        $mode = strtolower((string) config('app.mode', 'gastos'));

        if (! in_array($mode, ['gastos', 'cuentas'], true)) {
            throw new InvalidArgumentException("APP_MODE desconocido: [{$mode}]. Usa gastos o cuentas.");
        }

        return $mode;
    }

    public static function cuentas(): bool
    {
        return self::current() === 'cuentas';
    }
}
