import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Check,
    Download,
    FileArchive,
    Plus,
    Trash2,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import ClientController from '@/actions/App/Http/Controllers/Sales/ClientController';
import ClientServiceController from '@/actions/App/Http/Controllers/Sales/ClientServiceController';
import ClientServiceDossierController from '@/actions/App/Http/Controllers/Sales/ClientServiceDossierController';
import IssuedInvoiceController from '@/actions/App/Http/Controllers/Sales/IssuedInvoiceController';
import IssuedInvoiceEvidenceController from '@/actions/App/Http/Controllers/Sales/IssuedInvoiceEvidenceController';
import ConfirmationDialog from '@/components/confirmation-dialog';
import { FileDrop, FormSheet } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Monto } from '@/components/monto';
import { Button } from '@/components/ui/button';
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
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { cn } from '@/lib/utils';

type ServiceInfo = {
    id: number;
    name: string;
    description: string | null;
    starts_on: string | null;
    ends_on: string | null;
    amount_cents: number | null;
    client: { id: number; name: string; rfc: string | null };
};

type Invoice = {
    id: number;
    label: string;
    cfdi_uuid: string | null;
    issued_at: string | null;
    total_cents: number;
    receptor_rfc: string | null;
    metodo_pago: string | null;
    sat_estado: 'vigente' | 'cancelado' | 'no_encontrado' | null;
    sat_estado_label: string | null;
    collected_on: string | null;
    collected_amount_cents: number | null;
    payment_reference: string | null;
    files: { id: number; name: string; kind: 'xml' | 'pdf' }[];
    evidence: {
        id: number;
        kind: string;
        label: string;
        note: string | null;
        file: string | null;
        by: string | null;
        created_at: string | null;
    }[];
    missing: string[];
    warnings: string[];
};

type KindOption = { value: string; label: string; proves: string | null };

const satTone = {
    vigente: 'bg-done-soft text-done-ink',
    cancelado: 'bg-danger-soft text-danger-ink',
    no_encontrado: 'bg-pending-soft text-pending-ink',
} as const;

function AddInvoice({ serviceId }: { serviceId: number }) {
    const [round, setRound] = useState(0);
    const form = useForm<{
        xml: File | null;
        pdf: File | null;
        folio: string;
        issued_on: string;
        total_cents: number;
    }>({ xml: null, pdf: null, folio: '', issued_on: '', total_cents: 0 });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(IssuedInvoiceController.store.url(serviceId), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setRound((r) => r + 1);
            },
        });
    }

    return (
        <FormSheet title="Agregar factura">
            <form key={round} onSubmit={submit} className="flex flex-col gap-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid content-start gap-2">
                        <FileDrop
                            id="invoice-xml"
                            accept=".xml,text/xml,application/xml"
                            title="XML de la factura"
                            hint="Con el XML se lee todo y se revisa en el SAT."
                            onFiles={(f) => form.setData('xml', f[0] ?? null)}
                        />
                        <InputError message={form.errors.xml} />
                    </div>
                    <div className="grid content-start gap-2">
                        <FileDrop
                            id="invoice-pdf"
                            accept=".pdf,application/pdf"
                            title="PDF de la factura"
                            hint="Opcional si subes el XML."
                            onFiles={(f) => form.setData('pdf', f[0] ?? null)}
                        />
                        <InputError message={form.errors.pdf} />
                    </div>
                </div>
                {form.data.xml === null ? (
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="invoice-folio">Folio</Label>
                            <Input
                                id="invoice-folio"
                                value={form.data.folio}
                                onChange={(e) =>
                                    form.setData('folio', e.target.value)
                                }
                            />
                            <InputError message={form.errors.folio} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="invoice-date">Fecha</Label>
                            <Input
                                id="invoice-date"
                                type="date"
                                value={form.data.issued_on}
                                onChange={(e) =>
                                    form.setData('issued_on', e.target.value)
                                }
                            />
                            <InputError message={form.errors.issued_on} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="invoice-total">Total</Label>
                            <CurrencyInput
                                id="invoice-total"
                                value={form.data.total_cents}
                                onChange={(v) => form.setData('total_cents', v)}
                            />
                            <InputError message={form.errors.total_cents} />
                        </div>
                        <p className="text-xs text-ink-3 sm:col-span-3">
                            Sin XML, escribe los datos de la factura. Súbelo
                            después si lo consigues.
                        </p>
                    </div>
                ) : null}
                <Button
                    type="submit"
                    variant="outline"
                    className="self-start"
                    disabled={form.processing}
                >
                    {form.processing ? 'Guardando…' : 'Guardar factura'}
                </Button>
            </form>
        </FormSheet>
    );
}

