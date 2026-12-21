import { Download, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import { Monto } from '@/components/monto';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/dates';
import { cn } from '@/lib/utils';
import ExpenseReportCfdiCard from './expense-report-cfdi-card';
import ExpenseReportEvidence from './expense-report-evidence';
import type { ExpenseReportSummary } from './types';

/** Una comprobación como libro: emisor, folio fiscal, fecha y monto, con total. */
export default function ExpenseReportSummaryCard({
    expenseRequestId,
    report,
    canDownloadPdf,
    canDownloadXml,
}: {
    expenseRequestId: number;
    report: ExpenseReportSummary;
    canDownloadPdf: boolean;
    canDownloadXml: boolean;
}) {
    const [cfdiOpen, setCfdiOpen] = useState(false);
    const cfdi = report.cfdi;
    const fileUrl = (id: number) =>
        ExpenseRequestController.downloadExpenseReportVerificationAttachment.url(
            { expense_request: expenseRequestId, attachment: id },
        );
    const missing =
        report.document_type === 'factura'
            ? !report.has_pdf_and_xml
            : report.verification_pdf_attachment_id == null;

    const warnings = report.fiscal_warnings ?? [];
    const satTone = {
        vigente: 'bg-done-soft text-done-ink',
        cancelado: 'bg-danger-soft text-danger-ink',
        no_encontrado: 'bg-pending-soft text-pending-ink',
    } as const;

    return (
        <div className="flex flex-col">
            {warnings.length > 0 ? (
                <div
                    role="alert"
                    className="mx-5 mt-4 flex gap-3 rounded-sm border border-danger-ink/30 bg-danger-soft px-4 py-3 text-sm text-danger-ink"
                >
                    <TriangleAlert
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden
                    />
                    <div>
                        <b className="block font-semibold">
                            {warnings.length === 1
                                ? 'Aviso fiscal'
                                : `${warnings.length} avisos fiscales`}
                        </b>
                        <ul className="mt-1 list-disc ps-4">
                            {warnings.map((w) => (
                                <li key={w}>{w}</li>
                            ))}
                        </ul>
                    </div>
                </div>
            ) : null}
            <div className="overflow-x-auto">
                <table className="w-full min-w-[560px] text-sm">
                    <thead className="bg-sunken text-left">
                        <tr className="t-overline">
                            <th className="px-5 py-2 font-medium">
                                Emisor y concepto
                            </th>
                            <th className="px-5 py-2 font-medium">
                                Folio fiscal
                            </th>
                            <th className="px-5 py-2 font-medium">Fecha</th>
                            <th className="px-5 py-2 text-right font-medium">
                                Declarado
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr className="border-b-2 border-double border-line-strong">
                            <td className="px-5 py-3">
                                <span className="block font-medium">
                                    {cfdi?.emisor_nombre ??
                                        report.label ??
                                        report.document_type_label}
                                </span>
                                <span className="text-xs text-ink-3">
                                    {cfdi?.conceptos[0]?.descripcion ??
                                        report.document_type_label}
                                    {cfdi?.emisor_rfc
                                        ? ` · ${cfdi.emisor_rfc}`
                                        : ''}
                                </span>
                            </td>
                            <td className="px-5 py-3">
                                {cfdi ? (
                                    <>
                                        <span className="t-folio block">
                                            {[cfdi.serie, cfdi.folio]
                                                .filter(Boolean)
                                                .join(' / ') || '—'}
                                        </span>
                                        <span className="block max-w-[180px] truncate font-mono text-xs text-ink-3">
                                            {cfdi.uuid}
                                        </span>
                                        {cfdi.sat_estado ? (
                                            <span
                                                className={cn(
                                                    'mt-1 inline-block rounded-xs px-1.5 py-0.5 text-xs font-medium',
                                                    satTone[cfdi.sat_estado],
                                                )}
                                                title={
                                                    cfdi.sat_checked_at
                                                        ? `Consultado el ${formatDate(cfdi.sat_checked_at)}`
                                                        : undefined
                                                }
                                            >
                                                SAT: {cfdi.sat_estado_label}
                                            </span>
                                        ) : null}
                                    </>
                                ) : (
                                    <span className="text-ink-3">Sin CFDI</span>
                                )}
                            </td>
                            <td className="px-5 py-3 text-ink-2">
                                {formatDate(cfdi?.fecha ?? report.submitted_at)}
                            </td>
                            <td className="px-5 py-3 text-right">
                                <Monto cents={report.reported_amount_cents} />
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td
                                className="px-5 py-2.5 font-semibold"
                                colSpan={3}
                            >
                                Total comprobado
                            </td>
                            <td className="px-5 py-2.5 text-right">
                                <Monto
                                    cents={report.reported_amount_cents}
                                    className="font-semibold"
                                />
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div className="flex flex-wrap items-center gap-2 border-t border-line px-5 py-3 text-[13px] text-ink-3">
                {canDownloadXml &&
                report.verification_xml_attachment_id != null ? (
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={fileUrl(
                                report.verification_xml_attachment_id,
                            )}
                        >
                            <Download />
                            XML
                        </a>
                    </Button>
                ) : null}
                {canDownloadPdf &&
                report.verification_pdf_attachment_id != null ? (
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={fileUrl(
                                report.verification_pdf_attachment_id,
                            )}
                        >
                            <Download />
                            {report.document_type === 'factura'
                                ? 'PDF'
                                : 'Comprobante'}
                        </a>
                    </Button>
                ) : null}
                {missing ? (
                    <span className="rounded-sm bg-danger-soft px-2 py-1 font-medium text-danger-ink">
                        {report.document_type === 'factura'
                            ? 'Falta el PDF o el XML'
                            : 'Falta el comprobante'}
                    </span>
                ) : null}
                {cfdi ? (
                    <span>
                        {[
                            cfdi.uso_cfdi && `Uso ${cfdi.uso_cfdi}`,
                            cfdi.metodo_pago,
                            cfdi.forma_pago &&
                                `forma de pago ${cfdi.forma_pago}`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </span>
                ) : null}
                {report.reviewer_name ? (
                    <span>
                        Revisada por {report.reviewer_name}
                        {report.reviewed_at
                            ? ` · ${formatDate(report.reviewed_at)}`
                            : ''}
                    </span>
                ) : null}
                {cfdi ? (
                    <button
                        type="button"
                        onClick={() => setCfdiOpen((v) => !v)}
                        className="ml-auto font-medium text-brand hover:underline"
                        aria-expanded={cfdiOpen}
                    >
                        {cfdiOpen ? 'Ocultar el CFDI' : 'Ver el CFDI completo'}
                    </button>
                ) : null}
            </div>
            {report.evidence ? (
                <ExpenseReportEvidence
                    expenseRequestId={expenseRequestId}
                    reportId={report.id}
                    evidence={report.evidence}
                />
            ) : null}
            {cfdi && cfdiOpen ? (
                <div className="border-t border-line p-5">
                    <ExpenseReportCfdiCard cfdi={cfdi} label={report.label} />
                </div>
            ) : null}
        </div>
    );
}
