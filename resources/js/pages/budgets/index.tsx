import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { Pencil, Plus, Search } from 'lucide-react';
import { useState } from 'react';

import BudgetController from '@/actions/App/Http/Controllers/Budgets/BudgetController';
import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import { InfoAlert } from '@/components/idhyal';
import InputError from '@/components/input-error';
import { Monto } from '@/components/monto';
import { PaginationNav } from '@/components/pagination-nav';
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
import { formatDate } from '@/lib/dates';
import { formatCentsMx } from '@/lib/money';
import { cn } from '@/lib/utils';

type BudgetRow = {
    id: number;
    period_starts_on: string | null;
    period_ends_on: string | null;
    amount_limit_cents: number;
    priority: number | null;
    scope_kind: string;
    scope_label: string;
    committed_cents: number;
    spent_cents: number;
    remaining_after_spend_cents: number;
    status: 'active' | 'cancelled';
    status_label: string;
    can_edit: boolean;
    can_cancel: boolean;
};

type Paginator = {
    data: BudgetRow[];
    links: { url: string | null; label: string; active: boolean }[];
    last_page: number;
    current_page: number;
};

type Filters = {
    search: string;
    status: 'active' | 'cancelled' | 'all';
};

function scopeKindLabel(kind: string): string {
    switch (kind) {
        case 'user':
            return 'Usuario';
        case 'role':
            return 'Rol';
        case 'state':
            return 'Estado';
        case 'region':
            return 'Región';
        default:
            return kind;
    }
}

function formatPeriod(starts: string | null, ends: string | null): string {
    if (!starts && !ends) {
        return 'Periodo abierto';
    }

    return `${formatDate(starts)} – ${formatDate(ends)}`;
}

/** Disponible: lo asignado menos lo comprometido (lo pagado ya estaba comprometido). */
function usage(b: {
    amount_limit_cents: number;
    committed_cents: number;
    spent_cents: number;
}) {
    const used = Math.max(b.committed_cents, b.spent_cents);
    const pct = (n: number) =>
        b.amount_limit_cents > 0
            ? Math.min(100, (n / b.amount_limit_cents) * 100)
            : 0;

    return {
        pendingPay: Math.max(0, b.committed_cents - b.spent_cents),
        available: b.amount_limit_cents - used,
        usedPct: pct(used),
        paidPct: pct(b.spent_cents),
        pendingPct: pct(Math.max(0, b.committed_cents - b.spent_cents)),
        over: used > b.amount_limit_cents,
    };
}

function Barra({
    paidPct,
    pendingPct,
    over,
    className,
}: {
    paidPct: number;
    pendingPct: number;
    over: boolean;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex h-2 overflow-hidden rounded-xs bg-sunken',
                className,
            )}
            aria-hidden
        >
            {over ? (
                <div className="h-full w-full bg-danger-ink" />
            ) : (
                <>
                    <div
                        className="h-full bg-brand"
                        style={{ width: `${paidPct}%` }}
                    />
                    <div
                        className="h-full bg-pending-solid"
                        style={{ width: `${pendingPct}%` }}
                    />
                </>
            )}
        </div>
    );
}

const STATUS_TABS: { value: Filters['status']; label: string }[] = [
    { value: 'active', label: 'Activos' },
    { value: 'cancelled', label: 'Cancelados' },
    { value: 'all', label: 'Todos' },
];

type Totals = {
    count: number;
    limit_cents: number;
    committed_cents: number;
    spent_cents: number;
};

