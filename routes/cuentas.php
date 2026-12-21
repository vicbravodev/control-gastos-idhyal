<?php

use App\Cuentas\Http\Controllers\AccountController;
use App\Cuentas\Http\Controllers\BulkAccessController;
use App\Cuentas\Http\Controllers\HomeController;
use App\Cuentas\Http\Controllers\MeController;
use App\Cuentas\Http\Controllers\SecurityController;
use App\Cuentas\Http\Controllers\SignOutController;
use App\Cuentas\Http\Controllers\SystemSignInController;
use App\Cuentas\Http\Middleware\EnsureAdmin;
use App\Cuentas\Http\Middleware\VerifySystemSignature;
use App\Http\Controllers\Settings\SecurityController as PasswordController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

// Rutas del modo cuentas (APP_MODE=cuentas). Fortify pone entrar, contraseña olvidada y doble factor;
// Passport, /oauth. Las páginas usan URLs fijas: Wayfinder se genera en modo gastos.

Route::get('/', HomeController::class)->middleware('auth')->name('home');

// Cada gastos pregunta aquí quién es la persona, con la llave que le dio /oauth/token.
Route::get('api/me', MeController::class)->middleware(['auth:api', 'throttle:60,1'])->name('cuentas.me');

// Cada sistema tiene su pantalla para entrar en su dominio y aquí se comprueba. Llamadas firmadas, de servidor a servidor.
Route::middleware([VerifySystemSignature::class])
    ->withoutMiddleware(PreventRequestForgery::class)
    ->prefix('api')->name('cuentas.api.')
    ->group(function () {
        Route::post('entrar', [SystemSignInController::class, 'password'])->name('entrar');
        Route::post('entrar/codigo', [SystemSignInController::class, 'code'])->name('codigo');
        Route::post('contrasena/enlace', [SystemSignInController::class, 'sendLink'])->name('enlace');
        Route::post('contrasena/nueva', [SystemSignInController::class, 'resetPassword'])->name('nueva');
        Route::post('contrasena/cambio', [SystemSignInController::class, 'changePassword'])->name('cambio');
    });

// Salir de cuentas y volver al sistema desde el que se salió.
Route::get('salir', SignOutController::class)->name('cuentas.salir');

Route::middleware('auth')->group(function () {
    // Mismas URLs y nombres que en gastos, para que el front compilado sirva en los dos modos.
    Route::get('settings/security', SecurityController::class)->middleware('password.confirm')->name('security.edit');
    Route::put('settings/password', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('user-password.update');
});

Route::middleware(['auth', EnsureAdmin::class])->whereNumber('account')->prefix('usuarios')->name('cuentas.usuarios.')->group(function () {
    Route::get('/', [AccountController::class, 'index'])->name('index');
    Route::get('nuevo', [AccountController::class, 'create'])->name('create');
    Route::post('/', [AccountController::class, 'store'])->name('store');
    Route::post('invitaciones', [AccountController::class, 'inviteMany'])->name('invite-many');
    Route::post('invitaciones/detener', [AccountController::class, 'stopInvitations'])->name('stop-invitations');
    // Rol, región, área y sindicatos de muchas personas a la vez en un gastos.
    Route::get('accesos', [BulkAccessController::class, 'index'])->name('bulk-access');
    Route::put('accesos/{client}', [BulkAccessController::class, 'update'])->whereUuid('client')->name('bulk-access.update');
    Route::get('{account}', [AccountController::class, 'edit'])->name('edit');
    Route::put('{account}', [AccountController::class, 'update'])->name('update');
    Route::post('{account}/baja', [AccountController::class, 'deactivate'])->name('deactivate');
    Route::post('{account}/alta', [AccountController::class, 'reactivate'])->name('reactivate');
    Route::post('{account}/invitacion', [AccountController::class, 'invite'])->name('invite');
    Route::put('{account}/acceso/{client}', [AccountController::class, 'updateAccess'])->name('access');
});
