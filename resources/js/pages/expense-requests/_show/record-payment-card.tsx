import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import ExpenseRequestPaymentController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestPaymentController';
import { Cifras } from '@/components/cifras';
import ConfirmationDialog from '@/components/confirmation-dialog';
import { FileDrop, Segmented } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCentsMx } from '@/lib/money';
type PaymentFormData = {
    amount_cents: number;
    payment_method: string;
    paid_on: string;
    transfer_reference: string;
    evidence: File | null;
    payment?: string;
};

export default function RecordPaymentCard({
    expenseRequestId,
    defaultAmountCents,
    requestedCents,
    requesterName,
    requestedMethod,
}: {
    expenseRequestId: number;
    defaultAmountCents: number;
    requestedCents: number;
    requesterName: string;
    requestedMethod: string;
}) {
    const defaultPaidOn = new Date().toISOString().slice(0, 10);
    const form = useForm<PaymentFormData>({
        amount_cents: defaultAmountCents,
        payment_method: requestedMethod === 'cash' ? 'cash' : 'transfer',
        paid_on: defaultPaidOn,
        transfer_reference: '',
        evidence: null,
    });

    const [confirmOpen, setConfirmOpen] = useState(false);

    const matches = form.data.amount_cents === defaultAmountCents;
    const method =
        form.data.payment_method === 'cash' ? 'efectivo' : 'transferencia';

    return (
        <>
            <form
                className="flex flex-col gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    setConfirmOpen(true);
                }}
            >
                <h2 className="t-h3">
                    Registra el pago de {formatCentsMx(defaultAmountCents)} a{' '}
                    {requesterName}
                </h2>
                <Cifras
                    items={[
                        { label: 'Solicitado', cents: requestedCents },
                        { label: 'Aprobado', cents: defaultAmountCents },
                        { label: 'Pagado', cents: 0 },
                        {
                            label: 'Por pagar',
                            cents: defaultAmountCents,
                            tone: 'pending',
                        },
                    ]}
                />
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="grid content-start gap-2">
                        <Label htmlFor="amount_cents">Monto</Label>
                        <CurrencyInput
                            id="amount_cents"
                            value={form.data.amount_cents}
                            onChange={(v) => form.setData('amount_cents', v)}
                            required
                        />
                        <span
                            className={
                                matches
                                    ? 'text-xs text-done-ink'
                                    : 'text-xs text-pending-ink'
                            }
                        >
                            {matches
                                ? 'Coincide con el monto aprobado'
                                : 'Debe coincidir con el monto aprobado'}
                        </span>
                        <InputError message={form.errors.amount_cents} />
                    </div>
                    <div className="grid content-start gap-2">
                        <span className="text-sm font-medium">
                            Método de pago
                        </span>
                        <Segmented
                            label="Método de pago"
                            value={form.data.payment_method}
                            onChange={(v) => form.setData('payment_method', v)}
                            options={[
                                { value: 'transfer', label: 'Transferencia' },
                                { value: 'cash', label: 'Efectivo' },
                            ]}
                        />
                        <span className="text-xs text-ink-3">
                            La solicitud pidió{' '}
                            {requestedMethod === 'cash'
                                ? 'efectivo'
                                : 'transferencia'}
                            .
                        </span>
                        <InputError message={form.errors.payment_method} />
                    </div>
                    <div className="grid content-start gap-2">
                        <Label htmlFor="paid_on">Fecha de pago</Label>
                        <DatePicker
                            id="paid_on"
                            value={form.data.paid_on}
                            onChange={(v) => form.setData('paid_on', v)}
                            disableFuture
                        />
                        <span className="text-xs text-ink-3">Hoy o antes.</span>
                        <InputError message={form.errors.paid_on} />
                    </div>
                    {form.data.payment_method === 'transfer' && (
                        <div className="grid content-start gap-2">
                            <Label htmlFor="transfer_reference">
                                Referencia{' '}
                                <span className="font-normal text-ink-3">
                                    (opcional)
                                </span>
                            </Label>
                            <Input
                                id="transfer_reference"
                                type="text"
                                placeholder="Clave de rastreo o folio"
                                value={form.data.transfer_reference}
                                onChange={(ev) =>
                                    form.setData(
                                        'transfer_reference',
                                        ev.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.transfer_reference}
                            />
                        </div>
                    )}
                </div>
                <div className="grid gap-2">
                    <span className="text-sm font-medium">
                        Comprobante del pago
                    </span>
                    <FileDrop
                        id="evidence"
                        accept=".pdf,.jpg,.jpeg,.png,image/*,application/pdf"
                        required
                        title="Suelta aquí el comprobante o elige un archivo"
                        hint="Obligatorio. PDF, JPG o PNG. Queda en el expediente y en el recibo de pago."
                        onFiles={(f) => form.setData('evidence', f[0] ?? null)}
                    />
                    <InputError message={form.errors.evidence} />
                </div>
                <InputError message={form.errors.payment} />
                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit" size="lg" disabled={form.processing}>
                        {form.processing ? 'Guardando…' : 'Registrar pago'}
                    </Button>
                    <span className="text-sm text-ink-3">
                        Al registrarlo, el solicitante ya puede comprobar.
                    </span>
                </div>
            </form>
            <ConfirmationDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title="¿Registrar este pago?"
                description={`${formatCentsMx(form.data.amount_cents)} por ${method}, con fecha ${form.data.paid_on}. Se registra el pago y la solicitud avanza.`}
                confirmLabel="Sí, registrar pago"
                processing={form.processing}
                onConfirm={() => {
                    setConfirmOpen(false);
                    form.post(
                        ExpenseRequestPaymentController.store.url({
                            expenseRequest: expenseRequestId,
                        }),
                        {
                            forceFormData: true,
                            preserveScroll: true,
                        },
                    );
                }}
            />
        </>
    );
}
