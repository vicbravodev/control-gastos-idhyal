import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import { documentOptions, FileDrop, Segmented } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Monto } from '@/components/monto';
import { NoCfdiReasonField } from '@/components/no-cfdi-reason-field';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCentsMx } from '@/lib/money';
import { cn } from '@/lib/utils';

import type { ExpenseReportSummary } from './types';

type DocumentType = 'factura' | 'recibo';

type ReportFormState = {
    reported_amount_cents: number;
    document_type: DocumentType;
    label: string;
    no_cfdi_reason: string;
    pdf: File | null;
    xml: File | null;
    expense_report?: string;
};

/** Comprobar: tabla de lo cargado, alta de un comprobante y "Cómo vas". */
export default function ExpenseReportSubmitCard({
    expenseRequestId,
    defaultReportedCents,
    paidCents,
    canSubmit,
    reports,
}: {
    expenseRequestId: number;
    defaultReportedCents: number;
    paidCents: number;
    canSubmit: boolean;
    reports: ExpenseReportSummary[];
}) {
    const { brand } = usePage().props;
    const [round, setRound] = useState(0);
    const submitForm = useForm<ReportFormState>({
        reported_amount_cents: defaultReportedCents,
        document_type: brand.default_document_type,
        label: '',
        no_cfdi_reason: '',
        pdf: null,
        xml: null,
    });

    if (!canSubmit) {
        return null;
    }

    const isFactura = submitForm.data.document_type === 'factura';
    const live = reports.filter(
        (r) => r.status !== 'rejected' && r.status !== 'cancelled',
    );
    const reportedCents = live.reduce((a, r) => a + r.reported_amount_cents, 0);
    const pending = reports.filter((r) => r.status === 'submitted');
    const pendingCents = pending.reduce(
        (a, r) => a + r.reported_amount_cents,
        0,
    );
    const rejected = reports.filter((r) => r.status === 'rejected');
    const canFinishWithoutNew = reports.some((r) => r.status === 'approved');

    // Una sola zona: el PDF y el XML se reparten por su extensión.
    const takeFiles = (files: File[]) => {
        const pdf = files.find((f) =>
            (isFactura || !brand.receipt_photos
                ? /\.pdf$/i
                : /\.(pdf|jpe?g|png)$/i
            ).test(f.name),
        );
        const xml = files.find((f) => /\.xml$/i.test(f.name));
        submitForm.setData((d) => ({
            ...d,
            pdf: pdf ?? null,
            xml: d.document_type === 'factura' ? (xml ?? null) : null,
        }));
    };

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div className="flex min-w-0 flex-col gap-5">
                {reports.length > 0 ? <ReportsTable reports={reports} /> : null}

                <form
                    className="flex flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        submitForm.post(
                            ExpenseReportController.submit[
                                '/expense-requests/{expenseRequest}/expense-reports'
                            ].url({ expenseRequest: expenseRequestId }),
                            {
                                forceFormData: true,
                                preserveScroll: true,
                                onSuccess: () => {
                                    submitForm.reset();
                                    setRound((n) => n + 1);
                                },
                            },
                        );
                    }}
                >
                    <h3 className="t-h4">Agregar comprobante</h3>
                    <div key={round} className="flex flex-col gap-1">
                        <FileDrop
                            id="submit-files"
                            accept={
                                isFactura || !brand.receipt_photos
                                    ? '.pdf,.xml,application/pdf,text/xml,application/xml'
                                    : '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png'
                            }
                            multiple
                            required
                            title={
                                isFactura
                                    ? 'Suelta el PDF y el XML de la factura'
                                    : brand.receipt_photos
                                      ? 'Suelta el PDF o la foto del recibo o la nota'
                                      : 'Suelta el PDF del recibo o la nota'
                            }
                            hint={
                                isFactura
                                    ? 'Elige los dos archivos juntos. El XML es obligatorio en factura.'
                                    : brand.receipt_photos
                                      ? 'Para un recibo o una nota sin CFDI basta un PDF o una foto JPG o PNG.'
                                      : 'Para un recibo o una nota sin CFDI basta el PDF.'
                            }
                            onFiles={takeFiles}
                        />
                        <InputError message={submitForm.errors.pdf} />
                        <InputError message={submitForm.errors.xml} />
                        {isFactura &&
                        submitForm.data.pdf &&
                        !submitForm.data.xml ? (
                            <p className="text-xs text-pending-ink">
                                Falta el XML de la factura.
                            </p>
                        ) : null}
                    </div>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div className="grid content-start gap-2">
                            <Label htmlFor="submit-label">Etiqueta</Label>
                            <Input
                                id="submit-label"
                                type="text"
                                value={submitForm.data.label}
                                onChange={(ev) =>
                                    submitForm.setData('label', ev.target.value)
                                }
                                placeholder="Hotel, vuelo, comidas…"
                                maxLength={80}
                            />
                            <InputError message={submitForm.errors.label} />
                        </div>
                        <div className="grid content-start gap-2">
                            <span className="text-sm font-medium">
                                Tipo de documento
                            </span>
                            <Segmented
                                label="Tipo de documento"
                                value={submitForm.data.document_type}
                                onChange={(v) =>
                                    submitForm.setData((d) => ({
                                        ...d,
                                        document_type: v as DocumentType,
                                        xml: v === 'recibo' ? null : d.xml,
                                    }))
                                }
                                options={documentOptions(
                                    brand.default_document_type,
                                    [
                                        { value: 'factura', label: 'Factura' },
                                        {
                                            value: 'recibo',
                                            label: 'Recibo o nota',
                                        },
                                    ],
                                )}
                            />
                            <InputError
                                message={submitForm.errors.document_type}
                            />
                        </div>
                        <div className="grid content-start gap-2">
                            <Label htmlFor="submit-reported">
                                Monto comprobado
                            </Label>
                            <CurrencyInput
                                id="submit-reported"
                                value={submitForm.data.reported_amount_cents}
                                onChange={(v) =>
                                    submitForm.setData(
                                        'reported_amount_cents',
                                        v,
                                    )
                                }
                                required
                            />
                            <InputError
                                message={
                                    submitForm.errors.reported_amount_cents
                                }
                            />
                        </div>
                    </div>
                    {!isFactura && brand.requires_expense_evidence ? (
                        <NoCfdiReasonField
                            id="submit-no-cfdi-reason"
                            value={submitForm.data.no_cfdi_reason}
                            onChange={(v) =>
                                submitForm.setData('no_cfdi_reason', v)
                            }
                            error={submitForm.errors.no_cfdi_reason}
                        />
                    ) : null}
                    <InputError message={submitForm.errors.expense_report} />
                    <Button
                        type="submit"
                        variant="outline"
                        className="self-start"
                        disabled={submitForm.processing}
                    >
                        {submitForm.processing
                            ? 'Cargando…'
                            : 'Cargar comprobante'}
                    </Button>
                </form>
            </div>

            <ComoVas
                expenseRequestId={expenseRequestId}
                paidCents={paidCents}
                reportedCents={reportedCents}
                pendingCount={pending.length}
                pendingCents={pendingCents}
                rejected={rejected}
                canFinishWithoutNew={canFinishWithoutNew}
            />
        </div>
    );
}

