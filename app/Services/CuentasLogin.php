<?php

namespace App\Services;

use App\Models\User;
use App\Support\Cuentas;
use App\Support\CuentasSignature;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Lo que la persona escribe en este dominio se comprueba en cuentas, de servidor a servidor. */
class CuentasLogin
{
    public const NO_ACCESS = 'Tu cuenta no tiene acceso a este sistema. Pídelo a quien administra los usuarios.';

    public function __construct(private CuentasUserSync $sync) {}

    /**
     * Llamada firmada a cuentas. Sus errores de validación salen en este formulario, con los mismos campos.
     *
     * @param  array<string, mixed>  $data
     */
    public function call(string $path, array $data, string $field = 'email'): Response
    {
        $url = Cuentas::serverUrl('api/'.$path);
        $body = json_encode($data, JSON_THROW_ON_ERROR);

        try {
            $response = Http::withHeaders(CuentasSignature::headers((string) config('services.cuentas.webhook_secret'), 'POST', $url, (string) config('services.cuentas.client_id'), $body))
                ->acceptJson()
                ->timeout(10)
                ->withBody($body, 'application/json')
                ->post($url);
        } catch (ConnectionException $e) {
            Log::warning('cuentas: no responde', ['ruta' => $path, 'error' => $e->getMessage()]);

            throw ValidationException::withMessages([$field => 'No se pudo confirmar tu cuenta. Intenta de nuevo en un momento.']);
        }

        if ($response->status() === 422) {
            throw ValidationException::withMessages($response->json('errors') ?? [$field => __('auth.failed')]);
        }
        if ($response->forbidden()) {
            throw ValidationException::withMessages([$field => self::NO_ACCESS]);
        }
        if (! $response->successful() && $response->status() !== 410) {
            Log::warning('cuentas: respuesta inesperada', ['ruta' => $path, 'estado' => $response->status()]);

            throw ValidationException::withMessages([$field => 'No se pudo confirmar tu cuenta. Intenta de nuevo en un momento.']);
        }

        return $response;
    }

    /**
     * Abre la sesión aquí con lo que cuentas dijo de la persona. Si no puede entrar, devuelve por qué.
     *
     * @param  array{cuentas_id: string, nombre: string, correo: string, activo: bool, version: int}  $person
     */
    public function enter(Request $request, array $person, bool $fromCuentas = false): ?string
    {
        try {
            $user = $this->sync->sync($person);
        } catch (RuntimeException) {
            return 'No se pudo enlazar tu cuenta con este sistema. Avisa a administración.';
        }

        if (! $user instanceof User || $user->deactivated_at !== null) {
            return self::NO_ACCESS;
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('cuentas.signed_in_at', now()->timestamp);
        // Quien llegó desde cuentas también cierra allá al salir; quien entró aquí, no pasa por cuentas.
        $request->session()->put('cuentas.via', $fromCuentas);

        return null;
    }
}
