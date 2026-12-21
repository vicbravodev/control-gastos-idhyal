<?php

namespace App\Providers;

use App\Cuentas\Http\FullPageLoginResponse;
use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Http\Responses\CuentasLogoutResponse;
use App\Support\AppMode;
use App\Support\Cuentas;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Fortify;
use Laravel\Passport\Passport;

/**
 * El mismo código corre como gastos (una empresa) o como cuentas (inicio de sesión único).
 * Aquí se separa lo que depende del modo: base de datos, modelo de usuario y Passport.
 * Las rutas se eligen en routes/web.php y la agenda en bootstrap/app.php.
 */
class CuentasServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (! AppMode::cuentas()) {
            Passport::ignoreRoutes();

            if (Cuentas::enabled()) {
                // Contraseña, recuperación y doble factor viven en cuentas.
                config(['fortify.features' => []]);
                $this->app->singleton(LogoutResponse::class, CuentasLogoutResponse::class);
            }

            return;
        }

        // Migraciones propias (database/cuentas/migrations): cuentas no lleva las tablas de gastos.
        $this->app->useDatabasePath(base_path('database/cuentas'));

        $this->app->singleton(LoginResponse::class, FullPageLoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, FullPageLoginResponse::class);

        config([
            'auth.providers.users.model' => Account::class,
            'auth.guards.api' => ['driver' => 'passport', 'provider' => 'users'],
            'app.name' => 'Cuentas',
            'fortify.home' => '/',
            // Invitaciones: 24 horas para crear la contraseña.
            'auth.passwords.users.expire' => 1440,
            'mail.from.name' => 'Cuentas',
        ]);
    }

    public function boot(): void
    {
        if (Cuentas::enabled()) {
            // Entrar siempre es por cuentas: /login manda allá y el formulario local no acepta a nadie.
            Fortify::loginView(fn () => redirect()->route('cuentas.redirect'));
            Fortify::authenticateUsing(fn () => null);

            return;
        }

        if (! AppMode::cuentas()) {
            return;
        }

        Passport::useClientModel(Client::class);
        // En local (Sail en Mac) el volumen muestra las llaves con permisos 770 y Passport las rechazaría.
        // En producción las llaves llegan por variable de entorno, no como archivo.
        Passport::$validateKeyPermissions = ! $this->app->isLocal();
        // La llave solo sirve para preguntar quién es la persona, justo después de entrar.
        Passport::tokensExpireIn(now()->addMinutes(5));
        Passport::refreshTokensExpireIn(now()->addMinutes(5));
        // Nunca se muestra: Client::skipsAuthorization() siempre es true.
        Passport::authorizationView(fn () => abort(403));

        // Una invitación pinta el correo con la marca de su empresa; después vuelve la de siempre.
        $brand = config('brand.key');
        Event::listen(MessageSent::class, fn () => config(['brand.key' => $brand]));

        // Quien está dado de baja no entra, aunque sepa su contraseña.
        Fortify::authenticateUsing(function (Request $request): ?Account {
            $account = Account::where('email', mb_strtolower(trim((string) $request->input('email'))))->first();

            return $account?->isActive() && $account->password !== null && Hash::check((string) $request->input('password'), $account->password)
                ? $account
                : null;
        });
    }
}
