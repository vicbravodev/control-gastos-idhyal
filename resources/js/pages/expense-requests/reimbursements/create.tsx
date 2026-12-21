import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import {
    documentOptions,
    FileDrop,
    FormSheet,
    Segmented,
} from '@/components/form-sheet';
import { InfoAlert } from '@/components/idhyal';
import InputError from '@/components/input-error';
import { Monto } from '@/components/monto';
import { NoCfdiReasonField } from '@/components/no-cfdi-reason-field';
import { TripFields } from '@/components/trip-fields';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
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
import type { BreadcrumbItem } from '@/types';

type ConceptOption = { id: number; name: string; requires_trip?: boolean };
type DocumentType = 'factura' | 'recibo';

type FormState = {
    reported_amount_cents: number;
    expense_concept_id: string;
    concept_description: string;
    document_type: DocumentType;
    no_cfdi_reason: string;
    trip_destination: string;
    trip_starts_on: string;
    trip_ends_on: string;
    trip_purpose: string;
    pdf: File | null;
    xml: File | null;
    expense_report?: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Solicitudes', href: ExpenseRequestController.index.url() },
    {
        title: 'Reembolso',
        href: ExpenseRequestController.createReimbursement.url(),
    },
];

export default function ReimbursementCreate({
    expenseConcepts = [],
}: {
    expenseConcepts?: ConceptOption[];
}) {
    const { brand } = usePage().props;
    const defaultConceptId =
        expenseConcepts[0]?.id !== undefined
            ? String(expenseConcepts[0].id)
            : '';

    const { data, setData, post, processing, errors } = useForm<FormState>({
        reported_amount_cents: 0,
        expense_concept_id: defaultConceptId,
        concept_description: '',
        document_type: brand.default_document_type,
        no_cfdi_reason: '',
        trip_destination: '',
        trip_starts_on: '',
        trip_ends_on: '',
        trip_purpose: '',
        pdf: null,
        xml: null,
    });

    const isFactura = data.document_type === 'factura';
    const needsTrip =
        expenseConcepts.find((c) => String(c.id) === data.expense_concept_id)
            ?.requires_trip === true;

    function submit(e: FormEvent) {
        e.preventDefault();
        post(ExpenseRequestController.storeReimbursement.url(), {
            forceFormData: true,
            preserveScroll: true,
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Reembolso" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div>
                    <h1 className="t-h1">Pedir un reembolso</h1>
                    <p className="mt-1 text-ink-3">
                        Para gastos que ya pagaste tú. Sube el comprobante y,
                        cuando contabilidad lo apruebe, te lo reembolsan. Si aún
                        no gastas,{' '}
                        <Link
                            href={ExpenseRequestController.create.url()}
                            className="font-medium text-brand underline-offset-2 hover:underline"
                        >
                            pide el dinero antes
                        </Link>
                        .
                    </p>
                </div>

                {expenseConcepts.length === 0 ? (
                    <InfoAlert tone="warning" title="No hay conceptos">
                        Un administrador debe dar de alta conceptos antes de
                        pedir reembolsos.
                    </InfoAlert>
                ) : (
                    <form
                        onSubmit={submit}
                        className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]"
                    >
                        <div className="flex min-w-0 flex-col gap-5">
                            <FormSheet title="Qué pagaste" step="1 de 2">
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="expense_concept_id">
                                            Concepto
                                        </Label>
                                        <Select
                                            value={data.expense_concept_id}
                                            onValueChange={(v) =>
                                                setData('expense_concept_id', v)
                                            }
                                        >
                                            <SelectTrigger id="expense_concept_id">
                                                <SelectValue placeholder="Elige un concepto" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {expenseConcepts.map((c) => (
                                                    <SelectItem
                                                        key={c.id}
                                                        value={String(c.id)}
                                                    >
                                                        {c.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.expense_concept_id}
                                        />
                                    </div>
                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="reported_amount_cents">
                                            Monto pagado
                                        </Label>
                                        <CurrencyInput
                                            id="reported_amount_cents"
                                            value={data.reported_amount_cents}
                                            onChange={(v) =>
                                                setData(
                                                    'reported_amount_cents',
                                                    v,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={
                                                errors.reported_amount_cents
                                            }
                                        />
                                    </div>
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="concept_description">
                                        Detalle{' '}
                                        <span className="font-normal text-ink-3">
                                            (opcional)
                                        </span>
                                    </Label>
                                    <Textarea
                                        id="concept_description"
                                        value={data.concept_description}
                                        onChange={(e) =>
                                            setData(
                                                'concept_description',
                                                e.target.value,
                                            )
                                        }
                                        maxLength={2000}
                                        placeholder="Para qué fue el gasto"
                                    />
                                    <InputError
                                        message={errors.concept_description}
                                    />
                                </div>
                                {needsTrip ? (
                                    <TripFields
                                        errors={errors}
                                        values={data}
                                        onChange={(field, value) =>
                                            setData(field, value)
                                        }
                                    />
                                ) : null}
                            </FormSheet>

                            <FormSheet title="Comprobante" step="2 de 2">
                                <div className="grid gap-2">
                                    <span className="text-sm font-medium">
                                        Tipo de documento
                                    </span>
                                    <Segmented
                                        label="Tipo de documento"
                                        value={data.document_type}
                                        onChange={(v) => {
                                            setData(
                                                'document_type',
                                                v as DocumentType,
                                            );

                                            if (v === 'recibo') {
                                                setData('xml', null);
                                            }
                                        }}
                                        options={documentOptions(
                                            brand.default_document_type,
                                            [
                                                {
                                                    value: 'factura',
                                                    label: 'Factura (CFDI)',
                                                },
                                                {
                                                    value: 'recibo',
                                                    label: 'Recibo o nota (sin CFDI)',
                                                },
                                            ],
                                        )}
                                    />
                                    <InputError
                                        message={errors.document_type}
                                    />
                                </div>
                                <div
                                    className={
                                        isFactura
                                            ? 'grid gap-4 sm:grid-cols-2'
                                            : 'grid gap-4'
                                    }
                                >
                                    <div className="grid content-start gap-2">
                                        <FileDrop
                                            id="pdf"
                                            accept={
                                                !isFactura &&
                                                brand.receipt_photos
                                                    ? '.pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png'
                                                    : '.pdf,application/pdf'
                                            }
                                            required
                                            title={
                                                !isFactura &&
                                                brand.receipt_photos
                                                    ? 'PDF o foto'
                                                    : 'PDF'
                                            }
                                            hint={
                                                !isFactura &&
                                                brand.receipt_photos
                                                    ? 'Obligatorio. PDF, JPG o PNG.'
                                                    : 'Obligatorio.'
                                            }
                                            onFiles={(f) =>
                                                setData('pdf', f[0] ?? null)
                                            }
                                        />
                                        <InputError message={errors.pdf} />
                                    </div>
                                    {isFactura ? (
                                        <div className="grid content-start gap-2">
                                            <FileDrop
                                                id="xml"
                                                accept=".xml,text/xml,application/xml"
                                                required
                                                title="XML del CFDI"
                                                hint="Obligatorio en factura."
                                                onFiles={(f) =>
                                                    setData('xml', f[0] ?? null)
                                                }
                                            />
                                            <InputError message={errors.xml} />
                                        </div>
                                    ) : null}
                                </div>
                                {!isFactura &&
                                brand.requires_expense_evidence ? (
                                    <NoCfdiReasonField
                                        value={data.no_cfdi_reason}
                                        onChange={(v) =>
                                            setData('no_cfdi_reason', v)
                                        }
                                        error={errors.no_cfdi_reason}
                                    />
                                ) : null}
                                <InputError message={errors.expense_report} />
                            </FormSheet>

                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    size="lg"
                                    disabled={processing}
                                >
                                    {processing
                                        ? 'Enviando…'
                                        : 'Enviar a contabilidad'}
                                </Button>
                                <Button variant="ghost" size="lg" asChild>
                                    <Link
                                        href={ExpenseRequestController.index.url()}
                                    >
                                        Cancelar
                                    </Link>
                                </Button>
                            </div>
                        </div>

                        <aside className="flex flex-col gap-5 lg:sticky lg:top-6">
                            <FormSheet title="Qué sigue">
                                <div className="flex flex-col gap-1">
                                    <span className="t-overline">
                                        Te reembolsan
                                    </span>
                                    <Monto
                                        cents={data.reported_amount_cents}
                                        className="text-[28px] leading-9 font-semibold"
                                    />
                                </div>
                                <ol className="flex flex-col gap-3 text-sm">
                                    {[
                                        [
                                            'Contabilidad revisa',
                                            'Tu comprobante entra directo a revisión.',
                                        ],
                                        [
                                            'Te reembolsan',
                                            'Al aprobarse, te pagan el monto comprobado.',
                                        ],
                                        [
                                            'Listo',
                                            'No tienes que comprobar después.',
                                        ],
                                    ].map(([t, d], i) => (
                                        <li key={t} className="flex gap-3">
                                            <span className="grid size-6 shrink-0 place-items-center rounded-full border border-line text-xs font-medium text-ink-2">
                                                {i + 1}
                                            </span>
                                            <span>
                                                <span className="block font-medium">
                                                    {t}
                                                </span>
                                                <span className="text-ink-3">
                                                    {d}
                                                </span>
                                            </span>
                                        </li>
                                    ))}
                                </ol>
                            </FormSheet>
                            <section className="rounded-md border border-line bg-sunken p-5 text-sm">
                                <h2 className="t-h4">¿Todavía no pagas?</h2>
                                <p className="mt-1 text-ink-3">
                                    Pide el dinero antes y compruebas después de
                                    gastarlo.
                                </p>
                                <Link
                                    href={ExpenseRequestController.create.url()}
                                    className="mt-2 inline-block font-medium text-brand-text hover:underline"
                                >
                                    Nueva solicitud
                                </Link>
                            </section>
                        </aside>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
