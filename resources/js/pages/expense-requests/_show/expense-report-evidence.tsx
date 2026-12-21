import { router, useForm } from '@inertiajs/react';
import { Check, Download, Paperclip, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import ExpenseReportEvidenceController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportEvidenceController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import type { EvidenceSlot, ReportEvidence } from './types';

type EvidenceForm = {
    kind: string;
    note: string;
    file: File | null;
};

function AddEvidenceForm({
    expenseRequestId,
    reportId,
    slot,
    onDone,
}: {
    expenseRequestId: number;
    reportId: number;
    slot: EvidenceSlot;
    onDone: () => void;
}) {
    const form = useForm<EvidenceForm>({
        kind: slot.kind,
        note: '',
        file: null,
    });
    const idPrefix = `evidence-${reportId}-${slot.kind}`;

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(
            ExpenseReportEvidenceController.store.url({
                expenseRequest: expenseRequestId,
                expenseReport: reportId,
            }),
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    form.reset();
                    onDone();
                },
            },
        );
    }

    return (
        <form
            onSubmit={submit}
            className="mt-2 flex flex-col gap-3 rounded-sm border border-line bg-sunken p-3"
        >
            <div className="grid gap-1.5">
                <Label htmlFor={`${idPrefix}-file`}>
                    Archivo
                    {slot.accepts_note_only ? (
                        <span className="font-normal text-ink-3">
                            {' '}
                            (opcional si lo describes abajo)
                        </span>
                    ) : null}
                </Label>
                <Input
                    id={`${idPrefix}-file`}
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                    onChange={(e) =>
                        form.setData('file', e.target.files?.[0] ?? null)
                    }
                />
                <InputError message={form.errors.file} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={`${idPrefix}-note`}>
                    {slot.accepts_note_only ? 'Descripción' : 'Nota'}{' '}
                    <span className="font-normal text-ink-3">
                        {slot.accepts_note_only ? '' : '(opcional)'}
                    </span>
                </Label>
                <Textarea
                    id={`${idPrefix}-note`}
                    rows={2}
                    maxLength={2000}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                    placeholder={
                        slot.kind === 'recorrido'
                            ? 'Vehículo, de dónde a dónde, kilómetros y para qué'
                            : 'Qué muestra el archivo'
                    }
                />
                <InputError message={form.errors.note} />
            </div>
            <InputError message={form.errors.kind} />
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    Guardar evidencia
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={onDone}
                >
                    Cancelar
                </Button>
            </div>
        </form>
    );
}

/**
 * Evidencia de materialidad de un comprobante: qué pide el concepto, qué ya se subió
 * y qué falta. Quien comprueba la edita hasta mandarla a contabilidad.
 */
export default function ExpenseReportEvidence({
    expenseRequestId,
    reportId,
    evidence,
}: {
    expenseRequestId: number;
    reportId: number;
    evidence: ReportEvidence;
}) {
    const [adding, setAdding] = useState<string | null>(null);

    if (!evidence.enabled) {
        return null;
    }

    // Quien no edita solo ve lo que se pide o lo que ya se subió.
    const visible = evidence.can_edit
        ? evidence.slots
        : evidence.slots.filter((s) => s.required || s.items.length > 0);

    if (visible.length === 0) {
        return null;
    }

    const params = (id: number) => ({
        expenseRequest: expenseRequestId,
        expenseReport: reportId,
        evidence: id,
    });

    return (
        <section className="border-t border-line px-5 py-4">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h3 className="text-sm font-semibold">Evidencia del gasto</h3>
                {evidence.missing.length > 0 ? (
                    <span className="rounded-sm bg-danger-soft px-2 py-0.5 text-xs font-medium text-danger-ink">
                        Te falta: {evidence.missing.join(', ')}
                    </span>
                ) : (
                    <span className="text-xs text-ink-3">
                        Prueba que el gasto ocurrió, además del comprobante.
                    </span>
                )}
            </div>
            <ul className="mt-3 flex flex-col divide-y divide-line">
                {visible.map((slot) => (
                    <li key={slot.kind} className="py-2.5">
                        <div className="flex flex-wrap items-start gap-2">
                            <span
                                className={cn(
                                    'mt-0.5 grid size-4 shrink-0 place-items-center rounded-full border',
                                    slot.satisfied
                                        ? 'border-done-ink bg-done-soft text-done-ink'
                                        : 'border-line-strong',
                                )}
                                aria-hidden
                            >
                                {slot.satisfied ? (
                                    <Check className="size-3" />
                                ) : null}
                            </span>
                            <span className="min-w-0 flex-1 text-sm">
                                {slot.label}
                                <span className="ms-1.5 text-xs text-ink-3">
                                    {slot.required ? 'Obligatoria' : 'Opcional'}
                                </span>
                            </span>
                            {evidence.can_edit && adding !== slot.kind ? (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setAdding(slot.kind)}
                                >
                                    <Plus />
                                    Agregar
                                </Button>
                            ) : null}
                        </div>
                        {slot.items.length > 0 ? (
                            <ul className="mt-2 flex flex-col gap-1.5 ps-6">
                                {slot.items.map((item) => (
                                    <li
                                        key={item.id}
                                        className="flex flex-wrap items-center gap-2 text-[13px]"
                                    >
                                        {item.has_file ? (
                                            <a
                                                href={ExpenseReportEvidenceController.download.url(
                                                    params(item.id),
                                                )}
                                                className="inline-flex items-center gap-1 font-medium text-brand hover:underline"
                                            >
                                                <Download className="size-3.5" />
                                                {item.original_filename ??
                                                    'Archivo'}
                                            </a>
                                        ) : (
                                            <Paperclip
                                                className="size-3.5 text-ink-3"
                                                aria-hidden
                                            />
                                        )}
                                        {item.note ? (
                                            <span className="text-ink-2">
                                                {item.note}
                                            </span>
                                        ) : null}
                                        {evidence.can_edit ? (
                                            <button
                                                type="button"
                                                className="ms-auto text-danger-ink hover:underline"
                                                aria-label="Quitar evidencia"
                                                onClick={() =>
                                                    router.delete(
                                                        ExpenseReportEvidenceController.destroy.url(
                                                            params(item.id),
                                                        ),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-3.5" />
                                            </button>
                                        ) : null}
                                    </li>
                                ))}
                            </ul>
                        ) : null}
                        {adding === slot.kind ? (
                            <div className="ps-6">
                                <AddEvidenceForm
                                    expenseRequestId={expenseRequestId}
                                    reportId={reportId}
                                    slot={slot}
                                    onDone={() => setAdding(null)}
                                />
                            </div>
                        ) : null}
                    </li>
                ))}
            </ul>
        </section>
    );
}
