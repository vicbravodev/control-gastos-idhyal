<?php

namespace App\Providers;

use App\Cuentas\Models\Account;
use App\Cuentas\Models\Client;
use App\Support\AppMode;
use Illuminate\Support\ServiceProvider;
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

            return;
        }

        // Migraciones propias (database/cuentas/migrations): cuentas no lleva las tablas de gastos.
        $this->app->useDatabasePath(base_path('database/cuentas'));

        config([
            'auth.providers.users.model' => Account::class,
            'auth.guards.api' => ['driver' => 'passport', 'provider' => 'users'],
            'app.name' => 'Cuentas',
            'fortify.home' => '/',
            'mail.from.name' => 'Cuentas',
        ]);
    }

    public function boot(): void
    {
        if (! AppMode::cuentas()) {
            return;
        }

        Passport::useClientModel(Client::class);
        // La llave solo sirve para preguntar quién es la persona, justo después de entrar.
        Passport::tokensExpireIn(now()->addMinutes(5));
        Passport::refreshTokensExpireIn(now()->addMinutes(5));
        // Nunca se muestra: Client::skipsAuthorization() siempre es true.
        Passport::authorizationView(fn () => abort(403));
    }
}
