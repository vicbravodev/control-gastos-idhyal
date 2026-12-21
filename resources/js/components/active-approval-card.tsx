import { Form } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Cifras } from '@/components/cifras';
import type { Cifra } from '@/components/cifras';
import ConfirmationDialog from '@/components/confirmation-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatCentsMx } from '@/lib/money';
import type { ApprovalRow } from '@/types';

type FormAction = Record<string, unknown>;

export type ApprovalBudget = {
    budget_label: string;
    limit_cents: number;
    available_cents: number;
    requested_cents: number;
    exceeds: boolean;
};

/** "¿Apruebas…?": cifras, aviso de presupuesto y los dos botones. */
export default function ActiveApprovalCard({
    approval,
    concept,
    requestedCents,
    budget,
    approveAction,
    rejectAction,
}: {
    approval: ApprovalRow;
    concept: string;
    requestedCents: number;
    budget?: ApprovalBudget | null;
    approveAction: FormAction;
    rejectAction: FormAction;
}) {
    const [confirmApprove, setConfirmApprove] = useState(false);
    const [note, setNote] = useState('');
    const [noteError, setNoteError] = useState<string | null>(null);

    const cifras: Cifra[] = [{ label: 'Solicitado', cents: requestedCents }];

    if (budget) {
        cifras.push(
            {
                label: `Presupuesto ${budget.budget_label}`,
                cents: Math.max(0, budget.available_cents),
            },
            {
                label: budget.exceeds ? 'Faltaría' : 'Quedaría',
                cents: Math.abs(
                    budget.available_cents - budget.requested_cents,
                ),
                tone: budget.exceeds ? 'danger' : undefined,
            },
        );
    } else {
        cifras.push({
            label: 'Tu paso',
            text: `${approval.step_order} · ${approval.approver.name}`,
        });
    }

    return (
        <div className="flex flex-col gap-5">
            <h2 className="t-h3">
                ¿Apruebas {concept} por {formatCentsMx(requestedCents)}?
            </h2>
            <Cifras items={cifras} />
            {budget?.exceeds ? (
                <div
                    role="alert"
                    className="flex gap-3 rounded-md border border-pending-solid/50 bg-pending-soft px-4 py-3 text-sm text-pending-ink"
                >
                    <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                    <p>
                        <span className="font-semibold">
                            Rebasa el presupuesto de {budget.budget_label}.
                        </span>{' '}
                        Quedan{' '}
                        {formatCentsMx(Math.max(0, budget.available_cents))} de{' '}
                        {formatCentsMx(budget.limit_cents)}. Puedes aprobarla
                        igual.
                    </p>
                </div>
            ) : null}
            <Form {...rejectAction} className="flex flex-col gap-4">
                {({ processing, errors, submit }) => (
                    <>
                        <div className="grid max-w-2xl gap-2">
                            <Label htmlFor="decision-note">
                                Nota{' '}
                                <span className="font-normal text-ink-3">
                                    (obligatoria si la rechazas)
                                </span>
                            </Label>
                            <Textarea
                                id="decision-note"
                                name="note"
                                rows={2}
                                value={note}
                                onChange={(e) => {
                                    setNote(e.target.value);
                                    setNoteError(null);
                                }}
                                placeholder="Si la rechazas, di por qué. Le llega al solicitante."
                            />
                            <InputError message={noteError ?? errors.note} />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="lg"
                                onClick={() => setConfirmApprove(true)}
                            >
                                Aprobar
                            </Button>
                            <Button
                                type="button"
                                size="lg"
                                variant="outline"
                                className="text-danger-ink"
                                disabled={processing}
                                onClick={() => {
                                    if (!note.trim()) {
                                        setNoteError(
                                            'Escribe por qué la rechazas.',
                                        );

                                        return;
                                    }

                                    submit();
                                }}
                            >
                                {processing ? 'Procesando…' : 'Rechazar'}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
            <Form {...approveAction}>
                {({ processing, errors, submit }) => (
                    <>
                        <InputError message={errors.approval} />
                        <ConfirmationDialog
                            open={confirmApprove}
                            onOpenChange={setConfirmApprove}
                            title="¿Aprobar esta solicitud?"
                            description="Queda tu aprobación en la bitácora y la solicitud pasa al siguiente paso."
                            confirmLabel="Sí, aprobar"
                            processing={processing}
                            onConfirm={() => {
                                setConfirmApprove(false);
                                submit();
                            }}
                        />
                    </>
                )}
            </Form>
        </div>
    );
}
