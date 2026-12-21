<?php

namespace App\Http\Controllers\Cuentas;

use App\Services\CuentasUserSync;
use App\Support\Cuentas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Entrar con cuentas: código de autorización con PKCE y state, y luego /api/me. */
class SignInController
{
    public function redirect(Request $request): Response
    {
        $state = Str::random(40);
        $verifier = Str::random(96);
        $request->session()->put('cuentas.oauth', ['state' => $state, 'verifier' => $verifier]);

        return redirect()->away(Cuentas::url('oauth/authorize').'?'.http_build_query([
            'client_id' => config('services.cuentas.client_id'),
            'redirect_uri' => url('auth/cuentas/callback'),
            'response_type' => 'code',
            'scope' => '',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]));
    }

    public function callback(Request $request, CuentasUserSync $sync): Response
    {
        $saved = $request->session()->pull('cuentas.oauth');

        // Sin state guardado o distinto, no se sigue (y no se reintenta solo: evita un ir y venir sin fin).
        if (! is_array($saved) || ! is_string($request->query('state')) || ! hash_equals($saved['state'], $request->query('state')) || ! is_string($request->query('code'))) {
            return $this->failed('El enlace para entrar ya no es válido. Vuelve a intentarlo.');
        }

        try {
            $token = Http::asForm()->acceptJson()->timeout(10)->post(Cuentas::serverUrl('oauth/token'), [
                'grant_type' => 'authorization_code',
                'client_id' => config('services.cuentas.client_id'),
                'client_secret' => config('services.cuentas.client_secret'),
                'redirect_uri' => url('auth/cuentas/callback'),
                'code_verifier' => $saved['verifier'],
                'code' => $request->query('code'),
            ])->throw()->json('access_token');

            $me = Http::withToken($token)->acceptJson()->timeout(10)->get(Cuentas::serverUrl('api/me'));
        } catch (Throwable $e) {
            Log::warning('cuentas: no se pudo completar la entrada', ['error' => $e->getMessage()]);

            return $this->failed('No se pudo confirmar tu cuenta. Intenta de nuevo en un momento.');
        }

        if ($me->forbidden()) {
            return $this->failed('Tu cuenta no tiene acceso a este sistema. Pídelo a quien administra los usuarios.');
        }

        try {
            $user = $sync->sync($me->throw()->json());
        } catch (Throwable $e) {
            return $this->failed('No se pudo enlazar tu cuenta con este sistema. Avisa a administración.');
        }

        if ($user === null || $user->deactivated_at !== null) {
            return $this->failed('Tu cuenta no tiene acceso a este sistema. Pídelo a quien administra los usuarios.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('cuentas.signed_in_at', now()->timestamp);

        return redirect()->intended(route('dashboard'));
    }

    private function failed(string $message): Response
    {
        return Inertia::render('auth/cuentas-error', [
            'message' => $message,
            'signOutUrl' => Cuentas::url('salir').'?client_id='.config('services.cuentas.client_id'),
        ])->toResponse(request())->setStatusCode(403);
    }
}
