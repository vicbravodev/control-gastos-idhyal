<?php

namespace App\Support;

/** Un gastos que inicia sesión contra cuentas (CUENTAS_URL puesto). */
class Cuentas
{
    public static function enabled(): bool
    {
        return ! AppMode::cuentas() && filled(config('services.cuentas.url'));
    }

    public static function url(string $path = ''): string
    {
        return rtrim((string) config('services.cuentas.url'), '/').'/'.ltrim($path, '/');
    }

    /** Igual que url(), para lo que llama el servidor y no el navegador. */
    public static function serverUrl(string $path): string
    {
        return rtrim((string) (config('services.cuentas.internal_url') ?: config('services.cuentas.url')), '/').'/'.ltrim($path, '/');
    }
}
