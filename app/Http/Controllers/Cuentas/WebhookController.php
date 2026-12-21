<?php

namespace App\Http\Controllers\Cuentas;

use App\Services\CuentasUserSync;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Aviso de cuentas: la foto completa de una persona, firmada con HMAC. */
class WebhookController
{
    public function __invoke(Request $request, CuentasUserSync $sync): Response
    {
        $secret = (string) config('services.cuentas.webhook_secret');
        $timestamp = (string) $request->header('X-Cuentas-Timestamp');
        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        abort_if($secret === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300, 401);
        abort_unless(hash_equals($expected, (string) $request->header('X-Cuentas-Firma')), 401);

        $person = $request->validate([
            'cuentas_id' => ['required', 'uuid'],
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255'],
            'activo' => ['required', 'boolean'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $user = $sync->sync($person);
        } catch (RuntimeException $e) {
            abort(409, $e->getMessage());
        }

        // Sin acceso: se cierran sus sesiones abiertas aquí.
        if ($user !== null && $user->deactivated_at !== null) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return response()->noContent();
    }
}