export default function BudgetsIndex({
    budgets,
    can,
    filters,
    totals,
    counts,
}: {
    budgets: Paginator;
    can: { create: boolean };
    filters: Filters;
    totals: Totals;
    counts: Record<Filters['status'], number>;
}) {
    const page = usePage<{ errors?: { budget?: string } }>();
    const budgetError = page.props.errors?.budget;
    const [cancelTarget, setCancelTarget] = useState<BudgetRow | null>(null);
    const [search, setSearch] = useState(filters.search);
    const sum = usage({
        amount_limit_cents: totals.limit_cents,
        committed_cents: totals.committed_cents,
        spent_cents: totals.spent_cents,
    });
    const pageSum = budgets.data.reduce(
        (a, b) => ({
            limit: a.limit + b.amount_limit_cents,
            committed:
                a.committed + Math.max(0, b.committed_cents - b.spent_cents),
            spent: a.spent + b.spent_cents,
            available: a.available + usage(b).available,
        }),
        { limit: 0, committed: 0, spent: 0, available: 0 },
    );

    function go(params: Partial<Filters>) {
        const next = { ...filters, ...params };
        const query: Record<string, string> = {};

        if (next.search) {
            query.search = next.search;
        }

        if (next.status !== 'active') {
            query.status = next.status;
        }

        router.get(BudgetController.index.url(), query, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    }

    const year = new Date().getFullYear();

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Presupuestos', href: BudgetController.index.url() },
            ]}
        >
            <Head title="Presupuestos" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <span className="t-overline">Ejercicio {year}</span>
                        <h1 className="t-h1">Presupuestos</h1>
                        <p className="text-ink-3">
                            Tope por periodo y alcance. Se compromete al aprobar
                            una solicitud y pasa a pagado al registrar el pago.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <Link href={ExpenseRequestController.index.url()}>
                                Ir a solicitudes
                            </Link>
                        </Button>
                        {can.create ? (
                            <Button asChild>
                                <Link href={BudgetController.create.url()}>
                                    <Plus />
                                    Nuevo presupuesto
                                </Link>
                            </Button>
                        ) : null}
                    </div>
                </div>

                {budgetError ? (
                    <InfoAlert tone="danger">
                        <InputError message={budgetError} />
                    </InfoAlert>
                ) : null}

                <section className="overflow-hidden rounded-md border border-line bg-sheet">
                    <div className="grid grid-cols-2 gap-px bg-line lg:grid-cols-4">
                        {[
                            {
                                label: 'Asignado',
                                cents: totals.limit_cents,
                                hint: `${totals.count} ${totals.count === 1 ? 'presupuesto activo' : 'presupuestos activos'}`,
                            },
                            {
                                label: 'Comprometido',
                                cents: sum.pendingPay,
                                hint: 'Aprobado, aún sin pagar',
                            },
                            {
                                label: 'Pagado',
                                cents: totals.spent_cents,
                                hint: 'Con pago registrado',
                            },
                            {
                                label: 'Disponible',
                                cents: sum.available,
                                hint:
                                    totals.limit_cents > 0
                                        ? `${((sum.available / totals.limit_cents) * 100).toFixed(1)}% del asignado`
                                        : '—',
                                tone:
                                    sum.available < 0
                                        ? 'text-danger-ink'
                                        : 'text-done-ink',
                            },
                        ].map((c) => (
                            <div
                                key={c.label}
                                className="flex flex-col gap-1 bg-sheet px-5 py-4"
                            >
                                <span className="t-overline">{c.label}</span>
                                <Monto
                                    cents={c.cents}
                                    className={cn(
                                        'text-2xl leading-8 font-semibold',
                                        c.tone,
                                    )}
                                />
                                <span className="text-[13px] text-ink-3">
                                    {c.hint}
                                </span>
                            </div>
                        ))}
                    </div>
                    <div className="flex flex-col gap-2 border-t border-line px-5 py-4">
                        <Barra
                            paidPct={sum.paidPct}
                            pendingPct={sum.pendingPct}
                            over={sum.over}
                        />
                        <div className="flex flex-wrap gap-4 text-xs text-ink-3">
                            <span className="inline-flex items-center gap-1.5">
                                <i className="size-2 rounded-xs bg-brand" />
                                Pagado
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <i className="size-2 rounded-xs bg-pending-solid" />
                                Comprometido
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <i className="size-2 rounded-xs border border-line-strong bg-sunken" />
                                Disponible
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <i className="size-2 rounded-xs bg-danger-ink" />
                                Excedido
                            </span>
                        </div>
                    </div>
                </section>

                <section className="overflow-hidden rounded-md border border-line bg-sheet">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-3">
                        <div
                            role="group"
                            aria-label="Filtrar por estado"
                            className="flex flex-wrap gap-1.5"
                        >
                            {STATUS_TABS.map((t) => (
                                <button
                                    key={t.value}
                                    type="button"
                                    aria-pressed={filters.status === t.value}
                                    onClick={() => go({ status: t.value })}
                                    className="group inline-flex min-h-9 items-center gap-1.5 rounded-sm border border-line-strong bg-sheet px-3 text-[13px] font-medium text-ink-2 hover:bg-sunken aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-sheet"
                                >
                                    {t.label}
                                    <span className="text-ink-3 tabular-nums group-aria-pressed:text-sheet/70">
                                        {counts[t.value]}
                                    </span>
                                </button>
                            ))}
                        </div>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                go({ search });
                            }}
                            className="flex h-9 w-full items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5 sm:w-64"
                        >
                            <Search className="size-4 text-ink-3" aria-hidden />
                            <input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                aria-label="Buscar por alcance"
                                placeholder="Buscar por alcance"
                                className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                            />
                        </form>
                    </div>

                    {budgets.data.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 px-6 py-16 text-center">
                            <h3 className="t-h3">Sin presupuestos</h3>
                            <p className="text-ink-3">
                                {filters.status === 'cancelled'
                                    ? 'No hay presupuestos cancelados.'
                                    : 'No hay presupuestos con este filtro.'}
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[1000px] text-sm">
                                <thead className="bg-sunken text-left">
                                    <tr className="t-overline">
                                        <th className="px-5 py-2.5 font-medium">
                                            Alcance
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Periodo
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-medium">
                                            Prioridad
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-medium">
                                            Asignado
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Uso
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-medium">
                                            Comprometido
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-medium">
                                            Pagado
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-medium">
                                            Disponible
                                        </th>
                                        <th className="px-5 py-2.5">
                                            <span className="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {budgets.data.map((b) => {
                                        const u = usage(b);
                                        const cancelled =
                                            b.status === 'cancelled';
                                        const remainingPct = 100 - u.usedPct;

                                        return (
                                            <tr
                                                key={b.id}
                                                className={cn(
                                                    'hover:bg-paper',
                                                    cancelled && 'text-ink-3',
                                                )}
                                            >
                                                <td className="px-5 py-3">
                                                    <span className="block font-medium whitespace-nowrap">
                                                        {b.scope_label}
                                                    </span>
                                                    <span className="text-[13px] text-ink-3">
                                                        {scopeKindLabel(
                                                            b.scope_kind,
                                                        )}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-3">
                                                    <span className="block">
                                                        {formatPeriod(
                                                            b.period_starts_on,
                                                            b.period_ends_on,
                                                        )}
                                                    </span>
                                                    <span className="text-[13px] text-ink-3">
                                                        {b.status_label}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-3 text-right tabular-nums">
                                                    {b.priority ?? '—'}
                                                </td>
                                                <td className="px-3 py-3 text-right">
                                                    <Monto
                                                        cents={
                                                            b.amount_limit_cents
                                                        }
                                                    />
                                                </td>
                                                <td className="w-44 px-3 py-3">
                                                    <Barra
                                                        paidPct={u.paidPct}
                                                        pendingPct={
                                                            u.pendingPct
                                                        }
                                                        over={u.over}
                                                    />
                                                    <span
                                                        className={cn(
                                                            'mt-1 block text-xs',
                                                            u.over ||
                                                                (!cancelled &&
                                                                    remainingPct <
                                                                        10)
                                                                ? 'font-medium text-danger-ink'
                                                                : !cancelled &&
                                                                    remainingPct <
                                                                        30
                                                                  ? 'font-medium text-pending-ink'
                                                                  : 'text-ink-3',
                                                        )}
                                                    >
                                                        {u.over
                                                            ? 'Excedido'
                                                            : u.usedPct === 0
                                                              ? 'Sin movimientos'
                                                              : `${u.usedPct.toFixed(1)}% usado`}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-3 text-right">
                                                    <Monto
                                                        cents={u.pendingPay}
                                                    />
                                                </td>
                                                <td className="px-3 py-3 text-right">
                                                    <Monto
                                                        cents={b.spent_cents}
                                                    />
                                                </td>
                                                <td className="px-3 py-3 text-right">
                                                    <Monto
                                                        cents={u.available}
                                                        className={
                                                            u.available < 0
                                                                ? 'text-danger-ink'
                                                                : cancelled
                                                                  ? undefined
                                                                  : 'text-done-ink'
                                                        }
                                                    />
                                                </td>
                                                <td className="px-5 py-3">
                                                    <div className="flex justify-end gap-2">
                                                        {b.can_edit ? (
                                                            <Button
                                                                variant="outline"
                                                                size="icon"
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={BudgetController.edit.url(
                                                                        b.id,
                                                                    )}
                                                                    aria-label={`Editar ${b.scope_label}`}
                                                                >
                                                                    <Pencil />
                                                                </Link>
                                                            </Button>
                                                        ) : null}
                                                        {b.can_cancel ? (
                                                            <Button
                                                                variant="outline"
                                                                size="sm"
                                                                className="text-danger-ink"
                                                                onClick={() =>
                                                                    setCancelTarget(
                                                                        b,
                                                                    )
                                                                }
                                                            >
                                                                Cancelar
                                                            </Button>
                                                        ) : null}
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                                <tfoot>
                                    <tr className="border-t-[3px] border-double border-line-strong font-medium">
                                        <td className="px-5 py-3">Total</td>
                                        <td className="px-3 py-3" colSpan={2}>
                                            {budgets.data.length}{' '}
                                            {budgets.data.length === 1
                                                ? 'presupuesto'
                                                : 'presupuestos'}
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <Monto cents={pageSum.limit} />
                                        </td>
                                        <td className="px-3 py-3">
                                            {pageSum.limit > 0
                                                ? `${(((pageSum.limit - pageSum.available) / pageSum.limit) * 100).toFixed(1)}% usado`
                                                : ''}
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <Monto cents={pageSum.committed} />
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <Monto cents={pageSum.spent} />
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <Monto cents={pageSum.available} />
                                        </td>
                                        <td />
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}
                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-[13px] text-ink-3">
                        <p className="max-w-3xl">
                            Si se enciman dos presupuestos, la solicitud se
                            descuenta del de mayor prioridad. Un presupuesto se
                            marca cuando le queda menos de 30% y otra vez cuando
                            baja de 10%.
                        </p>
                        {budgets.last_page > 1 ? (
                            <PaginationNav
                                links={budgets.links}
                                currentPage={budgets.current_page}
                                lastPage={budgets.last_page}
                            />
                        ) : null}
                    </div>
                </section>
            </div>

            <CancelBudgetDialog
                target={cancelTarget}
                onClose={() => setCancelTarget(null)}
            />
        </AppLayout>
    );
}

function CancelBudgetDialog({
    target,
    onClose,
}: {
    target: BudgetRow | null;
    onClose: () => void;
}) {
    return (
        <Dialog
            open={target !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Cancelar presupuesto</DialogTitle>
                    <DialogDescription>
                        Una vez cancelado, este presupuesto deja de ser elegible
                        para nuevas solicitudes. El historial se conserva.
                    </DialogDescription>
                </DialogHeader>
                {target ? (
                    <Form
                        {...BudgetController.cancel.form.post({
                            budget: target.id,
                        })}
                        onSuccess={onClose}
                        className="space-y-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="text-sm">
                                    <p className="font-medium">
                                        {target.scope_label}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {formatPeriod(
                                            target.period_starts_on,
                                            target.period_ends_on,
                                        )}{' '}
                                        ·{' '}
                                        {formatCentsMx(
                                            target.amount_limit_cents,
                                        )}
                                    </p>
                                </div>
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
                                        onClick={onClose}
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
                ) : null}
            </DialogContent>
        </Dialog>
    );
}
