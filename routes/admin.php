<?php

use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\RegionController;
use App\Http\Controllers\Admin\RegionStatesController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\StaffUserController;
use App\Http\Controllers\Admin\StateController;
use App\Http\Controllers\Admin\UserSearchController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('regions/{region}/states', RegionStatesController::class)->name('regions.states');
    // Catálogos: alta y edición viven en el panel de cada lista.
    Route::resource('regions', RegionController::class)->except(['show', 'create', 'edit']);
    Route::resource('states', StateController::class)->except(['show', 'create', 'edit']);
    Route::resource('departments', DepartmentController::class)->except(['show', 'create', 'edit']);
    Route::resource('roles', RoleController::class)->except(['show']);
    Route::resource('users', StaffUserController::class)->except(['show', 'destroy']);

    Route::post('users/{user}/deactivate', [StaffUserController::class, 'deactivate'])->name('users.deactivate');
    Route::post('users/{user}/reactivate', [StaffUserController::class, 'reactivate'])->name('users.reactivate');

    Route::get('users-search', UserSearchController::class)->name('users.search');
});
