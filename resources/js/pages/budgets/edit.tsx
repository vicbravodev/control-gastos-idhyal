import { Form, Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import BudgetController from '@/actions/App/Http/Controllers/Budgets/BudgetController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatCentsMx } from '@/lib/money';
import { BudgetFormBody } from '@/pages/budgets/_form';
import type { BudgetData, BudgetOptions } from '@/pages/budgets/_form';
import type { BreadcrumbItem } from '@/types';

type BudgetForm = BudgetData & {
    id: number;
    period_starts_on: string | null;
    period_ends_on: string | null;
    status: 'active' | 'cancelled';
    status_label: string;
    cancelled_at: string | null;
    cancelled_by_name: string | null;
    cancellation_reason: string | null;
    committed_cents: number;
    spent_cents: number;
};

type AuditEntry = {
    id: number;
    event:
        | 'created'
        | 'amount_changed'
        | 'scope_changed'
        | 'status_changed'
        | string;
    changes: Record<string, unknown>;
    reason: string | null;
    actor_name: string | null;
    created_at: string | null;
};

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    try {
        return new Date(iso).toLocaleString('es-MX', {
            dateStyle: 'medium',
            timeStyle: 'short',
        });
    } catch {
        return iso;
    }
}

function eventLabel(event: string): string {
    switch (event) {
        case 'created':
            return 'Presupuesto creado';
        case 'amount_changed':
            return 'Cambio de monto';
        case 'scope_changed':
            return 'Cambio de alcance';
        case 'status_changed':
            return 'Cambio de estado';
        default:
            return event;
    }
}

function describeChanges(audit: AuditEntry): string | null {
    const changes = audit.changes ?? {};

    if (audit.event === 'amount_changed') {
        const from = (changes as { from?: { amount_limit_cents?: number } })
            .from?.amount_limit_cents;
        const to = (changes as { to?: { amount_limit_cents?: number } }).to
            ?.amount_limit_cents;

        if (typeof from === 'number' && typeof to === 'number') {
            return `${formatCentsMx(from)} → ${formatCentsMx(to)}`;
        }
    }

    if (audit.event === 'status_changed') {
        const from = (changes as { from?: { status?: string } }).from?.status;
        const to = (changes as { to?: { status?: string } }).to?.status;

        if (from && to) {
            const l = (v: string) =>
                v === 'active' ? 'Activo' : v === 'cancelled' ? 'Cancelado' : v;

            return `${l(from)} → ${l(to)}`;
        }
    }

    if (audit.event === 'created') {
        const amount = (changes as { amount_limit_cents?: number })
            .amount_limit_cents;

        if (typeof amount === 'number') {
            return `Tope inicial: ${formatCentsMx(amount)}`;
        }
    }

    if (audit.event === 'scope_changed') {
        return 'Cambiaron los datos de alcance o periodo';
    }

    return null;
}

