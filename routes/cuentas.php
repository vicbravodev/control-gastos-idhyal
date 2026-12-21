<?php

use App\Cuentas\Http\Controllers\HomeController;
use App\Cuentas\Http\Controllers\MeController;
use App\Cuentas\Http\Controllers\SignOutController;
use Illuminate\Support\Facades\Route;

// Rutas del modo cuentas (APP_MODE=cuentas). Fortify pone entrar, contraseña y doble factor; Passport, /oauth.

Route::get('/', HomeController::class)->middleware('auth')->name('home');

// Cada gastos pregunta aquí quién es la persona, con la llave que le dio /oauth/token.
Route::get('api/me', MeController::class)->middleware(['auth:api', 'throttle:60,1'])->name('cuentas.me');

// Salir de cuentas y volver al sistema desde el que se salió.
Route::get('salir', SignOutController::class)->name('cuentas.salir');
