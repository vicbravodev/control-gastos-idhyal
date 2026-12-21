import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import ConfirmationDialog from '@/components/confirmation-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatCentsMx } from '@/lib/money';

export default function ExpenseReportReviewCard({
    expenseRequestId,
    expenseReportId,
    reportLabel,
    reportedAmountCents,
}: {
    expenseRequestId: number;
    expenseReportId: number;
    reportLabel?: string | null;
    reportedAmountCents?: number;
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
        <div className="flex flex-col gap-4 rounded-md border border-pending-solid/60 bg-sheet p-5">
            <h3 className="t-h3">
                {reportedAmountCents != null
                    ? `¿Apruebas la comprobación de ${formatCentsMx(reportedAmountCents)}?`
                    : `¿Apruebas la comprobación ${subjectLabel}?`}
            </h3>
            <div className="grid gap-2">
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
                    variant="destructive"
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