export default function BudgetsEdit({
    budget,
    can,
    audits,
    ...options
}: BudgetOptions & {
    budget: BudgetForm;
    can: { update: boolean; cancel: boolean };
    audits: AuditEntry[];
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Presupuestos', href: BudgetController.index.url() },
        { title: `#${budget.id}`, href: BudgetController.edit.url(budget.id) },
    ];
    const isCancelled = budget.status === 'cancelled';
    const { data, setData, put, processing, errors } = useForm<BudgetData>({
        budgetable_type: budget.budgetable_type,
        budgetable_id: budget.budgetable_id,
        period_starts_on: budget.period_starts_on ?? '',
        period_ends_on: budget.period_ends_on ?? '',
        amount_limit_cents: budget.amount_limit_cents,
        priority: budget.priority,
    });
    const [cancelDialogOpen, setCancelDialogOpen] = useState(false);

    function submit(e: FormEvent) {
        e.preventDefault();
        put(BudgetController.update.url(budget.id), { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Presupuesto #${budget.id}`} />
            <form
                onSubmit={submit}
                className="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 sm:p-6"
            >
                <div className="flex flex-col gap-1">
                    <span className="t-overline">Presupuesto #{budget.id}</span>
                    <h1 className="t-h1">Editar presupuesto</h1>
                    <p className="text-ink-3">
                        Cada cambio queda en la bitácora, con quién lo hizo.
                    </p>
                </div>
                {isCancelled ? (
                    <div className="rounded-md border border-line bg-sunken px-5 py-3 text-sm">
                        <p className="font-medium">
                            Cancelado el {formatDateTime(budget.cancelled_at)}
                            {budget.cancelled_by_name
                                ? ` por ${budget.cancelled_by_name}`
                                : ''}
                            . Ya no cuenta para solicitudes nuevas y no se puede
                            editar.
                        </p>
                        {budget.cancellation_reason ? (
                            <p className="text-ink-3">
                                Motivo: {budget.cancellation_reason}
                            </p>
                        ) : null}
                    </div>
                ) : null}
                <BudgetFormBody
                    data={data}
                    setData={setData}
                    errors={errors}
                    options={options}
                    disabled={isCancelled || !can.update}
                    used={budget}
                    statusLabel={budget.status_label}
                    actions={
                        <>
                            {can.cancel && !isCancelled ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="me-auto text-danger-ink"
                                    onClick={() => setCancelDialogOpen(true)}
                                >
                                    Cancelar presupuesto
                                </Button>
                            ) : null}
                            <Button variant="outline" asChild>
                                <Link href={BudgetController.index.url()}>
                                    Volver
                                </Link>
                            </Button>
                            {!isCancelled && can.update ? (
                                <Button type="submit" disabled={processing}>
                                    Guardar cambios
                                </Button>
                            ) : null}
                        </>
                    }
                >
                    <section className="rounded-md border border-line bg-sheet">
                        <h2 className="t-h4 border-b border-line px-5 py-3">
                            Bitácora
                        </h2>
                        {audits.length === 0 ? (
                            <p className="px-5 py-4 text-sm text-ink-3">
                                Sin cambios todavía.
                            </p>
                        ) : (
                            <ul className="divide-y divide-line">
                                {audits.map((a) => (
                                    <li
                                        key={a.id}
                                        className="grid gap-1 px-5 py-3 text-sm sm:grid-cols-[160px_minmax(0,1fr)]"
                                    >
                                        <span className="text-[13px] text-ink-3 tabular-nums">
                                            {formatDateTime(a.created_at)}
                                        </span>
                                        <span>
                                            <span className="font-medium">
                                                {eventLabel(a.event)}
                                            </span>
                                            {describeChanges(a) ? (
                                                <span className="text-ink-2">
                                                    {' '}
                                                    · {describeChanges(a)}
                                                </span>
                                            ) : null}
                                            <span className="block text-[13px] text-ink-3">
                                                {[
                                                    a.actor_name,
                                                    a.reason &&
                                                        `Motivo: ${a.reason}`,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </BudgetFormBody>
            </form>

            <Dialog open={cancelDialogOpen} onOpenChange={setCancelDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancelar presupuesto</DialogTitle>
                        <DialogDescription>
                            Una vez cancelado, este presupuesto deja de ser
                            elegible para nuevas solicitudes. El historial se
                            conserva.
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        {...BudgetController.cancel.form.post({
                            budget: budget.id,
                        })}
                        onSuccess={() => setCancelDialogOpen(false)}
                        className="space-y-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="cancel-budget-reason">
                                        Motivo (obligatorio)
                                    </Label>
                                    <Textarea
                                        id="cancel-budget-reason"
                                        name="reason"
                                        required
                                        rows={3}
                                        minLength={3}
                                        maxLength={500}
                                        placeholder="Explica por qué se cancela este presupuesto…"
                                    />
                                    <InputError message={errors.reason} />
                                </div>
                                <DialogFooter className="gap-2">
                                    <Button
                                        variant="secondary"
                                        type="button"
                                        onClick={() =>
                                            setCancelDialogOpen(false)
                                        }
                                    >
                                        Volver
                                    </Button>
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        className="text-danger-ink"
                                        disabled={processing}
                                    >
                                        {processing
                                            ? 'Cancelando…'
                                            : 'Cancelar presupuesto'}
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
