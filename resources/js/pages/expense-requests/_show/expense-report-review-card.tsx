import { useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import { Cifras } from '@/components/cifras';
import ConfirmationDialog from '@/components/confirmation-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatCentsMx } from '@/lib/money';
import type { BalanceSummary } from './types';

export default function ExpenseReportReviewCard({
    expenseRequestId,
    expenseReportId,
    reportLabel,
    reportedAmountCents,
    approvedCents,
    balance,
    missingFiles,
}: {
    expenseRequestId: number;
    expenseReportId: number;
    reportLabel?: string | null;
    reportedAmountCents?: number;
    approvedCents: number;
    balance: BalanceSummary;
    missingFiles?: boolean;
}) {
    const form = useForm<{ note: string }>({ note: '' });
    const [confirmReject, setConfirmReject] = useState(false);
    const ids = {
        expenseRequest: expenseRequestId,
        expenseReport: expenseReportId,
    };
    const noteId = `report-note-${expenseReportId}`;

    const subjectLabel = reportLabel
        ? `"${reportLabel}"`
        : `#${expenseReportId}`;

    return (
        <div className="flex flex-col gap-5">
            <h2 className="t-h3">
                {reportedAmountCents != null
                    ? `¿Apruebas la comprobación de ${formatCentsMx(reportedAmountCents)}?`
                    : `¿Apruebas la comprobación ${subjectLabel}?`}
            </h2>
            <Cifras
                items={[
                    { label: 'Aprobado', cents: approvedCents },
                    ...(reportedAmountCents != null
                        ? [
                              {
                                  label: 'Esta comprobación',
                                  cents: reportedAmountCents,
                              },
                          ]
                        : []),
                    {
                        label: 'Comprobado en total',
                        cents: balance.reported_cents,
                    },
                    balance.remaining_cents >= 0
                        ? {
                              label: 'Sobrante a devolver',
                              cents: balance.remaining_cents,
                          }
                        : {
                              label: 'Excedente',
                              cents: -balance.remaining_cents,
                              tone: 'danger' as const,
                          },
                ]}
            />
            {balance.over_cap || missingFiles ? (
                <div
                    role="alert"
                    className="flex gap-3 rounded-md border border-pending-solid/50 bg-pending-soft px-4 py-3 text-sm text-pending-ink"
                >
                    <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                    <p>
                        {balance.over_cap ? (
                            <>
                                <span className="font-semibold">
                                    Rebasa el monto aprobado.
                                </span>{' '}
                                {balance.over_cap_pending_extra_approval
                                    ? 'El excedente necesita otra aprobación.'
                                    : 'Queda dentro de la tolerancia.'}{' '}
                            </>
                        ) : null}
                        {missingFiles
                            ? 'Falta el PDF o el XML de la factura.'
                            : null}
                    </p>
                </div>
            ) : null}
            <div className="grid max-w-2xl gap-2">
                <Label htmlFor={noteId}>
                    Nota{' '}
                    <span className="font-normal text-ink-3">
                        (obligatoria si la rechazas)
                    </span>
                </Label>
                <Textarea
                    id={noteId}
                    rows={2}
                    value={form.data.note}
                    onChange={(ev) => form.setData('note', ev.target.value)}
                />
                <InputError message={form.errors.note} />
            </div>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="lg"
                    disabled={form.processing}
                    onClick={() =>
                        form.post(
                            ExpenseReportController.approve[
                                '/expense-requests/{expenseRequest}/expense-reports/{expenseReport}/approve'
                            ].url(ids),
                            { preserveScroll: true },
                        )
                    }
                >
                    {form.processing ? 'Procesando…' : 'Aprobar comprobación'}
                </Button>
                <Button
                    type="button"
                    size="lg"
                    variant="outline"
                    className="text-danger-ink"
                    disabled={form.processing}
                    onClick={() => {
                        if (!form.data.note.trim()) {
                            form.setError(
                                'note',
                                'Escribe por qué la rechazas.',
                            );

                            return;
                        }

                        setConfirmReject(true);
                    }}
                >
                    Rechazar
                </Button>
            </div>
            <ConfirmationDialog
                open={confirmReject}
                onOpenChange={setConfirmReject}
                title={`¿Rechazar la comprobación ${subjectLabel}?`}
                description="Se avisa al solicitante y tendrá que volver a presentarla."
                confirmLabel="Sí, rechazar"
                variant="destructive"
                processing={form.processing}
                onConfirm={() => {
                    setConfirmReject(false);
                    form.post(
                        ExpenseReportController.reject[
                            '/expense-requests/{expenseRequest}/expense-reports/{expenseReport}/reject'
                        ].url(ids),
                        { preserveScroll: true },
                    );
                }}
            />
        </div>
    );
}
