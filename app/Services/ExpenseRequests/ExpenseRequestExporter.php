<?php

namespace App\Services\ExpenseRequests;

use App\Models\ExpenseRequest;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExpenseRequestExporter
{
    /**
     * @param  Builder<ExpenseRequest>  $query  ya filtrada como la lista
     */
    public function download(Builder $query): StreamedResponse
    {
        $filename = 'solicitudes-'.now()->format('Y-m-d').'.xlsx';

        return new StreamedResponse(function () use ($query): void {
            $writer = new XlsxWriter;
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName('Solicitudes');
            $writer->addRow(Row::fromValuesWithStyle([
                'Folio', 'Concepto', 'Descripción', 'Solicitante', 'Tipo', 'Región', 'Creada', 'Estado', 'Monto solicitado', 'Monto aprobado',
            ], new Style(fontBold: true)));

            $query->with(['expenseConcept', 'user.state.region', 'state.region'])
                ->orderByDesc('id')
                ->lazy(500)
                ->each(function (ExpenseRequest $r) use ($writer): void {
                    $writer->addRow(Row::fromValues([
                        $r->folio ?? '#'.$r->id,
                        $r->conceptLabel(),
                        $r->concept_description ?? '',
                        $r->user?->name ?? '',
                        $r->is_reimbursement ? 'Reembolso' : 'Anticipo',
                        ExpenseRequestList::region($r),
                        $r->created_at?->format('Y-m-d') ?? '',
                        ExpenseRequestList::LABELS[$r->status->value] ?? $r->status->label(),
                        $r->requested_amount_cents / 100,
                        $r->approved_amount_cents === null ? '' : $r->approved_amount_cents / 100,
                    ]));
                });

            $writer->close();
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
}
