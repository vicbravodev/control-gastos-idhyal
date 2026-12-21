import { useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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

    const submitIsFactura = submitForm.data.document_type === 'factura';

    if (!canSubmit) {
        return null;
    }

    return (
        <Card className="border-primary/30">
            <CardHeader>
                <CardTitle>Cargar factura</CardTitle>
                <CardDescription>
                    Carga cada factura o recibo con su PDF (y el XML si es
                    factura). Contabilidad no las revisa hasta que pulses
                    “Terminé de comprobar”.
                </CardDescription>
            </CardHeader>
            <CardContent>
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
                                onSuccess: () => submitForm.reset(),
                            },
                        );
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="submit-label">
                            Etiqueta (ej. Hotel, Vuelo, Viáticos)
                        </Label>
                        <Input
                            id="submit-label"
                            type="text"
                            value={submitForm.data.label}
                            onChange={(ev) =>
                                submitForm.setData('label', ev.target.value)
                            }
                            placeholder="Opcional"
                            maxLength={80}
                        />
                        <InputError message={submitForm.errors.label} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="submit-document-type">
                            Tipo de documento
                        </Label>
                        <Select
                            value={submitForm.data.document_type}
                            onValueChange={(v) => {
                                submitForm.setData(
                                    'document_type',
                                    v as DocumentType,
                                );

                                if (v === 'recibo') {
                                    submitForm.setData('xml', null);
                                }
                            }}
                        >
                            <SelectTrigger id="submit-document-type">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="factura">
                                    Factura (CFDI)
                                </SelectItem>
                                <SelectItem value="recibo">
                                    Recibo (sin CFDI)
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={submitForm.errors.document_type} />
                    </div>
                    <div className="grid gap-2">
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
                    <div className="grid gap-2">
                        <Label htmlFor="submit-pdf">PDF (obligatorio)</Label>
                        <Input
                            id="submit-pdf"
                            type="file"
                            accept=".pdf,application/pdf"
                            className="cursor-pointer"
                            onChange={(ev) =>
                                submitForm.setData(
                                    'pdf',
                                    ev.target.files?.[0] ?? null,
                                )
                            }
                            required
                        />
                        <InputError message={submitForm.errors.pdf} />
                    </div>
                    {submitIsFactura && (
                        <div className="grid gap-2">
                            <Label htmlFor="submit-xml">
                                XML CFDI (obligatorio para factura)
                            </Label>
                            <Input
                                id="submit-xml"
                                type="file"
                                accept=".xml,text/xml,application/xml"
                                className="cursor-pointer"
                                onChange={(ev) =>
                                    submitForm.setData(
                                        'xml',
                                        ev.target.files?.[0] ?? null,
                                    )
                                }
                                required={submitIsFactura}
                            />
                            <InputError message={submitForm.errors.xml} />
                        </div>
                    )}
                    <InputError message={submitForm.errors.expense_report} />
                    <Button type="submit" disabled={submitForm.processing}>
                        {submitForm.processing ? 'Cargando…' : 'Cargar factura'}
                    </Button>
                </form>

                <FinishReporting
                    expenseRequestId={expenseRequestId}
                    pendingCount={pendingCount}
                    pendingCents={pendingCents}
                    hasRejected={hasRejected}
                    canFinishWithoutNew={canFinishWithoutNew}
                />
            </CardContent>
        </Card>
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
        <div className="mt-6 flex flex-col gap-3 border-t border-border pt-5">
            <p className="text-sm text-muted-foreground">
                {pendingCount === 0
                    ? 'No tienes facturas nuevas. Si ya no vas a cargar más, envía lo aprobado para cerrar.'
                    : `${pendingCount === 1 ? '1 factura sin enviar' : `${pendingCount} facturas sin enviar`} por ${formatCentsMx(pendingCents)}. Cuando tengas todas, envíalas.`}
            </p>
            {hasRejected ? (
                <p className="text-sm text-destructive">
                    Antes de enviar, vuelve a cargar o quita las facturas
                    rechazadas.
                </p>
            ) : null}
            <InputError message={form.errors.expense_report} />
            <Button
                variant="default"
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
                <Send />
                {form.processing ? 'Enviando…' : 'Terminé de comprobar'}
            </Button>
        </div>
    );
}
