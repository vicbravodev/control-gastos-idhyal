<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Gastos CONASIM conectado a informes (INFORMES_URL e INFORMES_SECRET): informes es la fuente de las empresas.
 * Las llamadas van firmadas como las de cuentas, en nombre de la persona por su cuentas_id.
 */
class Informes
{
    public static function enabled(): bool
    {
        return (Brand::module('receipts') || Brand::module('sales')) && filled(config('services.informes.url')) && filled(config('services.informes.secret'));
    }

    /**
     * Empresas activas que la persona ve en informes. Quien aquí ve todos los sindicatos (super admin,
     * secretario general, contabilidad) ve todas, sin importar su rol allá.
     *
     * @return list<array{id: int, name: string, branch: ?string, syndicate_id: int}>
     *
     * @throws InformesException con un mensaje para la persona
     */
    public static function companies(User $user): array
    {
        if ($user->hasPermission('syndicate.view_all')) {
            return self::get('gastos/empresas/todas', '');
        }

        if ($user->cuentas_id === null) {
            throw new InformesException('Tu usuario no está enlazado a cuentas, así que Informes no sabe quién eres.');
        }

        return self::get('gastos/empresas', $user->cuentas_id);
    }

    /**
     * Todas las empresas activas de informes, sin filtrar por persona: el catálogo de clientes de ventas.
     *
     * @return list<array{id: int, name: string, branch: ?string, syndicate_id: int}>
     *
     * @throws InformesException
     */
    public static function allCompanies(): array
    {
        return self::get('gastos/empresas/todas', '');
    }

    /** @return list<array{id: int, name: string, is_active: bool}> */
    public static function syndicates(): array
    {
        return self::get('gastos/sindicatos', '');
    }

    private static function get(string $path, string $actor): array
    {
        $url = rtrim((string) config('services.informes.url'), '/').'/'.$path;

        try {
            $response = Http::withHeaders(CuentasSignature::headers((string) config('services.informes.secret'), 'GET', $url, $actor))
                ->acceptJson()->timeout(5)->get($url);
        } catch (ConnectionException) {
            throw new InformesException('Informes no responde; intenta en un momento.');
        }

        return match (true) {
            $response->successful() => $response->json(),
            $response->forbidden() => throw new InformesException('No tienes usuario activo en Informes. Pide que te den acceso.'),
            default => throw new InformesException("Informes no pudo responder ({$response->status()})."),
        };
    }
}
