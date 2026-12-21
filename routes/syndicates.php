<?php

use App\Http\Controllers\Admin\SyndicateController;
use App\Http\Controllers\Syndicates\CompanyController;
use App\Http\Controllers\Syndicates\SyndicateReceiptController;
use Illuminate\Support\Facades\Route;

// Solo en marcas con los módulos de sindicatos y recibos (config/brand.php); en las demás, 404.
Route::middleware(['auth', 'verified', 'module:syndicates'])->group(function (): void {
    Route::middleware('permission:syndicate.manage')->prefix('admin')->name('admin.')->group(function (): void {
        Route::resource('syndicates', SyndicateController::class)->only(['index', 'store', 'update']);
        Route::put('informes-branches/{informesId}', [SyndicateController::class, 'pairBranch'])->whereNumber('informesId')->name('informes-branches.update');
    });
    Route::get('syndicates/{syndicate}/logo', [SyndicateController::class, 'logo'])->name('syndicates.logo');

    Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');

    Route::middleware('module:receipts')->group(function (): void {
        Route::get('syndicate-receipts', [SyndicateReceiptController::class, 'index'])->name('syndicate-receipts.index');
        Route::get('syndicate-receipts/create', [SyndicateReceiptController::class, 'create'])->name('syndicate-receipts.create');
        Route::post('syndicate-receipts', [SyndicateReceiptController::class, 'store'])->name('syndicate-receipts.store');
        Route::get('syndicate-receipts/{receipt}/pdf', [SyndicateReceiptController::class, 'pdf'])->name('syndicate-receipts.pdf');
        Route::post('syndicate-receipts/{receipt}/cancel', [SyndicateReceiptController::class, 'cancel'])->name('syndicate-receipts.cancel');
    });
});
