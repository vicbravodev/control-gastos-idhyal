import { Form, Head, Link } from '@inertiajs/react';
import { Paperclip } from 'lucide-react';
import { useState } from 'react';

import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import { FileDrop, FormSheet, Segmented } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { TripFields } from '@/components/trip-fields';
import type { TripValues } from '@/components/trip-fields';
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

type ConceptOption = {
    id: number;
    name: string;
    is_active?: boolean;
    requires_trip?: boolean;
};

type FormPayload = TripValues & {
    id: number;
    requested_amount_cents: number;
    expense_concept_id: number;
    concept_description: string | null;
    delivery_method: string;
    submission_attachments: { id: number; original_filename: string }[];
};

const breadcrumbs = (id: number): BreadcrumbItem[] => [
    { title: 'Solicitudes', href: ExpenseRequestController.index.url() },
    { title: 'Editar', href: ExpenseRequestController.edit.url(id) },
];

export default function ExpenseRequestsEdit({
    expenseRequest,
    expenseConcepts = [],
}: {
    expenseRequest: FormPayload;
    expenseConcepts?: ConceptOption[];
}) {
    const [delivery, setDelivery] = useState(expenseRequest.delivery_method);
    const [conceptId, setConceptId] = useState(
        String(expenseRequest.expense_concept_id),
    );
    const needsTrip =
        expenseConcepts.find((c) => String(c.id) === conceptId)
            ?.requires_trip === true;

    return (
        <AppLayout breadcrumbs={breadcrumbs(expenseRequest.id)}>
            <Head title="Editar solicitud de gasto" />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 sm:p-6">
                <div>
                    <h1 className="t-h1">Editar solicitud</h1>
                    <p className="mt-1 text-ink-3">
                        Puedes editarla mientras nadie la haya aprobado.
                    </p>
                </div>
                <Form
                    {...ExpenseRequestController.update.form.patch(
                        expenseRequest.id,
                    )}
                    className="flex flex-col gap-5"
                    options={{
                        preserveScroll: true,
                        forceFormData: true,
                    }}
                >
                    {({ processing, errors }) => (
                        <>
                            <FormSheet title="Datos de la solicitud">
                                <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="requested_amount_cents">
                                            Monto solicitado
                                        </Label>
                                        <CurrencyInput
                                            id="requested_amount_cents"
                                            name="requested_amount_cents"
                                            defaultValue={
                                                expenseRequest.requested_amount_cents
                                            }
                                            required
                                        />
                                        <InputError
                                            message={
                                                errors.requested_amount_cents
                                            }
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="expense_concept_id">
                                            Concepto
                                        </Label>
                                        <Select
                                            name="expense_concept_id"
                                            required
                                            value={conceptId}
                                            onValueChange={setConceptId}
                                        >
                                            <SelectTrigger id="expense_concept_id">
                                                <SelectValue placeholder="Selecciona un concepto" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {expenseConcepts.map((c) => (
                                                    <SelectItem
                                                        key={c.id}
                                                        value={String(c.id)}
                                                    >
                                                        {c.name}
                                                        {c.is_active === false
                                                            ? ' (inactivo)'
                                                            : ''}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.expense_concept_id}
                                        />
                                    </div>
                                    <div className="grid gap-2 sm:col-span-2">
                                        <Label htmlFor="concept_description">
                                            Detalle o justificación (opcional)
                                        </Label>
                                        <Textarea
                                            id="concept_description"
                                            name="concept_description"
                                            rows={3}
                                            defaultValue={
                                                expenseRequest.concept_description ??
                                                ''
                                            }
                                        />
                                        <InputError
                                            message={errors.concept_description}
                                        />
                                    </div>
                                    {needsTrip ? (
                                        <div className="sm:col-span-2">
                                            <TripFields
                                                errors={errors}
                                                defaults={expenseRequest}
                                            />
                                        </div>
                                    ) : null}
                                    <div className="grid gap-2">
                                        <span className="text-sm font-medium">
                                            Método de entrega
                                        </span>
                                        <Segmented
                                            label="Método de entrega"
                                            name="delivery_method"
                                            value={delivery}
                                            onChange={setDelivery}
                                            options={[
                                                {
                                                    value: 'transfer',
                                                    label: 'Transferencia',
                                                },
                                                {
                                                    value: 'cash',
                                                    label: 'Efectivo',
                                                },
                                            ]}
                                        />
                                        <InputError
                                            message={errors.delivery_method}
                                        />
                                    </div>
                                </div>
                            </FormSheet>

                            <FormSheet title="Evidencia" optional>
                                <div className="grid gap-3">
                                    <FileDrop
                                        id="attachments"
                                        name="attachments[]"
                                        multiple
                                        accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                                        title="Arrastra archivos o elígelos"
                                        hint="PDF o imagen, hasta 10 archivos de 10 MB. Se suman a los que ya tiene."
                                    />
                                    <InputError message={errors.attachments} />
                                </div>
                                {expenseRequest.submission_attachments.length >
                                0 ? (
                                    <div className="grid gap-2">
                                        <p className="t-overline">
                                            Archivos ya adjuntos
                                        </p>
                                        <ul className="space-y-1">
                                            {expenseRequest.submission_attachments.map(
                                                (a) => (
                                                    <li
                                                        key={a.id}
                                                        className="flex items-center gap-2 text-sm text-ink-2"
                                                    >
                                                        <Paperclip className="size-3.5 shrink-0" />
                                                        {a.original_filename}
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                ) : null}
                            </FormSheet>

                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    size="lg"
                                    disabled={processing}
                                >
                                    {processing
                                        ? 'Guardando…'
                                        : 'Guardar cambios'}
                                </Button>
                                <Button variant="ghost" size="lg" asChild>
                                    <Link
                                        href={ExpenseRequestController.show.url(
                                            expenseRequest.id,
                                        )}
                                    >
                                        Cancelar
                                    </Link>
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </AppLayout>
    );
}
