<?php

use App\Http\Controllers\Settings\NotificationPreferenceController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Nadie borra su propia cuenta: en un sistema contable las bajas se marcan, no se borran.
    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/notification-preferences', [NotificationPreferenceController::class, 'edit'])
        ->name('notification-preferences.edit');
    Route::put('settings/notification-preferences', [NotificationPreferenceController::class, 'update'])
        ->name('notification-preferences.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
