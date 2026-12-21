<?php

namespace App\Services\Sales;

use App\Models\Attachment;
use App\Models\ClientService;
use App\Models\IssuedInvoice;
use App\Support\PdfDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Expediente de materialidad de un servicio vendido: un ZIP con un resumen en PDF y, por factura,
 * su XML, su PDF y su evidencia (acuerdo, entrega y cobro).
 */
final class ServiceDossier
{
    public function fileName(ClientService $service): string
    {
        return 'expediente-venta-'.Str::slug($service->client->name.'-'.$service->name).'.zip';
    }

    public function build(ClientService $service): string
    {
        $service->loadMissing([
            'client',
            'invoices' => fn ($q) => $q->orderBy('issued_at')->orderBy('id'),
            'invoices.attachments',
            'invoices.evidence.attachment',
            'invoices.evidence.uploadedBy',
        ]);

        $path = tempnam(sys_get_temp_dir(), 'expediente-venta-');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el expediente.');
        }

        $zip->addFromString('00-resumen.pdf', PdfDocument::make('pdf.sale-service-dossier', [
            'service' => $service,
            'invoices' => $service->invoices->map(fn (IssuedInvoice $i): array => SaleMateriality::present($i))->all(),
            'generatedAt' => now(),
        ])->output());

        foreach ($service->invoices as $n => $invoice) {
            $folder = sprintf('%02d-%s', $n + 1, Str::slug($invoice->label()) ?: 'factura');

            foreach ($invoice->attachments as $attachment) {
                $this->add($zip, $folder, $attachment);
            }

            foreach ($invoice->evidence as $evidence) {
                if ($evidence->attachment !== null) {
                    $this->add($zip, $folder.'/evidencia/'.$evidence->kind->value, $evidence->attachment);
                }
            }
        }

        $zip->close();

        return $path;
    }

    private function add(ZipArchive $zip, string $folder, Attachment $attachment): void
    {
        $original = $attachment->original_filename ?: basename($attachment->path);
        $extension = Str::lower(pathinfo($original, PATHINFO_EXTENSION));
        $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'archivo';
        $disk = Storage::disk($attachment->disk);

        if (! $disk->exists($attachment->path)) {
            $zip->addFromString($folder.'/FALTA-'.$base.'.txt', 'El archivo no se encontró en el almacenamiento.');

            return;
        }

        $name = $folder.'/'.$base.($extension !== '' ? '.'.$extension : '');
        for ($i = 2; $zip->locateName($name) !== false; $i++) {
            $name = $folder.'/'.$base.'-'.$i.($extension !== '' ? '.'.$extension : '');
        }

        $zip->addFromString($name, (string) $disk->get($attachment->path));
    }
}
