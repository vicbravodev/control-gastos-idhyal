<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Firma de las llamadas de cuentas a un gastos, con el webhook_secret de ese gastos.
 * Firma método, ruta, quién actúa y cuerpo: una firma no sirve para otra ruta, otra persona ni otro cambio.
 */
class CuentasSignature
{
    /** @return array<string, string> */
    public static function headers(string $secret, string $method, string $url, string $actor, string $body = ''): array
    {
        $timestamp = (string) time();

        return [
            'X-Cuentas-Timestamp' => $timestamp,
            'X-Cuentas-Actor' => $actor,
            'X-Cuentas-Firma' => self::sign($secret, $timestamp, $method, (string) parse_url($url, PHP_URL_PATH), $actor, $body),
        ];
    }

    public static function valid(Request $request, string $secret): bool
    {
        $timestamp = (string) $request->header('X-Cuentas-Timestamp');

        if ($secret === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = self::sign($secret, $timestamp, $request->method(), $request->path(), (string) $request->header('X-Cuentas-Actor'), $request->getContent());

        return hash_equals($expected, (string) $request->header('X-Cuentas-Firma'));
    }

    private static function sign(string $secret, string $timestamp, string $method, string $path, string $actor, string $body): string
    {
        return hash_hmac('sha256', implode("\n", [$timestamp, strtoupper($method), trim($path, '/'), $actor, $body]), $secret);
    }
}
