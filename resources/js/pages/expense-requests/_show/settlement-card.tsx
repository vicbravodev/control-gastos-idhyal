import { useForm, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';
import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import ExpenseRequestSettlementController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestSettlementController';
import { Cifras } from '@/components/cifras';
import ConfirmationDialog from '@/components/confirmation-dialog';
import { FileDrop } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { formatCentsMx } from '@/lib/money';
import { settlementStatusLabel } from './types';
import type {
    SettlementLiquidationFormState,
    SettlementSummary,
} from './types';

export default function SettlementCard({
    expenseRequestId,
    settlement,
    canRecordLiquidation,
    canClose,
    canDownloadLiquidationReceipt,
    requesterName,
}: {
    expenseRequestId: number;
    settlement: SettlementSummary;
    canRecordLiquidation: boolean;
    canClose: boolean;
    canDownloadLiquidationReceipt: boolean;
    requesterName: string;
}) {
    const { errors: sharedErrors } = usePage<{
        errors?: Record<string, string>;
    }>().props;

    const liquidationForm = useForm<SettlementLiquidationFormState>({
        evidence: null,
    });
    const closeForm = useForm<{ note: string }>({ note: '' });

    const [confirmClose, setConfirmClose] = useState(false);

    const amount = formatCentsMx(Math.abs(settlement.difference_cents));
    const userReturns = settlement.status === 'pending_user_return';
    const companyPays = settlement.status === 'pending_company_payment';
    const title = userReturns
        ? `${requesterName} debe devolver ${amount}`
        : companyPays
          ? `La empresa le reembolsa ${amount} a ${requesterName}`
          : `Cuadre de ${amount}: ${settlementStatusLabel(settlement.status).toLowerCase()}`;
    const evidenceUrl =
        canDownloadLiquidationReceipt &&
        settlement.liquidation_evidence_attachment_id != null
            ? ExpenseRequestController.downloadSettlementLiquidationEvidence.url(
                  {
                      expense_request: expenseRequestId,
                      attachment: settlement.liquidation_evidence_attachment_id,
                  },
              )
            : null;

    return (
        <div className="flex flex-col gap-5">
            <h2 className="t-h3">{title}</h2>
            <Cifras
                items={[
                    {
                        label: 'Base pagada',
                        cents: settlement.basis_amount_cents,
                    },
                    {
                        label: 'Comprobado',
                        cents: settlement.reported_amount_cents,
                    },
                    {
                        label: companyPays
                            ? 'Excedente a reembolsar'
                            : 'Sobrante a devolver',
                        cents: Math.abs(settlement.difference_cents),
                        tone: 'pending',
                    },
                    {
                        label: 'Quién paga la diferencia',
                        text: companyPays ? 'La empresa' : 'El solicitante',
                    },
                ]}
            />
            {settlement.liquidation_evidence_original_filename ? (
                <div className="flex items-center gap-2 rounded-md bg-sunken px-3 py-2 text-sm">
                    <FileText className="size-4 text-ink-3" />
                    <span className="min-w-0 truncate">
                        {settlement.liquidation_evidence_original_filename}
                    </span>
                    <span className="text-ink-3">· comprobante del cuadre</span>
                    {evidenceUrl ? (
                        <a
                            href={evidenceUrl}
                            className="ml-auto font-medium text-brand hover:underline"
                        >
                            Descargar
                        </a>
                    ) : null}
                </div>
            ) : null}
            <InputError message={sharedErrors?.settlement} />
            <div className="grid gap-4 md:grid-cols-2">
                {canRecordLiquidation ? (
                    <form
                        className="flex flex-col gap-3 rounded-md border border-line p-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            liquidationForm.post(
                                ExpenseRequestSettlementController.storeLiquidation.url(
                                    { expenseRequest: expenseRequestId },
                                ),
                                { forceFormData: true, preserveScroll: true },
                            );
                        }}
                    >
                        <div>
                            <h3 className="t-h4">
                                1. Registra{' '}
                                {companyPays ? 'el reembolso' : 'la devolución'}
                            </h3>
                            <p className="text-sm text-ink-3">
                                {companyPays
                                    ? `Cuando le pagues ${amount}, adjunta el comprobante.`
                                    : `Cuando recibas ${amount}, adjunta la ficha de depósito o el recibo de caja.`}
                            </p>
                        </div>
                        <FileDrop
                            id="settlement_evidence"
                            accept=".pdf,.jpg,.jpeg,.png,image/*,application/pdf"
                            title="Suelta el archivo o elígelo"
                            hint="Un archivo PDF, JPG o PNG."
                            onFiles={(f) =>
                                liquidationForm.setData(
                                    'evidence',
                                    f[0] ?? null,
                                )
                            }
                        />
                        <InputError message={liquidationForm.errors.evidence} />
                        <Button
                            type="submit"
                            className="self-start"
                            disabled={liquidationForm.processing}
                        >
                            {liquidationForm.processing
                                ? 'Procesando…'
                                : companyPays
                                  ? 'Registrar reembolso'
                                  : 'Registrar devolución'}
                        </Button>
                    </form>
                ) : null}
                {canClose ? (
                    <form
                        className="flex flex-col gap-3 rounded-md border border-line p-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            setConfirmClose(true);
                        }}
                    >
                        <div>
                            <h3 className="t-h4">
                                {canRecordLiquidation ? '2. ' : ''}Cierra el
                                cuadre
                            </h3>
                            <p className="text-sm text-ink-3">
                                Con el cuadre cerrado la solicitud queda Cerrada
                                y ya no admite más movimientos.
                            </p>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="settlement_close_note">
                                Nota de cierre{' '}
                                <span className="font-normal text-ink-3">
                                    (opcional)
                                </span>
                            </Label>
                            <Textarea
                                id="settlement_close_note"
                                rows={2}
                                placeholder="Queda en la bitácora con tu nombre."
                                value={closeForm.data.note}
                                onChange={(ev) =>
                                    closeForm.setData('note', ev.target.value)
                                }
                            />
                            <InputError message={closeForm.errors.note} />
                        </div>
                        <Button
                            type="submit"
                            variant="outline"
                            className="self-start"
                            disabled={closeForm.processing}
                        >
                            {closeForm.processing
                                ? 'Procesando…'
                                : 'Cerrar cuadre'}
                        </Button>
                    </form>
                ) : canRecordLiquidation ? (
                    <div className="flex flex-col gap-1 rounded-md border border-dashed border-line p-4 text-ink-3">
                        <h3 className="t-h4">2. Cierra el cuadre</h3>
                        <p className="text-sm">
                            Se habilita en cuanto registres{' '}
                            {companyPays ? 'el reembolso' : 'la devolución'}.
                        </p>
                    </div>
                ) : null}
            </div>
            <ConfirmationDialog
                open={confirmClose}
                onOpenChange={setConfirmClose}
                title="¿Cerrar el cuadre?"
                description="La solicitud queda Cerrada y ya no se pueden registrar más movimientos."
                confirmLabel="Sí, cerrar"
                processing={closeForm.processing}
                onConfirm={() => {
                    setConfirmClose(false);
                    closeForm.post(
                        ExpenseRequestSettlementController.close.url({
                            expenseRequest: expenseRequestId,
                        }),
                        { preserveScroll: true },
                    );
                }}
            />
        </div>
    );
}
