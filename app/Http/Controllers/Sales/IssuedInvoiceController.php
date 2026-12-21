<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\ClientService;
use App\Models\IssuedInvoice;
use App\Services\Sales\IssuedInvoiceRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Facturas emitidas de un servicio: alta con XML y/o PDF, cobro, baja y descarga. */
class IssuedInvoiceController extends Controller
{
    public function store(Request $request, ClientService $service, IssuedInvoiceRecorder $recorder): RedirectResponse
    {
        $request->validate([
            'xml' => ['nullable', 'file', 'max:2048', 'mimes:xml', 'required_without:pdf'],
            'pdf' => ['nullable', 'file', 'max:10240', 'mimes:pdf', 'required_without:xml'],
            // Sin XML, los datos se capturan a mano.
            'folio' => ['nullable', 'string', 'max:64', 'required_without:xml'],
            'issued_on' => ['nullable', 'date', 'required_without:xml'],
            'total_cents' => ['nullable', 'integer', 'min:1', 'required_without:xml'],
        ], [
            'xml.required_without' => __('Sube el XML o el PDF de la factura.'),
            'pdf.required_without' => __('Sube el XML o el PDF de la factura.'),
            'folio.required_without' => __('Sin XML, escribe el folio de la factura.'),
            'issued_on.required_without' => __('Sin XML, escribe la fecha de la factura.'),
            'total_cents.required_without' => __('Sin XML, escribe el total de la factura.'),
        ]);

        $invoice = $recorder->record(
            $service->load('client'),
            $request->user(),
            $request->file('xml'),
            $request->file('pdf'),
            $request->only(['folio', 'issued_on', 'total_cents']),
        );

        return redirect()->to(route('sales.services.show', $service).'#factura-'.$invoice->id)
            ->with('status', __('Factura registrada.'));
    }

    /** Registra el cobro de la factura. */
    public function update(Request $request, IssuedInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'collected_on' => ['nullable', 'date', 'before_or_equal:today'],
            'collected_amount_cents' => ['nullable', 'integer', 'min:1', 'required_with:collected_on'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
        ], [
            'collected_amount_cents.required_with' => __('Escribe cuánto se cobró.'),
        ]);

        $invoice->update($data);

        return redirect()->to(route('sales.services.show', $invoice->client_service_id).'#factura-'.$invoice->id)
            ->with('status', __('Cobro guardado.'));
    }

    public function destroy(Request $request, IssuedInvoice $invoice): RedirectResponse
    {
        $serviceId = $invoice->client_service_id;
        DB::transaction(fn () => $invoice->removeBy($request->user()));

        return redirect()->route('sales.services.show', $serviceId)->with('status', __('Factura quitada.'));
    }

    public function file(IssuedInvoice $invoice, Attachment $attachment): SymfonyResponse
    {
        abort_unless($attachment->attachable_type === $invoice->getMorphClass() && (int) $attachment->attachable_id === $invoice->id, 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_filename);
    }
}
