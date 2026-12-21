<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\ClientService;
use App\Services\Sales\ServiceDossier;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ClientServiceDossierController extends Controller
{
    /** Descarga el expediente de materialidad (ZIP) de un servicio vendido. */
    public function __invoke(ClientService $service, ServiceDossier $dossier): BinaryFileResponse
    {
        $service->load('client');

        return response()
            ->download($dossier->build($service), $dossier->fileName($service), ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }
}
