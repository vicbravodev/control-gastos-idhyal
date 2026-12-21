<?php

namespace App\Support;

use InvalidArgumentException;

class Brand
{
    /**
     * @return array{key: string, name: string, app_name: string, logo: string, logo_alt: string, colors: array{bar: string, accent: string, brand: string, soft: string}, modules: array{syndicates: bool, receipts: bool, sales: bool}, validates_cfdi_receiver_rfc: bool, verifies_cfdi_with_sat: bool, requires_expense_evidence: bool}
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

    public static function module(string $module): bool
    {
        return (bool) (self::current()['modules'][$module] ?? false);
    }

    public static function apply(): void
    {
        $name = self::current()['app_name'];

        config(['app.name' => $name, 'mail.from.name' => $name]);
    }
}