function AddEvidence({
    invoiceId,
    kinds,
    onDone,
}: {
    invoiceId: number;
    kinds: KindOption[];
    onDone: () => void;
}) {
    const form = useForm<{ kind: string; note: string; file: File | null }>({
        kind: kinds[0]?.value ?? 'otro',
        note: '',
        file: null,
    });
    const id = `evidence-${invoiceId}`;

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(IssuedInvoiceEvidenceController.store.url(invoiceId), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onDone();
            },
        });
    }

    return (
        <form
            onSubmit={submit}
            className="mt-2 flex flex-col gap-3 rounded-sm border border-line bg-sunken p-3"
        >
            <div className="grid gap-1.5">
                <Label htmlFor={`${id}-kind`}>Qué es</Label>
                <Select
                    value={form.data.kind}
                    onValueChange={(v) => form.setData('kind', v)}
                >
                    <SelectTrigger id={`${id}-kind`}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {kinds.map((k) => (
                            <SelectItem key={k.value} value={k.value}>
                                {k.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={`${id}-file`}>Archivo</Label>
                <Input
                    id={`${id}-file`}
                    type="file"
                    accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                    onChange={(e) =>
                        form.setData('file', e.target.files?.[0] ?? null)
                    }
                />
                <InputError message={form.errors.file} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={`${id}-note`}>
                    Nota{' '}
                    <span className="font-normal text-ink-3">
                        (opcional si subes archivo)
                    </span>
                </Label>
                <Textarea
                    id={`${id}-note`}
                    rows={2}
                    maxLength={2000}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                />
                <InputError message={form.errors.note} />
            </div>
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

function Collection({ invoice }: { invoice: Invoice }) {
    const form = useForm({
        collected_on: invoice.collected_on ?? '',
        collected_amount_cents:
            invoice.collected_amount_cents ?? invoice.total_cents,
        payment_reference: invoice.payment_reference ?? '',
    });
    const id = `cobro-${invoice.id}`;

    function submit(e: FormEvent) {
        e.preventDefault();
        form.put(IssuedInvoiceController.update.url(invoice.id), {
            preserveScroll: true,
        });
    }

    return (
        <form
            onSubmit={submit}
            className="grid items-end gap-3 sm:grid-cols-[150px_160px_minmax(0,1fr)_auto]"
        >
            <div className="grid gap-1.5">
                <Label htmlFor={`${id}-on`}>Cobrada el</Label>
                <Input
                    id={`${id}-on`}
                    type="date"
                    value={form.data.collected_on}
                    onChange={(e) =>
                        form.setData('collected_on', e.target.value)
                    }
                />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={`${id}-amount`}>Monto cobrado</Label>
                <CurrencyInput
                    id={`${id}-amount`}
                    value={form.data.collected_amount_cents}
                    onChange={(v) => form.setData('collected_amount_cents', v)}
                />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={`${id}-ref`}>Referencia bancaria</Label>
                <Input
                    id={`${id}-ref`}
                    value={form.data.payment_reference}
                    onChange={(e) =>
                        form.setData('payment_reference', e.target.value)
                    }
                    placeholder="SPEI, cheque o depósito"
                />
            </div>
            <Button
                type="submit"
                size="sm"
                variant="outline"
                disabled={form.processing}
            >
                Guardar cobro
            </Button>
            <div className="sm:col-span-4">
                <InputError
                    message={
                        form.errors.collected_on ??
                        form.errors.collected_amount_cents ??
                        form.errors.payment_reference
                    }
                />
            </div>
        </form>
    );
}

function InvoiceCard({
    invoice,
    kinds,
    canManage,
    onRemove,
}: {
    invoice: Invoice;
    kinds: KindOption[];
    canManage: boolean;
    onRemove: () => void;
}) {
    const [adding, setAdding] = useState(false);

    return (
        <section
            id={`factura-${invoice.id}`}
            className="scroll-mt-24 overflow-hidden rounded-md border border-line bg-sheet"
        >
            <div className="flex flex-wrap items-start gap-3 border-b border-line px-5 py-3.5">
                <div className="min-w-0 flex-1">
                    <p className="font-semibold">Factura {invoice.label}</p>
                    <p className="text-xs text-ink-3">
                        {formatDate(invoice.issued_at)}
                        {invoice.metodo_pago ? ` · ${invoice.metodo_pago}` : ''}
                        {invoice.cfdi_uuid ? (
                            <span className="ms-1 font-mono">
                                · {invoice.cfdi_uuid}
                            </span>
                        ) : null}
                    </p>
                </div>
                {invoice.sat_estado ? (
                    <span
                        className={cn(
                            'rounded-xs px-1.5 py-0.5 text-xs font-medium',
                            satTone[invoice.sat_estado],
                        )}
                    >
                        SAT: {invoice.sat_estado_label}
                    </span>
                ) : null}
                <Monto cents={invoice.total_cents} className="font-semibold" />
            </div>

            {invoice.warnings.length > 0 ? (
                <div
                    role="alert"
                    className="mx-5 mt-4 flex gap-3 rounded-sm border border-danger-ink/30 bg-danger-soft px-4 py-3 text-sm text-danger-ink"
                >
                    <TriangleAlert
                        className="mt-0.5 size-4 shrink-0"
                        aria-hidden
                    />
                    <ul className="list-disc ps-4">
                        {invoice.warnings.map((w) => (
                            <li key={w}>{w}</li>
                        ))}
                    </ul>
                </div>
            ) : null}

            <div className="flex flex-wrap gap-2 px-5 pt-4">
                {invoice.files.map((f) => (
                    <Button key={f.id} variant="outline" size="sm" asChild>
                        <a
                            href={IssuedInvoiceController.file.url({
                                invoice: invoice.id,
                                attachment: f.id,
                            })}
                        >
                            <Download />
                            {f.kind === 'xml' ? 'XML' : 'PDF'}
                        </a>
                    </Button>
                ))}
            </div>

            <div className="px-5 py-4">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 className="text-sm font-semibold">Evidencia</h3>
                    {invoice.missing.length > 0 ? (
                        <span className="rounded-sm bg-danger-soft px-2 py-0.5 text-xs font-medium text-danger-ink">
                            Falta probar: {invoice.missing.join(', ')}
                        </span>
                    ) : (
                        <span className="inline-flex items-center gap-1 text-xs font-medium text-done-ink">
                            <Check className="size-3.5" aria-hidden />
                            Acuerdo, entrega y cobro probados
                        </span>
                    )}
                </div>
                <ul className="mt-2 flex flex-col divide-y divide-line">
                    {invoice.evidence.map((e) => (
                        <li
                            key={e.id}
                            className="flex flex-wrap items-center gap-2 py-2 text-[13px]"
                        >
                            <span className="font-medium">{e.label}</span>
                            {e.file ? (
                                <a
                                    href={IssuedInvoiceEvidenceController.download.url(
                                        { invoice: invoice.id, evidence: e.id },
                                    )}
                                    className="inline-flex items-center gap-1 text-brand hover:underline"
                                >
                                    <Download className="size-3.5" />
                                    {e.file}
                                </a>
                            ) : null}
                            {e.note ? (
                                <span className="text-ink-2">{e.note}</span>
                            ) : null}
                            {canManage ? (
                                <button
                                    type="button"
                                    className="ms-auto text-danger-ink hover:underline"
                                    aria-label="Quitar evidencia"
                                    onClick={() =>
                                        router.delete(
                                            IssuedInvoiceEvidenceController.destroy.url(
                                                {
                                                    invoice: invoice.id,
                                                    evidence: e.id,
                                                },
                                            ),
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Trash2 className="size-3.5" />
                                </button>
                            ) : null}
                        </li>
                    ))}
                    {invoice.evidence.length === 0 ? (
                        <li className="py-2 text-[13px] text-ink-3">
                            Sin evidencia todavía.
                        </li>
                    ) : null}
                </ul>
                {canManage ? (
                    adding ? (
                        <AddEvidence
                            invoiceId={invoice.id}
                            kinds={kinds}
                            onDone={() => setAdding(false)}
                        />
                    ) : (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            className="mt-2"
                            onClick={() => setAdding(true)}
                        >
                            <Plus />
                            Agregar evidencia
                        </Button>
                    )
                ) : null}
            </div>

            <div className="border-t border-line px-5 py-4">
                <h3 className="mb-2 text-sm font-semibold">Cobro</h3>
                {canManage ? (
                    <Collection invoice={invoice} />
                ) : (
                    <p className="text-sm text-ink-2">
                        {invoice.collected_on
                            ? `${formatDate(invoice.collected_on)}${invoice.payment_reference ? ` · ${invoice.payment_reference}` : ''}`
                            : 'Sin cobro registrado.'}
                    </p>
                )}
            </div>

            {canManage ? (
                <div className="flex justify-end border-t border-line px-5 py-3">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={onRemove}
                    >
                        <Trash2 />
                        Quitar factura
                    </Button>
                </div>
            ) : null}
        </section>
    );
}

export default function ServiceShow({
    service,
    invoices,
    evidenceKinds,
    canManage,
}: {
    service: ServiceInfo;
    invoices: Invoice[];
    evidenceKinds: KindOption[];
    canManage: boolean;
}) {
    const [toRemove, setToRemove] = useState<Invoice | null>(null);
    const [removing, setRemoving] = useState(false);
    const invoiced = invoices.reduce((a, i) => a + i.total_cents, 0);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Ventas', href: ClientController.index.url() },
                {
                    title: service.client.name,
                    href: ClientController.show.url(service.client.id),
                },
                {
                    title: service.name,
                    href: ClientServiceController.show.url(service.id),
                },
            ]}
        >
            <Head title={service.name} />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <Link
                            href={ClientController.show.url(service.client.id)}
                            className="t-overline hover:underline"
                        >
                            {service.client.name}
                        </Link>
                        <h1 className="t-h1">{service.name}</h1>
                        <p className="text-ink-3">
                            {service.starts_on
                                ? `${formatDate(service.starts_on)} al ${formatDate(service.ends_on)} · `
                                : ''}
                            Facturado <Monto cents={invoiced} />
                            {service.amount_cents ? (
                                <>
                                    {' '}
                                    de <Monto
                                        cents={service.amount_cents}
                                    />{' '}
                                    acordados
                                </>
                            ) : null}
                        </p>
                        {service.description ? (
                            <p className="max-w-2xl text-sm text-ink-2">
                                {service.description}
                            </p>
                        ) : null}
                    </div>
                    <Button variant="outline" asChild>
                        <a
                            href={ClientServiceDossierController.url(
                                service.id,
                            )}
                        >
                            <FileArchive />
                            Expediente (ZIP)
                        </a>
                    </Button>
                </div>

                {canManage ? <AddInvoice serviceId={service.id} /> : null}

                {invoices.map((i) => (
                    <InvoiceCard
                        key={i.id}
                        invoice={i}
                        kinds={evidenceKinds}
                        canManage={canManage}
                        onRemove={() => setToRemove(i)}
                    />
                ))}
                {invoices.length === 0 ? (
                    <p className="rounded-md border border-line bg-sheet p-5 text-ink-3">
                        Este servicio todavía no tiene facturas.
                    </p>
                ) : null}
            </div>
            <ConfirmationDialog
                open={toRemove !== null}
                onOpenChange={(o) => !o && setToRemove(null)}
                title={`¿Quitar la factura ${toRemove?.label ?? ''}?`}
                description="Se quita de este servicio, pero ella, su evidencia y sus archivos se conservan."
                confirmLabel="Quitar"
                variant="destructive"
                processing={removing}
                onConfirm={() => {
                    if (!toRemove) {
                        return;
                    }

                    setRemoving(true);
                    router.delete(
                        IssuedInvoiceController.destroy.url(toRemove.id),
                        {
                            preserveScroll: true,
                            onFinish: () => {
                                setRemoving(false);
                                setToRemove(null);
                            },
                        },
                    );
                }}
            />
        </AppLayout>
    );
}
