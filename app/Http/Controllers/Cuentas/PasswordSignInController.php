<?php

namespace App\Http\Controllers\Cuentas;

use App\Services\CuentasLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Entrar, doble factor y «olvidé mi contraseña» en el dominio de este sistema, sin pasar por cuentas.
 * Mismas URLs, nombres y pantallas que Fortify; quien comprueba es cuentas.
 */
class PasswordSignInController
{
    private const CHALLENGE = 'cuentas.reto';

    public function __construct(private CuentasLogin $cuentas) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string'], 'password' => ['required', 'string']]);
        $answer = $this->cuentas->call('entrar', [...$data, 'ip' => $request->ip()]);

        if (is_string($answer->json('reto'))) {
            $request->session()->put(self::CHALLENGE, $answer->json('reto'));

            return to_route('two-factor.login');
        }

        return $this->enter($request, $answer->json('persona'), 'email');
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        return $request->session()->has(self::CHALLENGE)
            ? Inertia::render('auth/two-factor-challenge')
            : to_route('login');
    }

    public function storeChallenge(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['nullable', 'string'], 'recovery_code' => ['nullable', 'string']]);
        $challenge = $request->session()->get(self::CHALLENGE);
        $field = filled($data['recovery_code'] ?? null) ? 'recovery_code' : 'code';
        $answer = $challenge === null ? null : $this->cuentas->call('entrar/codigo', ['reto' => $challenge, ...$data], $field);

        if ($answer === null || $answer->status() === 410) {
            $request->session()->forget(self::CHALLENGE);

            return to_route('login')->withErrors(['email' => 'Pasó mucho tiempo. Escribe tu contraseña otra vez.']);
        }

        $request->session()->forget(self::CHALLENGE);

        return $this->enter($request, $answer->json('persona'), $field);
    }

    public function forgot(Request $request): Response
    {
        return Inertia::render('auth/forgot-password', ['status' => $request->session()->get('status')]);
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $this->cuentas->call('contrasena/enlace', $request->validate(['email' => ['required', 'email']]));

        return back()->with('status', __('passwords.sent'));
    }

    public function reset(Request $request, string $token): Response
    {
        return Inertia::render('auth/reset-password', ['email' => $request->query('email'), 'token' => $token]);
    }

    public function storeReset(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email'], 'token' => ['required', 'string'], 'password' => ['required', 'string', 'confirmed']]);
        $this->cuentas->call('contrasena/nueva', $request->only(['email', 'token', 'password', 'password_confirmation']));

        return to_route('login')->with('status', __('passwords.reset'));
    }

    /** @param  array<string, mixed>  $person */
    private function enter(Request $request, array $person, string $field): RedirectResponse
    {
        $error = $this->cuentas->enter($request, $person);
        if ($error !== null) {
            throw ValidationException::withMessages([$field => $error]);
        }

        return redirect()->intended(route('dashboard'));
    }
}
