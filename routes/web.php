<?php

use App\Http\Controllers\Cuentas\AccessController;
use App\Http\Controllers\Cuentas\EmergencySignInController;
use App\Http\Controllers\Cuentas\PasswordSignInController;
use App\Http\Controllers\Cuentas\SignInController;
use App\Http\Controllers\Cuentas\WebhookController;
use App\Http\Controllers\DashboardController;
use App\Http\Middleware\VerifyCuentasSignature;
use App\Support\AppMode;
use App\Support\Cuentas;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

if (AppMode::cuentas()) {
    require __DIR__.'/cuentas.php';

    return;
}

// Gastos que entra con cuentas (CUENTAS_URL puesto).
if (Cuentas::enabled()) {
    // Entrar en este dominio. Mismas URLs y nombres que Fortify, así sirven las mismas pantallas;
    // el POST de /login reemplaza al de Fortify porque se registra después.
    Route::middleware('guest')->group(function () {
        Route::post('login', [PasswordSignInController::class, 'store'])->middleware('throttle:login')->name('login.store');
        Route::get('two-factor-challenge', [PasswordSignInController::class, 'challenge'])->name('two-factor.login');
        Route::post('two-factor-challenge', [PasswordSignInController::class, 'storeChallenge'])->middleware('throttle:10,1')->name('two-factor.login.store');
        Route::get('forgot-password', [PasswordSignInController::class, 'forgot'])->name('password.request');
        Route::post('forgot-password', [PasswordSignInController::class, 'sendLink'])->middleware('throttle:6,1')->name('password.email');
        Route::get('reset-password/{token}', [PasswordSignInController::class, 'reset'])->name('password.reset');
        Route::post('reset-password', [PasswordSignInController::class, 'storeReset'])->middleware('throttle:6,1')->name('password.update');
    });

    // Llegar desde cuentas con su sesión, para quien prefiera entrar por ahí.
    Route::get('auth/cuentas/redirect', [SignInController::class, 'redirect'])->middleware('guest')->name('cuentas.redirect');
    Route::get('auth/cuentas/callback', [SignInController::class, 'callback'])->name('cuentas.callback');
    Route::post('cuentas/aviso', WebhookController::class)
        ->withoutMiddleware(PreventRequestForgery::class)
        ->middleware('throttle:120,1')
        ->name('cuentas.aviso');
    // Cuentas cambia aquí rol, región, área y sindicatos, con los permisos que su administrador tiene aquí.
    Route::middleware([VerifyCuentasSignature::class, 'throttle:120,1'])
        ->withoutMiddleware(PreventRequestForgery::class)
        ->prefix('cuentas/acceso')->name('cuentas.acceso.')
        ->group(function () {
            Route::get('{user:cuentas_id}', [AccessController::class, 'show'])->name('show');
            Route::put('{user:cuentas_id}', [AccessController::class, 'update'])->name('update');
        });
    // Lo mismo para muchas personas en una sola llamada. Con contador propio: sin él lo agotan los avisos de una importación.
    Route::middleware([VerifyCuentasSignature::class, 'throttle:30,1,cuentas-accesos'])
        ->withoutMiddleware(PreventRequestForgery::class)
        ->prefix('cuentas/accesos')->name('cuentas.accesos.')
        ->group(function () {
            Route::get('/', [AccessController::class, 'index'])->name('index');
            Route::put('/', [AccessController::class, 'updateMany'])->name('update');
        });
}

// Entrada de emergencia (si cuentas está caído): enlace firmado de un solo uso, de `php artisan gastos:login-link`.
Route::get('entrar/emergencia/{user}', EmergencySignInController::class)->middleware('signed')->name('cuentas.emergencia');

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/admin.php';
require __DIR__.'/settings.php';
require __DIR__.'/notifications.php';
require __DIR__.'/expense-requests.php';
require __DIR__.'/budgets.php';
require __DIR__.'/expense-concepts.php';
require __DIR__.'/approval-policies.php';
require __DIR__.'/reports.php';
require __DIR__.'/syndicates.php';
require __DIR__.'/sales.php';
