import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';

import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import type { ChainGroup } from '@/components/approval-policies/chain-diagram';
import { FileDrop, FormSheet, Segmented } from '@/components/form-sheet';
import { InfoAlert } from '@/components/idhyal';
import InputError from '@/components/input-error';
import { Monto } from '@/components/monto';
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
import { formatCentsMx } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type BudgetInfo = {
    label: string;
    limit_cents: number;
    available_cents: number;
};

/** Presupuesto que cubriría la solicitud y cuánto queda después de ella. */
function BudgetBar({
    budget,
    pending,
    cents,
}: {
    budget: BudgetInfo | null | undefined;
    pending: boolean;
    cents: number;
}) {
    if (pending) {
        return (
            <p className="text-[13px] text-ink-3">
                Elige el estado para ver su presupuesto.
            </p>
        );
    }

    if (!budget) {
        return (
            <p className="text-[13px] text-ink-3">
                No hay presupuesto activo que cubra esta solicitud.
            </p>
        );
    }

    const after = budget.available_cents - cents;
    const used = budget.limit_cents - after;
    const pct = (n: number) =>
        budget.limit_cents > 0
            ? Math.min(100, Math.max(0, (n / budget.limit_cents) * 100))
            : 100;

    return (
        <div className="flex flex-col gap-1.5">
            <div className="flex items-baseline justify-between gap-2 text-[13px]">
                <span className="text-ink-3">Presupuesto · {budget.label}</span>
                <span
                    className={cn(
                        'font-medium tabular-nums',
                        after < 0 && 'text-danger-ink',
                    )}
                >
                    {after < 0
                        ? `${formatCentsMx(-after)} de más`
                        : `quedan ${formatCentsMx(after)}`}
                </span>
            </div>
            <div className="flex h-2 overflow-hidden rounded-full bg-sunken">
                <span
                    className="bg-ink-3"
                    style={{
                        width: `${pct(budget.limit_cents - budget.available_cents)}%`,
                    }}
                />
                <span
                    className={after < 0 ? 'bg-danger-solid' : 'bg-brand'}
                    style={{
                        width: `${pct(used) - pct(budget.limit_cents - budget.available_cents)}%`,
                    }}
                />
            </div>
            <span className="text-[12px] text-ink-3 tabular-nums">
                De {formatCentsMx(budget.limit_cents)} asignados
            </span>
        </div>
    );
}

type ConceptOption = { id: number; name: string; requires_trip?: boolean };
type StateOption = { id: number; name: string };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Solicitudes', href: ExpenseRequestController.index.url() },
    { title: 'Nueva solicitud', href: ExpenseRequestController.create.url() },
];

