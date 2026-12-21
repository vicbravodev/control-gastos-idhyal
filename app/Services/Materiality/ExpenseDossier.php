<?php

namespace App\Services\Materiality;

use App\Enums\ExpenseReportStatus;
use App\Models\Attachment;
use App\Models\ExpenseReport;
use App\Models\ExpenseReportEvidence;
use App\Models\ExpenseRequest;
use App\Services\ExpenseRequests\ExpenseRequestDocumentEventTimelinePresenter;
use App\Services\Sat\ExpenseReportFiscalWarnings;
use App\Support\PdfDocument;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Expediente de materialidad de una solicitud: un ZIP con un resumen en PDF y todos
 * sus archivos (cotizaciones, pagos, facturas, evidencia y liquidación), listo para
 * entregar ante una revisión del SAT.
 */
final class ExpenseDossier
{
    public function __construct(
        private readonly ExpenseRequestDocumentEventTimelinePresenter $timeline,
    ) {}

    public function fileName(ExpenseRequest $expenseRequest): string
    {
        return 'expediente-'.Str::slug($expenseRequest->folio ?? (string) $expenseRequest->id).'.zip';
    }

    /**
     * Arma el ZIP en un archivo temporal y regresa su ruta. Quien llama lo borra.
     */
    public function build(ExpenseRequest $expenseRequest): string
    {
        $expenseRequest->loadMissing([
            'user',
            'expenseConcept',
            'attachments',
            'approvals.approver',
            'approvals.actor',
            'payments.attachments',
            'payments.recordedBy',
            'settlement.attachments',
            'expenseReports.attachments',
            'expenseReports.evidence.attachment',
            'expenseReports.evidence.uploadedBy',
            'documentEvents.actor',
        ]);

        $path = tempnam(sys_get_temp_dir(), 'expediente-');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el expediente.');
        }

        $zip->addFromString('00-resumen.pdf', $this->summaryPdf($expenseRequest));

        foreach ($expenseRequest->attachments as $attachment) {
            $this->addAttachment($zip, '01-solicitud', $attachment);
        }

        foreach ($expenseRequest->payments as $i => $payment) {
            foreach ($payment->attachments as $attachment) {
                $this->addAttachment($zip, '02-pagos/pago-'.($i + 1), $attachment);
            }
        }

        foreach ($this->reports($expenseRequest) as $i => $report) {
            $folder = sprintf('03-comprobaciones/%02d-%s', $i + 1, Str::slug($report->label ?? $report->cfdi_emisor_nombre ?? 'comprobante') ?: 'comprobante');

            foreach ($report->attachments as $attachment) {
                $this->addAttachment($zip, $folder, $attachment);
            }

            foreach ($report->evidence as $evidence) {
                if ($evidence->attachment !== null) {
                    $this->addAttachment($zip, $folder.'/evidencia/'.$evidence->kind->value, $evidence->attachment);
                }
            }
        }

        foreach ($expenseRequest->settlement?->attachments ?? [] as $attachment) {
            $this->addAttachment($zip, '04-liquidacion', $attachment);
        }

        $zip->close();

        return $path;
    }

    /**
     * @return list<ExpenseReport>
     */
    private function reports(ExpenseRequest $expenseRequest): array
    {
        return $expenseRequest->expenseReports
            ->reject(fn (ExpenseReport $r): bool => $r->status === ExpenseReportStatus::Cancelled)
            ->sortBy('id')
            ->values()
            ->all();
    }

    private function summaryPdf(ExpenseRequest $expenseRequest): string
    {
        $reports = collect($this->reports($expenseRequest))->map(fn (ExpenseReport $r): array => [
            'report' => $r,
            'fiscal_warnings' => ExpenseReportFiscalWarnings::for($r),
            'evidence' => $r->evidence->map(fn (ExpenseReportEvidence $e): array => [
                'label' => $e->kind->label(),
                'note' => $e->note,
                'file' => $e->attachment?->original_filename,
                'by' => $e->uploadedBy?->name,
                'at' => $e->created_at,
            ])->all(),
            'missing' => array_map(fn ($k) => $k->label(), ExpenseEvidenceRequirements::missingKinds($r)),
        ]);

        return PdfDocument::make('pdf.expense-request-dossier', [
            'expenseRequest' => $expenseRequest,
            'generatedAt' => now(),
            'reports' => $reports,
            'travelWarnings' => TravelExpenseWarnings::for($expenseRequest),
            'profile' => ExpenseEvidenceRequirements::profileFor($expenseRequest),
            'timeline' => $this->timeline->present($expenseRequest->documentEvents),
        ])->output();
    }

    private function addAttachment(ZipArchive $zip, string $folder, Attachment $attachment): void
    {
        $disk = Storage::disk($attachment->disk);

        if (! $disk->exists($attachment->path)) {
            $zip->addFromString($folder.'/FALTA-'.$this->safeName($attachment).'.txt', 'El archivo no se encontró en el almacenamiento.');

            return;
        }

        $name = $folder.'/'.$this->safeName($attachment);

        // Dos archivos con el mismo nombre en la misma carpeta: se numeran.
        for ($n = 2; $zip->locateName($name) !== false; $n++) {
            $name = $folder.'/'.pathinfo($this->safeName($attachment), PATHINFO_FILENAME).'-'.$n.'.'.pathinfo($this->safeName($attachment), PATHINFO_EXTENSION);
        }

        $zip->addFromString($name, (string) $disk->get($attachment->path));
    }

    private function safeName(Attachment $attachment): string
    {
        $original = $attachment->original_filename ?: basename($attachment->path);
        $extension = Str::lower(pathinfo($original, PATHINFO_EXTENSION));
        $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'archivo';

        return $extension === '' ? $base : $base.'.'.$extension;
    }
}
