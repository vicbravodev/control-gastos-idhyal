<?php

namespace App\Http\Controllers\Sales;

use App\Enums\SaleEvidenceKind;
use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\IssuedInvoice;
use App\Models\IssuedInvoiceEvidence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Evidencia de una factura emitida: contrato, entrega, cobro u otra. */
class IssuedInvoiceEvidenceController extends Controller
{
    public function store(Request $request, IssuedInvoice $invoice): RedirectResponse
    {
        $request->validate([
            'kind' => ['required', Rule::enum(SaleEvidenceKind::class)],
            'note' => ['nullable', 'string', 'max:2000', 'required_without:file'],
            'file' => [
                'nullable', 'file', 'required_without:note',
                'mimes:'.config('expense_requests.submission_attachments_mime_extensions'),
                'max:'.(int) config('expense_requests.submission_attachments_max_kb'),
            ],
        ], [
            'note.required_without' => __('Sube un archivo o describe la evidencia.'),
            'file.required_without' => __('Sube un archivo o describe la evidencia.'),
        ]);

        DB::transaction(function () use ($request, $invoice): void {
            $evidence = $invoice->evidence()->create([
                'kind' => $request->string('kind')->toString(),
                'note' => $request->filled('note') ? trim($request->string('note')->toString()) : null,
                'uploaded_by_user_id' => $request->user()->id,
            ]);

            $file = $request->file('file');
            if ($file === null) {
                return;
            }

            $invoice->loadMissing('service');
            $path = $file->store($invoice->service->filesDirectory('evidencia/'.$invoice->id));
            if ($path === false) {
                throw new \RuntimeException(__('No se pudo guardar la evidencia.'));
            }

            Attachment::query()->create([
                'attachable_type' => $evidence->getMorphClass(),
                'attachable_id' => $evidence->getKey(),
                'uploaded_by_user_id' => $request->user()->id,
                'disk' => config('filesystems.default'),
                'path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size_bytes' => $file->getSize(),
            ]);
        });

        return redirect()->to(route('sales.services.show', $invoice->client_service_id).'#factura-'.$invoice->id)
            ->with('status', __('Evidencia agregada.'));
    }

    public function destroy(Request $request, IssuedInvoice $invoice, IssuedInvoiceEvidence $evidence): RedirectResponse
    {
        abort_unless((int) $evidence->issued_invoice_id === $invoice->id, 404);
        DB::transaction(fn () => $evidence->removeBy($request->user()));

        return redirect()->to(route('sales.services.show', $invoice->client_service_id).'#factura-'.$invoice->id)
            ->with('status', __('Evidencia quitada.'));
    }

    public function download(IssuedInvoice $invoice, IssuedInvoiceEvidence $evidence): SymfonyResponse
    {
        abort_unless((int) $evidence->issued_invoice_id === $invoice->id, 404);
        $attachment = $evidence->attachment;
        abort_if($attachment === null, 404);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_filename);
    }
}
