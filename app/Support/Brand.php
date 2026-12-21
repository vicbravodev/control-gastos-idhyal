<?php

namespace App\Support;

use InvalidArgumentException;

class Brand
{
    /**
     * @return array{key: string, name: string, app_name: string, logo: string, logo_alt: string, pdf: array{primary: string, accent: string}, mail: array{bar: string, accent: string, button: string}, modules: array{syndicates: bool, receipts: bool}, validates_cfdi_receiver_rfc: bool}
     */
    public static function current(): array
    {
        $key = strtolower((string) config('brand.key'));
        $brand = config("brand.brands.{$key}");

        if ($brand === null) {
            throw new InvalidArgumentException("APP_BRAND desconocida: [{$key}]. Usa idhyal o conasim.");
        }

        return ['key' => $key, ...$brand];
    }

    public static function apply(): void
    {
        $name = self::current()['app_name'];

        config(['app.name' => $name, 'mail.from.name' => $name]);
    }
}