function ReportsTable({ reports }: { reports: ExpenseReportSummary[] }) {
    const total = reports
        .filter((r) => r.status !== 'rejected' && r.status !== 'cancelled')
        .reduce((a, r) => a + r.reported_amount_cents, 0);

    return (
        <div className="overflow-x-auto rounded-md border border-line">
            <table className="w-full min-w-[520px] text-sm">
                <thead className="bg-sunken text-left">
                    <tr className="t-overline">
                        <th className="px-4 py-2 font-medium">
                            Etiqueta y emisor
                        </th>
                        <th className="px-4 py-2 font-medium">Tipo</th>
                        <th className="px-4 py-2 font-medium">Estado</th>
                        <th className="px-4 py-2 text-right font-medium">
                            Declarado
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-line">
                    {reports.map((r, i) => (
                        <tr
                            key={r.id}
                            className={cn(
                                r.status === 'rejected' && 'text-ink-3',
                            )}
                        >
                            <td className="px-4 py-2.5">
                                <span className="block font-medium text-ink">
                                    {r.label ?? `Comprobante ${i + 1}`}
                                </span>
                                {r.cfdi?.emisor_nombre ? (
                                    <span className="text-xs text-ink-3">
                                        {r.cfdi.emisor_nombre}
                                        {r.cfdi.emisor_rfc
                                            ? ` · ${r.cfdi.emisor_rfc}`
                                            : ''}
                                    </span>
                                ) : null}
                            </td>
                            <td className="px-4 py-2.5 text-ink-2">
                                {r.document_type_label}
                            </td>
                            <td className="px-4 py-2.5">
                                <StatusBadge
                                    status={
                                        r.status === 'submitted'
                                            ? 'expense_report_draft'
                                            : r.status
                                    }
                                />
                                {r.evidence?.missing.length ? (
                                    <a
                                        href={`#report-${r.id}`}
                                        className="mt-1 block text-xs font-medium text-danger-ink hover:underline"
                                    >
                                        Falta evidencia
                                    </a>
                                ) : null}
                            </td>
                            <td className="px-4 py-2.5 text-right">
                                <Monto cents={r.reported_amount_cents} />
                            </td>
                        </tr>
                    ))}
                </tbody>
                <tfoot className="border-t-2 border-double border-line-strong">
                    <tr>
                        <td className="px-4 py-2.5 font-semibold" colSpan={3}>
                            Total comprobado
                        </td>
                        <td className="px-4 py-2.5 text-right font-semibold">
                            <Monto cents={total} className="font-semibold" />
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}

/** "Terminé de comprobar": manda a contabilidad lo cargado. */
function ComoVas({
    expenseRequestId,
    paidCents,
    reportedCents,
    pendingCount,
    pendingCents,
    rejected,
    canFinishWithoutNew,
}: {
    expenseRequestId: number;
    paidCents: number;
    reportedCents: number;
    pendingCount: number;
    pendingCents: number;
    rejected: ExpenseReportSummary[];
    canFinishWithoutNew: boolean;
}) {
    const form = useForm<{ expense_report?: string }>({});
    const diff = paidCents - reportedCents;
    const pct =
        paidCents > 0 ? Math.min(100, (reportedCents / paidCents) * 100) : 0;
    const canFinish =
        (pendingCount > 0 || canFinishWithoutNew) && rejected.length === 0;

    return (
        <aside className="flex flex-col gap-4 rounded-md border border-line p-4 lg:sticky lg:top-6">
            <h3 className="t-h4">Cómo vas</h3>
            <dl className="flex flex-col divide-y divide-line text-sm">
                <div className="flex justify-between py-2">
                    <dt className="text-ink-3">Te pagaron</dt>
                    <dd>
                        <Monto cents={paidCents} />
                    </dd>
                </div>
                <div className="flex justify-between py-2">
                    <dt className="text-ink-3">Llevas comprobado</dt>
                    <dd>
                        <Monto cents={reportedCents} />
                    </dd>
                </div>
                <div className="flex justify-between py-2">
                    <dt className="text-ink-3">
                        {diff >= 0 ? 'Falta comprobar' : 'Te pasaste por'}
                    </dt>
                    <dd className={cn(diff < 0 && 'text-danger-ink')}>
                        <Monto cents={Math.abs(diff)} />
                    </dd>
                </div>
            </dl>
            <div
                className="h-1.5 overflow-hidden rounded-full bg-sunken"
                role="progressbar"
                aria-valuenow={Math.round(pct)}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-label="Comprobado del pago"
            >
                <div className="h-full bg-brand" style={{ width: `${pct}%` }} />
            </div>
            {rejected.length > 0 ? (
                <p className="rounded-md border border-danger-ink/30 bg-danger-soft px-3 py-2 text-sm text-danger-ink">
                    {rejected.length === 1
                        ? `Te rechazaron ${rejected[0].label ?? 'un comprobante'}.`
                        : `Te rechazaron ${rejected.length} comprobantes.`}{' '}
                    Vuelve a cargarlo o quítalo antes de enviar.
                </p>
            ) : null}
            {diff > 0 && reportedCents > 0 ? (
                <p className="rounded-md border border-pending-solid/40 bg-pending-soft px-3 py-2 text-sm text-pending-ink">
                    Si terminas así, te sobran {formatCentsMx(diff)} y
                    contabilidad te pedirá la devolución.
                </p>
            ) : null}
            <InputError message={form.errors.expense_report} />
            <Button
                size="lg"
                disabled={form.processing || !canFinish}
                onClick={() =>
                    form.post(
                        ExpenseReportController.finish.url({
                            expenseRequest: expenseRequestId,
                        }),
                        { preserveScroll: true },
                    )
                }
            >
                {form.processing ? 'Enviando…' : 'Terminé de comprobar'}
            </Button>
            <p className="text-xs text-ink-3">
                {pendingCount > 0
                    ? `${pendingCount === 1 ? '1 comprobante sin enviar' : `${pendingCount} comprobantes sin enviar`} por ${formatCentsMx(pendingCents)}. `
                    : ''}
                Contabilidad no revisa nada hasta que lo envíes. Puedes cargar y
                seguir después.
            </p>
        </aside>
    );
}
