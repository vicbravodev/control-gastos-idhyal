<?php

use App\Http\Controllers\DashboardController;
use App\Support\AppMode;
use Illuminate\Support\Facades\Route;

if (AppMode::cuentas()) {
    require __DIR__.'/cuentas.php';

    return;
}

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
