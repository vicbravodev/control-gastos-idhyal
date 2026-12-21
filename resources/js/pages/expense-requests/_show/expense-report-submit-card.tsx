import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import { FileDrop, Segmented } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCentsMx } from '@/lib/money';

import type { ExpenseReportSummary } from './types';

type DocumentType = 'factura' | 'recibo';

type ReportFormState = {
    reported_amount_cents: number;
    document_type: DocumentType;
    label: string;
    pdf: File | null;
    xml: File | null;
    expense_report?: string;
};

export default function ExpenseReportSubmitCard({
    expenseRequestId,
    defaultReportedCents,
    canSubmit,
    reports,
}: {
    expenseRequestId: number;
    defaultReportedCents: number;
    canSubmit: boolean;
    reports: ExpenseReportSummary[];
}) {
    const pending = reports.filter((r) => r.status === 'submitted');
    const pendingCount = pending.length;
    const pendingCents = pending.reduce(
        (sum, r) => sum + r.reported_amount_cents,
        0,
    );
    const hasRejected = reports.some((r) => r.status === 'rejected');
    const canFinishWithoutNew = reports.some((r) => r.status === 'approved');

    const submitForm = useForm<ReportFormState>({
        reported_amount_cents: defaultReportedCents,
        document_type: 'factura',
        label: '',
        pdf: null,
        xml: null,
    });

    const [round, setRound] = useState(0);
    const submitIsFactura = submitForm.data.document_type === 'factura';

    if (!canSubmit) {
        return null;
    }

    return (
        <div className="flex flex-col gap-5">
            <form
                className="flex flex-col gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    submitForm.post(
                        ExpenseReportController.submit[
                            '/expense-requests/{expenseRequest}/expense-reports'
                        ].url({
                            expenseRequest: expenseRequestId,
                        }),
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
                <div>
                    <h3 className="t-h3">Agregar comprobante</h3>
                    <p className="text-sm text-ink-3">
                        Carga cada factura o recibo. Contabilidad no los revisa
                        hasta que pulses “Terminé de comprobar”.
                    </p>
                </div>
                <div
                    key={round}
                    className={
                        submitIsFactura
                            ? 'grid gap-4 sm:grid-cols-2'
                            : 'grid gap-4'
                    }
                >
                    <div className="grid content-start gap-2">
                        <FileDrop
                            id="submit-pdf"
                            accept=".pdf,application/pdf"
                            required
                            title="PDF de la factura o recibo"
                            hint="Obligatorio."
                            onFiles={(f) =>
                                submitForm.setData('pdf', f[0] ?? null)
                            }
                        />
                        <InputError message={submitForm.errors.pdf} />
                    </div>
                    {submitIsFactura && (
                        <div className="grid content-start gap-2">
                            <FileDrop
                                id="submit-xml"
                                accept=".xml,text/xml,application/xml"
                                required
                                title="XML del CFDI"
                                hint="Obligatorio en factura."
                                onFiles={(f) =>
                                    submitForm.setData('xml', f[0] ?? null)
                                }
                            />
                            <InputError message={submitForm.errors.xml} />
                        </div>
                    )}
                </div>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div className="grid content-start gap-2">
                        <Label htmlFor="submit-label">
                            Etiqueta{' '}
                            <span className="font-normal text-ink-3">
                                (opcional)
                            </span>
                        </Label>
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
                            onChange={(v) => {
                                submitForm.setData(
                                    'document_type',
                                    v as DocumentType,
                                );

                                if (v === 'recibo') {
                                    submitForm.setData('xml', null);
                                }
                            }}
                            options={[
                                { value: 'factura', label: 'Factura' },
                                { value: 'recibo', label: 'Recibo' },
                            ]}
                        />
                        <InputError message={submitForm.errors.document_type} />
                    </div>
                    <div className="grid content-start gap-2">
                        <Label htmlFor="submit-reported">
                            Monto comprobado
                        </Label>
                        <CurrencyInput
                            id="submit-reported"
                            value={submitForm.data.reported_amount_cents}
                            onChange={(v) =>
                                submitForm.setData('reported_amount_cents', v)
                            }
                            required
                        />
                        <InputError
                            message={submitForm.errors.reported_amount_cents}
                        />
                    </div>
                </div>
                <InputError message={submitForm.errors.expense_report} />
                <Button
                    type="submit"
                    variant="outline"
                    className="self-start"
                    disabled={submitForm.processing}
                >
                    {submitForm.processing ? 'Cargando…' : 'Cargar comprobante'}
                </Button>
            </form>

            <FinishReporting
                expenseRequestId={expenseRequestId}
                pendingCount={pendingCount}
                pendingCents={pendingCents}
                hasRejected={hasRejected}
                canFinishWithoutNew={canFinishWithoutNew}
            />
        </div>
    );
}

/** "Terminé de comprobar": manda a contabilidad lo cargado. */
function FinishReporting({
    expenseRequestId,
    pendingCount,
    pendingCents,
    hasRejected,
    canFinishWithoutNew,
}: {
    expenseRequestId: number;
    pendingCount: number;
    pendingCents: number;
    hasRejected: boolean;
    canFinishWithoutNew: boolean;
}) {
    const form = useForm<{ expense_report?: string }>({});

    if (pendingCount === 0 && !canFinishWithoutNew) {
        return null;
    }

    return (
        <div className="flex flex-col gap-3 rounded-md bg-sunken p-4">
            <p className="text-sm text-ink-2">
                {pendingCount === 0
                    ? 'No tienes facturas nuevas. Si ya no vas a cargar más, envía lo aprobado para cerrar.'
                    : `${pendingCount === 1 ? '1 factura sin enviar' : `${pendingCount} facturas sin enviar`} por ${formatCentsMx(pendingCents)}. Cuando tengas todas, envíalas.`}
            </p>
            {hasRejected ? (
                <p className="text-sm text-danger-ink">
                    Antes de enviar, vuelve a cargar o quita las facturas
                    rechazadas.
                </p>
            ) : null}
            <InputError message={form.errors.expense_report} />
            <Button
                size="lg"
                className="self-start"
                disabled={form.processing || hasRejected}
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
        </div>
    );
}
