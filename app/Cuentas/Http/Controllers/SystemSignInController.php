<?php

namespace App\Cuentas\Http\Controllers;

use App\Actions\Fortify\ResetUserPassword;
use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Cuentas\Notifications\PasswordLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * Cada sistema tiene su propia pantalla para entrar, en su dominio; aquí se comprueba lo que la persona
 * escribió allá. La contraseña y el doble factor siguen viviendo solo en cuentas.
 */
class SystemSignInController
{
    private const CHALLENGE_MINUTES = 10;

    /** Correo y contraseña. Responde la persona o, si tiene doble factor, un reto para mandar el código. */
    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
            'ip' => ['nullable', 'string'],
        ]);
        $email = $this->email($data['email']);

        // La cuenta de intentos es una sola para todos los sistemas.
        $this->limit('entrar:'.$email.'|'.($data['ip'] ?? ''), 'email');

        $account = Account::where('email', $email)->first();
        if ($account === null || ! $account->isActive() || $account->password === null || ! Hash::check($data['password'], $account->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if ($account->hasEnabledTwoFactorAuthentication()) {
            $challenge = Str::random(64);
            Cache::put($this->challengeKey($request, $challenge), $account->id, now()->addMinutes(self::CHALLENGE_MINUTES));

            return response()->json(['reto' => $challenge]);
        }

        return $this->person($request, $account);
    }

    /** Código de la app o de recuperación. */
    public function code(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reto' => ['required', 'string'],
            'code' => ['nullable', 'string'],
            'recovery_code' => ['nullable', 'string'],
        ]);
        $key = $this->challengeKey($request, $data['reto']);
        $account = Account::find(Cache::get($key));
        abort_if($account === null || ! $account->isActive() || ! $account->hasEnabledTwoFactorAuthentication(), 410);

        $field = filled($data['recovery_code'] ?? null) ? 'recovery_code' : 'code';
        // Por persona y no por reto: con la contraseña se pueden pedir muchos retos.
        $this->limit('codigo:'.$account->id, $field);

        if ($field === 'recovery_code') {
            $valid = collect($account->recoveryCodes())->first(fn (string $code) => hash_equals($code, $data['recovery_code']));
            if ($valid !== null) {
                $account->replaceRecoveryCode($valid);
            }
        } else {
            $valid = filled($data['code'] ?? null)
                && app(TwoFactorAuthenticationProvider::class)->verify(decrypt($account->two_factor_secret), $data['code']);
        }

        if (! $valid) {
            throw ValidationException::withMessages([$field => 'El código no es correcto.']);
        }

        Cache::forget($key);

        return $this->person($request, $account);
    }

    /** «Olvidé mi contraseña». Responde igual exista o no el correo, para no revelar quién tiene cuenta. */
    public function sendLink(Request $request): Response
    {
        $email = $this->email($request->validate(['email' => ['required', 'email']])['email']);
        $account = Account::where('email', $email)->first();
        $client = $this->client($request);

        if ($account?->canEnter($client)) {
            RateLimiter::attempt('enlace:'.$account->id, 1, fn () => $account->notify(new PasswordLink($client)));
        }

        return response()->noContent();
    }

    /** Guarda la contraseña elegida desde el enlace del correo (invitación u olvido). */
    public function resetPassword(Request $request, ResetUserPassword $action): Response
    {
        $data = $request->validate(['email' => ['required', 'email'], 'token' => ['required', 'string'], 'password' => ['required', 'string']]);

        $status = Password::broker()->reset(
            ['email' => $this->email($data['email']), 'token' => $data['token'], 'password' => $data['password']],
            fn (Account $account) => $action->reset($account, $request->only(['password', 'password_confirmation'])),
        );

        if ($status !== Password::PASSWORD_RESET) {
            // El mismo mensaje exista o no el correo.
            throw ValidationException::withMessages(['email' => __('passwords.token')]);
        }

        return response()->noContent();
    }

    /** Cambia la contraseña de quien ya entró en su sistema; siempre pide la actual. */
    public function changePassword(Request $request, ResetUserPassword $action): Response
    {
        $data = $request->validate(['cuentas_id' => ['required', 'uuid'], 'current_password' => ['required', 'string']]);
        $account = Account::where('uuid', $data['cuentas_id'])->first();
        abort_unless($account?->canEnter($this->client($request)), 403);

        $this->limit('cambio:'.$account->id, 'current_password');
        if ($account->password === null || ! Hash::check($data['current_password'], $account->password)) {
            throw ValidationException::withMessages(['current_password' => __('auth.password')]);
        }

        $action->reset($account, $request->only(['password', 'password_confirmation']));

        return response()->noContent();
    }

    private function person(Request $request, Account $account): JsonResponse
    {
        // El acceso se decide aquí, no en cada sistema, y solo se dice a quien ya demostró quién es.
        abort_unless($account->canEnter($this->client($request)), 403, 'Sin acceso a este sistema.');

        return response()->json(['persona' => $account->toPerson()]);
    }

    private function client(Request $request): Client
    {
        return $request->attributes->get('sistema');
    }

    /** El reto solo sirve en el sistema que lo pidió. */
    private function challengeKey(Request $request, string $challenge): string
    {
        return 'reto:'.$this->client($request)->id.':'.hash('sha256', $challenge);
    }

    private function email(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function limit(string $key, string $field): void
    {
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([$field => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        RateLimiter::hit($key);
    }
}