export default function ExpenseRequestsCreate({
    expenseConcepts = [],
    availableStates = [],
    requiresStatePick = false,
    approvalChain = [],
    budgets = null,
    syndicates = null,
}: {
    /** null: la marca no usa sindicatos. */
    syndicates?: { id: number; name: string }[] | null;
    budgets?: Record<string, BudgetInfo | null> | null;
    approvalChain?: ChainGroup[];
    expenseConcepts?: ConceptOption[];
    availableStates?: StateOption[];
    requiresStatePick?: boolean;
}) {
    const [cents, setCents] = useState(0);
    const [stateId, setStateId] = useState('');
    const [delivery, setDelivery] = useState('cash');
    const [conceptId, setConceptId] = useState(
        expenseConcepts[0] ? String(expenseConcepts[0].id) : '',
    );
    const needsTrip =
        expenseConcepts.find((c) => String(c.id) === conceptId)
            ?.requires_trip === true;
    const askState = requiresStatePick && availableStates.length > 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nueva solicitud de gasto" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div>
                    <h1 className="t-h1">Nueva solicitud de gasto</h1>
                    <p className="mt-1 text-ink-3">
                        Pide el dinero antes de gastarlo. Si ya lo pagaste tú,{' '}
                        <Link
                            href={ExpenseRequestController.createReimbursement.url()}
                            className="font-medium text-brand underline-offset-2 hover:underline"
                        >
                            pide un reembolso
                        </Link>
                        .
                    </p>
                </div>

                <Form
                    {...ExpenseRequestController.store.form()}
                    className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]"
                    options={{ preserveScroll: true, forceFormData: true }}
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="flex min-w-0 flex-col gap-5">
                                <FormSheet
                                    title="Qué vas a gastar"
                                    step="1 de 3"
                                >
                                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div className="grid content-start gap-2">
                                            <Label htmlFor="expense_concept_id">
                                                Concepto
                                            </Label>
                                            {expenseConcepts.length === 0 ? (
                                                <p className="text-sm text-danger-ink">
                                                    No hay conceptos activos. Un
                                                    administrador debe darlos de
                                                    alta antes de crear
                                                    solicitudes.
                                                </p>
                                            ) : (
                                                <Select
                                                    name="expense_concept_id"
                                                    required
                                                    value={conceptId}
                                                    onValueChange={setConceptId}
                                                >
                                                    <SelectTrigger id="expense_concept_id">
                                                        <SelectValue placeholder="Elige un concepto" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {expenseConcepts.map(
                                                            (c) => (
                                                                <SelectItem
                                                                    key={c.id}
                                                                    value={String(
                                                                        c.id,
                                                                    )}
                                                                >
                                                                    {c.name}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            )}
                                            <span className="text-xs text-ink-3">
                                                Define la partida y si pide CFDI
                                                al comprobar.
                                            </span>
                                            <InputError
                                                message={
                                                    errors.expense_concept_id
                                                }
                                            />
                                        </div>
                                        <div className="grid content-start gap-2">
                                            <Label htmlFor="requested_amount_cents">
                                                Monto
                                            </Label>
                                            <CurrencyInput
                                                id="requested_amount_cents"
                                                name="requested_amount_cents"
                                                required
                                                onChange={setCents}
                                            />
                                            <span className="text-xs text-ink-3">
                                                Con centavos. Es lo máximo que
                                                podrás comprobar sin justificar.
                                            </span>
                                            <InputError
                                                message={
                                                    errors.requested_amount_cents
                                                }
                                            />
                                        </div>
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="concept_description">
                                            Detalle o justificación{' '}
                                            <span className="font-normal text-ink-3">
                                                (opcional)
                                            </span>
                                        </Label>
                                        <Textarea
                                            id="concept_description"
                                            name="concept_description"
                                            rows={3}
                                            placeholder="Para qué es el gasto"
                                        />
                                        <InputError
                                            message={errors.concept_description}
                                        />
                                    </div>
                                    {needsTrip ? (
                                        <TripFields errors={errors} />
                                    ) : null}
                                    {syndicates && syndicates.length > 0 ? (
                                        <div className="grid max-w-sm gap-2">
                                            <Label htmlFor="syndicate_id">
                                                Sindicato{' '}
                                                <span className="font-normal text-ink-3">
                                                    (opcional)
                                                </span>
                                            </Label>
                                            <Select name="syndicate_id">
                                                <SelectTrigger id="syndicate_id">
                                                    <SelectValue placeholder="Ninguno" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {syndicates.map((s) => (
                                                        <SelectItem
                                                            key={s.id}
                                                            value={String(s.id)}
                                                        >
                                                            {s.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                message={errors.syndicate_id}
                                            />
                                        </div>
                                    ) : null}
                                </FormSheet>

                                <FormSheet
                                    title="Cómo y de dónde sale"
                                    step="2 de 3"
                                >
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
                                    {askState ? (
                                        <div className="grid max-w-sm gap-2">
                                            <Label htmlFor="state_id">
                                                Estado al que se carga el gasto
                                            </Label>
                                            <Select
                                                name="state_id"
                                                required
                                                onValueChange={setStateId}
                                            >
                                                <SelectTrigger id="state_id">
                                                    <SelectValue placeholder="Elige el estado" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {availableStates.map(
                                                        (s) => (
                                                            <SelectItem
                                                                key={s.id}
                                                                value={String(
                                                                    s.id,
                                                                )}
                                                            >
                                                                {s.name}
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectContent>
                                            </Select>
                                            <span className="text-xs text-ink-3">
                                                Coordinas varios estados. Elige
                                                qué presupuesto estatal afecta.
                                            </span>
                                            <InputError
                                                message={errors.state_id}
                                            />
                                        </div>
                                    ) : null}
                                </FormSheet>

                                <FormSheet
                                    title="Evidencia"
                                    optional
                                    step="3 de 3"
                                >
                                    <FileDrop
                                        id="attachments"
                                        name="attachments[]"
                                        multiple
                                        accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp"
                                        title="Arrastra cotizaciones o elige archivos"
                                        hint="PDF o imagen, hasta 10 archivos de 10 MB. No sustituye la comprobación después del pago."
                                    />
                                    <InputError message={errors.attachments} />
                                </FormSheet>

                                {errors.approval_policy ? (
                                    <InfoAlert
                                        tone="danger"
                                        title="No se pudo enviar"
                                    >
                                        {errors.approval_policy}
                                    </InfoAlert>
                                ) : null}

                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        size="lg"
                                        disabled={
                                            processing ||
                                            expenseConcepts.length === 0
                                        }
                                    >
                                        {processing
                                            ? 'Enviando…'
                                            : 'Enviar a aprobación'}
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
                                <FormSheet title="Resumen">
                                    <div className="flex flex-col gap-1">
                                        <span className="t-overline">
                                            Vas a pedir
                                        </span>
                                        <Monto
                                            cents={cents}
                                            className="text-[28px] leading-9 font-semibold"
                                        />
                                    </div>
                                    {budgets ? (
                                        <BudgetBar
                                            budget={budgets[stateId]}
                                            pending={askState && !stateId}
                                            cents={cents}
                                        />
                                    ) : null}
                                    <ol className="flex flex-col gap-3 text-sm">
                                        {[
                                            [
                                                'Se aprueba',
                                                'Según la política de aprobación vigente.',
                                            ],
                                            [
                                                'Contabilidad paga',
                                                delivery === 'cash'
                                                    ? 'En efectivo.'
                                                    : 'Por transferencia.',
                                            ],
                                            [
                                                'Tú compruebas',
                                                'Con CFDI o recibo, después del pago.',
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
                                {approvalChain.length > 0 ? (
                                    <FormSheet title="Quién la aprueba">
                                        <ol className="flex flex-col gap-3 text-sm">
                                            {approvalChain.map((g, gi) => (
                                                <li
                                                    key={gi}
                                                    className="flex gap-3"
                                                >
                                                    <span className="grid size-6 shrink-0 place-items-center rounded-full bg-sunken text-xs font-medium text-ink-2 tabular-nums">
                                                        {gi + 1}
                                                    </span>
                                                    <span className="min-w-0">
                                                        {g.mode !== 'single' ? (
                                                            <span className="block text-[13px] text-ink-3">
                                                                {g.mode ===
                                                                'any'
                                                                    ? 'Basta con uno de:'
                                                                    : 'Firman todos:'}
                                                            </span>
                                                        ) : null}
                                                        {g.steps.map((st) => (
                                                            <span
                                                                key={st.order}
                                                                className={cn(
                                                                    'block',
                                                                    st.min_amount_cents !==
                                                                        null &&
                                                                        cents <=
                                                                            st.min_amount_cents &&
                                                                        'opacity-50',
                                                                )}
                                                            >
                                                                <span className="font-medium">
                                                                    {st.label}
                                                                </span>
                                                                {st.min_amount_cents !==
                                                                null ? (
                                                                    <span className="block text-[13px] text-ink-3">
                                                                        Solo si
                                                                        pasa de{' '}
                                                                        {formatCentsMx(
                                                                            st.min_amount_cents,
                                                                        )}
                                                                    </span>
                                                                ) : null}
                                                            </span>
                                                        ))}
                                                    </span>
                                                </li>
                                            ))}
                                        </ol>
                                    </FormSheet>
                                ) : null}
                            </aside>
                        </>
                    )}
                </Form>
            </div>
        </AppLayout>
    );
}
