<?php

use App\Cuentas\Jobs\SendInvitations;
use App\Cuentas\Models\Account;
use App\Http\Middleware\EnsureBrandModule;
use App\Http\Middleware\EnsureCuentasSession;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\AppMode;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance']);

        $middleware->web(append: [
            HandleAppearance::class,
            EnsureUserIsActive::class,
            HandleInertiaRequests::class,
            // Después de Inertia: la pantalla de «acceso pendiente» necesita los datos compartidos.
            EnsureCuentasSession::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'permission' => EnsurePermission::class,
            'module' => EnsureBrandModule::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->withSchedule(function (Schedule $schedule): void {
        if (AppMode::cuentas()) {
            $schedule->command('passport:purge')->daily();
            $schedule->job(new SendInvitations)->everyMinute()->when(fn () => Account::query()->invitationQueue()->exists());

            return;
        }

        $schedule->command('settlements:send-pending-reminders')->daily();
        // Verificación con el SAT (solo hace algo en marcas con verifies_cfdi_with_sat).
        $schedule->command('sat:sync-69b')->weeklyOn(1, '05:00');
        $schedule->command('sat:recheck-cfdis')->weeklyOn(1, '06:00');
        $schedule->command('sat:recheck-cfdis --pending')->hourly();
    })
    ->create();
