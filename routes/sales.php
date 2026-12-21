<?php

use App\Http\Controllers\Sales\ClientController;
use App\Http\Controllers\Sales\ClientServiceController;
use App\Http\Controllers\Sales\ClientServiceDossierController;
use App\Http\Controllers\Sales\IssuedInvoiceController;
use App\Http\Controllers\Sales\IssuedInvoiceEvidenceController;
use Illuminate\Support\Facades\Route;

// Materialidad de ventas: solo en marcas con el módulo (config/brand.php); en las demás, 404.
Route::middleware(['auth', 'verified', 'module:sales', 'permission:sales.view'])
    ->prefix('ventas')->name('sales.')
    ->group(function (): void {
        Route::get('empresas', [ClientController::class, 'index'])->name('clients.index');
        Route::get('empresas/{client}', [ClientController::class, 'show'])->name('clients.show');
        Route::get('servicios/{service}', [ClientServiceController::class, 'show'])->name('services.show');
        Route::get('servicios/{service}/expediente', ClientServiceDossierController::class)->name('services.dossier');
        Route::get('facturas/{invoice}/archivos/{attachment}', [IssuedInvoiceController::class, 'file'])->name('invoices.file');
        Route::get('facturas/{invoice}/evidencia/{evidence}', [IssuedInvoiceEvidenceController::class, 'download'])->name('invoices.evidence.download');

        Route::middleware('permission:sales.manage')->group(function (): void {
            Route::post('empresas', [ClientController::class, 'store'])->name('clients.store');
            Route::put('empresas/{client}', [ClientController::class, 'update'])->name('clients.update');
            Route::post('empresas/{client}/servicios', [ClientServiceController::class, 'store'])->name('services.store');
            Route::put('servicios/{service}', [ClientServiceController::class, 'update'])->name('services.update');
            Route::post('servicios/{service}/facturas', [IssuedInvoiceController::class, 'store'])->name('invoices.store');
            Route::put('facturas/{invoice}', [IssuedInvoiceController::class, 'update'])->name('invoices.update');
            Route::delete('facturas/{invoice}', [IssuedInvoiceController::class, 'destroy'])->name('invoices.destroy');
            Route::post('facturas/{invoice}/evidencia', [IssuedInvoiceEvidenceController::class, 'store'])->name('invoices.evidence.store');
            Route::delete('facturas/{invoice}/evidencia/{evidence}', [IssuedInvoiceEvidenceController::class, 'destroy'])->name('invoices.evidence.destroy');
        });
    });
