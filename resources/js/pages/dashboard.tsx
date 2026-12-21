import { Head, Link, usePage } from '@inertiajs/react';
import { Check, ChevronRight, Plus, ReceiptText, Search } from 'lucide-react';
import { useMemo, useState } from 'react';

import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import { Monto } from '@/components/monto';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { formatCentsMx } from '@/lib/money';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';

type Kind = 'approve' | 'pay' | 'review' | 'settle' | 'report' | 'fix';

type Item = {
    kind: Kind;
    expense_request_id: number;
    folio: string;
    concept_label: string;
    requester_name: string | null;
    is_reimbursement: boolean;
    region: string;
    amount_cents: number;
    waiting_since: string | null;
    step?: number;
    budget_after_cents?: number | null;
};

type InFlight = {
    expense_request_id: number;
    folio: string;
    concept_label: string;
    status: string;
    amount_cents: number;
    created_at: string | null;
    holder: string;
};

type KindDef = { id: Kind; label: string; missing: string; action: string };

type Props = {
    items: Item[];
    inFlight: InFlight[];
    kinds: KindDef[];
    stats: { active: number; amount_cents: number };
    budget: {
        label: string;
        limit_cents: number;
        available_cents: number;
    } | null;
};

const LATE_DAYS = 4;
const DAY = 86_400_000;

/** El color dice quién actúa: revisar va en azul (revisión); lo demás espera a esta persona. */
const SELLO: Record<Kind, string> = {
    approve: 'bg-pending-soft text-pending-ink',
    pay: 'bg-pending-soft text-pending-ink',
    settle: 'bg-pending-soft text-pending-ink',
    report: 'bg-pending-soft text-pending-ink',
    fix: 'bg-danger-soft text-danger-ink',
    review: 'bg-review-soft text-review-ink',
};

function daysWaiting(iso: string | null): number {
    return iso
        ? Math.max(0, Math.floor((Date.now() - Date.parse(iso)) / DAY))
        : 0;
}

function waitLabel(days: number): string {
    return days === 0 ? 'Hoy' : days === 1 ? '1 día' : `${days} días`;
}

function Sello({ kind, children }: { kind: Kind; children: string }) {
    return (
        <span
            className={cn(
                'inline-flex h-[22px] items-center gap-1.5 rounded-xs px-2 text-xs font-medium whitespace-nowrap before:size-1.5 before:rounded-full before:bg-current',
                SELLO[kind],
            )}
        >
            {children}
        </span>
    );
}

const plural = (n: number, one: string, many: string) =>
    `${n} ${n === 1 ? one : many}`;

export default function Dashboard() {
    const { items, inFlight, kinds, stats, budget } = usePage<Props>().props;
    const approveTotal = items
        .filter((i) => i.kind === 'approve')
        .reduce((a, i) => a + i.amount_cents, 0);
    // Las bandejas de antes llegan aquí con ?kind= puesto.
    const [filter, setFilter] = useState<Kind | 'all'>(() => {
        const kind =
            typeof window === 'undefined'
                ? null
                : new URLSearchParams(window.location.search).get('kind');

        return kinds.some((k) => k.id === kind) ? (kind as Kind) : 'all';
    });
    const [query, setQuery] = useState('');
    const byId = Object.fromEntries(kinds.map((k) => [k.id, k])) as Record<
        Kind,
        KindDef
    >;
    const present = kinds.filter((k) => items.some((i) => i.kind === k.id));

    const visible = useMemo(() => {
        const q = query.trim().toLowerCase();

        return items.filter(
            (i) =>
                (filter === 'all' || i.kind === filter) &&
                (!q ||
                    [i.folio, i.concept_label, i.requester_name ?? '']
                        .join(' ')
                        .toLowerCase()
                        .includes(q)),
        );
    }, [items, filter, query]);

    const total = visible.reduce((sum, i) => sum + i.amount_cents, 0);
    const today = new Intl.DateTimeFormat('es-MX', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date());

    return (
        <AppLayout breadcrumbs={[{ title: 'Pendientes', href: dashboard() }]}>
            <Head title="Pendientes" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex min-w-0 flex-col gap-1">
                        <span className="t-overline first-letter:uppercase">
                            {today}
                        </span>
                        <h1 className="t-h1">
                            {items.length === 0
                                ? 'No te toca nada por ahora'
                                : `Te ${items.length === 1 ? 'toca 1 pendiente' : `tocan ${items.length} pendientes`}`}
                        </h1>
                        <p className="text-ink-3">
                            Primero lo que solo tú puedes mover, lo más viejo
                            arriba. Lo que pasa de {LATE_DAYS} días se marca.
                        </p>
                    </div>
                    <div className="hidden gap-2 sm:flex">
                        <Button asChild variant="outline">
                            <Link
                                href={ExpenseRequestController.createReimbursement.url()}
                            >
                                <ReceiptText aria-hidden />
                                Comprobar directo
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={ExpenseRequestController.create.url()}>
                                <Plus aria-hidden />
                                Nueva solicitud
                            </Link>
                        </Button>
                    </div>
                </div>

                {present.length > 1 ? (
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        {present.slice(0, 4).map((k) => {
                            const rows = items.filter((i) => i.kind === k.id);
                            const oldest = Math.max(
                                ...rows.map((r) =>
                                    daysWaiting(r.waiting_since),
                                ),
                            );

                            return (
                                <div
                                    key={k.id}
                                    className="flex flex-col gap-1 rounded-md border border-line bg-sheet px-4 py-3.5"
                                >
                                    <span className="t-overline">
                                        {k.label}
                                    </span>
                                    <Monto
                                        cents={rows.reduce(
                                            (s, r) => s + r.amount_cents,
                                            0,
                                        )}
                                        className="text-xl leading-7 font-semibold"
                                    />
                                    <span className="text-[13px] text-ink-3">
                                        {plural(
                                            rows.length,
                                            'solicitud',
                                            'solicitudes',
                                        )}
                                        {oldest > 0
                                            ? ` · la más vieja, ${waitLabel(oldest)}`
                                            : ''}
                                    </span>
                                </div>
                            );
                        })}
                    </div>
                ) : null}

                <div
                    className={cn(
                        'grid items-start gap-5',
                        (stats.active > 0 || budget) &&
                            'lg:grid-cols-[minmax(0,1fr)_300px]',
                    )}
                >
                    <div className="flex min-w-0 flex-col gap-5">
                        <section
                            aria-labelledby="t-bandeja"
                            className={cn(
                                'rounded-md border bg-sheet',
                                items.length > 0
                                    ? 'border-pending-solid/60'
                                    : 'border-line',
                            )}
                        >
                            <h2 id="t-bandeja" className="sr-only">
                                Bandeja
                            </h2>
                            {present.length <= 1 ? (
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3 sm:px-5">
                                    <div className="flex items-center gap-3">
                                        <span className="inline-flex items-center gap-1.5 rounded-sm bg-pending-soft px-2 py-1 text-[13px] font-semibold text-pending-ink before:size-1.5 before:rounded-full before:bg-current">
                                            Te toca
                                        </span>
                                        <span className="font-semibold">
                                            {present[0]
                                                ? present[0].missing
                                                : 'Nada por ahora'}
                                        </span>
                                    </div>
                                    <span className="text-[13px] text-ink-3">
                                        Lo más viejo arriba
                                    </span>
                                </div>
                            ) : (
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3 sm:px-5">
                                    <div
                                        role="group"
                                        aria-label="Filtrar por qué falta"
                                        className="flex flex-wrap gap-1.5"
                                    >
                                        {[
                                            {
                                                id: 'all' as const,
                                                label: 'Todo',
                                                n: items.length,
                                            },
                                            ...present.map((k) => ({
                                                id: k.id,
                                                label: k.label,
                                                n: items.filter(
                                                    (i) => i.kind === k.id,
                                                ).length,
                                            })),
                                        ].map((f) => (
                                            <button
                                                key={f.id}
                                                type="button"
                                                aria-pressed={filter === f.id}
                                                onClick={() => setFilter(f.id)}
                                                className="group inline-flex min-h-9 items-center gap-1.5 rounded-sm border border-line-strong bg-sheet px-3 text-[13px] font-medium text-ink-2 hover:bg-sunken aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-sheet"
                                            >
                                                {f.label}
                                                <span className="text-ink-3 tabular-nums group-aria-pressed:text-sheet/70">
                                                    {f.n}
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                    <label className="flex h-9 w-full items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5 sm:w-64">
                                        <Search
                                            className="size-4 text-ink-3"
                                            aria-hidden
                                        />
                                        <input
                                            value={query}
                                            onChange={(e) =>
                                                setQuery(e.target.value)
                                            }
                                            aria-label="Buscar en pendientes"
                                            placeholder="Folio, persona o concepto"
                                            className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                                        />
                                    </label>
                                </div>
                            )}

                            {visible.length === 0 ? (
                                <div className="flex flex-col items-center gap-2 px-6 py-16 text-center">
                                    <span className="grid size-10 place-items-center rounded-full bg-done-soft text-done-ink">
                                        <Check className="size-5" aria-hidden />
                                    </span>
                                    <h3 className="t-h3">
                                        {items.length === 0
                                            ? 'Estás al día'
                                            : 'Nada de este tipo por ahora'}
                                    </h3>
                                    <p className="text-ink-3">
                                        Cuando llegue algo, aparece aquí y te
                                        avisamos por correo.
                                    </p>
                                </div>
                            ) : (
                                <>
                                    <div className="hidden overflow-x-auto md:block">
                                        <table className="w-full min-w-[760px] border-collapse">
                                            <thead>
                                                <tr className="bg-sunken text-left">
                                                    {[
                                                        'Folio',
                                                        'Concepto',
                                                        'Qué falta',
                                                        'Región',
                                                    ].map((h) => (
                                                        <th
                                                            key={h}
                                                            scope="col"
                                                            className="t-overline px-3 py-2.5"
                                                        >
                                                            {h}
                                                        </th>
                                                    ))}
                                                    <th
                                                        scope="col"
                                                        className="t-overline px-3 py-2.5 text-right"
                                                    >
                                                        Monto
                                                    </th>
                                                    <th
                                                        scope="col"
                                                        className="t-overline px-3 py-2.5 text-right"
                                                    >
                                                        Espera
                                                    </th>
                                                    <th
                                                        scope="col"
                                                        className="px-3 py-2.5"
                                                    >
                                                        <span className="sr-only">
                                                            Acción
                                                        </span>
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {visible.map((i) => {
                                                    const days = daysWaiting(
                                                        i.waiting_since,
                                                    );
                                                    const href =
                                                        ExpenseRequestController.show.url(
                                                            i.expense_request_id,
                                                        );

                                                    return (
                                                        <tr
                                                            key={`${i.kind}-${i.expense_request_id}`}
                                                            className="h-12 border-t border-line hover:bg-paper"
                                                        >
                                                            <td className="px-3 py-2">
                                                                <Link
                                                                    href={href}
                                                                    className="t-folio whitespace-nowrap text-brand-text hover:underline"
                                                                >
                                                                    {i.folio}
                                                                </Link>
                                                            </td>
                                                            <td className="px-3 py-2">
                                                                <span className="block font-medium">
                                                                    {
                                                                        i.concept_label
                                                                    }
                                                                </span>
                                                                <span className="block text-[13px] text-ink-3">
                                                                    {
                                                                        i.requester_name
                                                                    }
                                                                    {i.is_reimbursement
                                                                        ? ' · reembolso'
                                                                        : ''}
                                                                </span>
                                                            </td>
                                                            <td className="px-3 py-2">
                                                                <Sello
                                                                    kind={
                                                                        i.kind
                                                                    }
                                                                >
                                                                    {
                                                                        byId[
                                                                            i
                                                                                .kind
                                                                        ]
                                                                            .missing
                                                                    }
                                                                </Sello>
                                                                {i.step ? (
                                                                    <span className="mt-0.5 block text-xs text-ink-3">
                                                                        Paso{' '}
                                                                        {i.step}
                                                                    </span>
                                                                ) : null}
                                                            </td>
                                                            <td className="px-3 py-2 text-[13px] text-ink-2">
                                                                {i.region ||
                                                                    '—'}
                                                                {i.budget_after_cents !=
                                                                null ? (
                                                                    <span
                                                                        className={cn(
                                                                            'block text-xs whitespace-nowrap',
                                                                            i.budget_after_cents <
                                                                                0
                                                                                ? 'font-medium text-danger-ink'
                                                                                : 'text-ink-3',
                                                                        )}
                                                                    >
                                                                        {i.budget_after_cents <
                                                                        0
                                                                            ? `Rebasaría por ${formatCentsMx(-i.budget_after_cents)}`
                                                                            : `Quedaría ${formatCentsMx(i.budget_after_cents)}`}
                                                                    </span>
                                                                ) : null}
                                                            </td>
                                                            <td className="px-3 py-2 text-right">
                                                                <Monto
                                                                    cents={
                                                                        i.amount_cents
                                                                    }
                                                                />
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'px-3 py-2 text-right tabular-nums',
                                                                    days >
                                                                        LATE_DAYS
                                                                        ? 'font-semibold text-pending-ink'
                                                                        : 'text-ink-3',
                                                                )}
                                                            >
                                                                {waitLabel(
                                                                    days,
                                                                )}
                                                            </td>
                                                            <td className="px-3 py-2 text-right">
                                                                <Button
                                                                    asChild
                                                                    variant="outline"
                                                                    size="sm"
                                                                >
                                                                    <Link
                                                                        href={
                                                                            href
                                                                        }
                                                                    >
                                                                        {
                                                                            byId[
                                                                                i
                                                                                    .kind
                                                                            ]
                                                                                .action
                                                                        }
                                                                    </Link>
                                                                </Button>
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                            <tfoot>
                                                <tr className="border-t-[3px] border-double border-line-strong font-medium">
                                                    <td
                                                        colSpan={4}
                                                        className="px-3 py-3"
                                                    >
                                                        Total pendiente ·{' '}
                                                        {plural(
                                                            visible.length,
                                                            'solicitud',
                                                            'solicitudes',
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-3 text-right">
                                                        <Monto cents={total} />
                                                    </td>
                                                    <td colSpan={2} />
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>

                                    <ul className="divide-y divide-line md:hidden">
                                        {visible.map((i) => {
                                            const days = daysWaiting(
                                                i.waiting_since,
                                            );

                                            return (
                                                <li
                                                    key={`${i.kind}-${i.expense_request_id}`}
                                                >
                                                    <Link
                                                        href={ExpenseRequestController.show.url(
                                                            i.expense_request_id,
                                                        )}
                                                        className="flex min-h-16 items-center gap-3 px-4 py-3 hover:bg-paper"
                                                    >
                                                        <div className="flex min-w-0 flex-1 flex-col gap-1">
                                                            <div className="flex items-baseline justify-between gap-2">
                                                                <span className="truncate font-medium">
                                                                    {
                                                                        i.concept_label
                                                                    }
                                                                </span>
                                                                <Monto
                                                                    cents={
                                                                        i.amount_cents
                                                                    }
                                                                />
                                                            </div>
                                                            <div className="flex items-center justify-between gap-2 text-[13px]">
                                                                <Sello
                                                                    kind={
                                                                        i.kind
                                                                    }
                                                                >
                                                                    {
                                                                        byId[
                                                                            i
                                                                                .kind
                                                                        ]
                                                                            .missing
                                                                    }
                                                                </Sello>
                                                                <span
                                                                    className={
                                                                        days >
                                                                        LATE_DAYS
                                                                            ? 'font-semibold text-pending-ink'
                                                                            : 'text-ink-3'
                                                                    }
                                                                >
                                                                    <span className="t-folio text-ink-3">
                                                                        {
                                                                            i.folio
                                                                        }
                                                                    </span>{' '}
                                                                    ·{' '}
                                                                    {waitLabel(
                                                                        days,
                                                                    )}
                                                                </span>
                                                            </div>
                                                        </div>
                                                        <ChevronRight
                                                            className="size-4 shrink-0 text-ink-3"
                                                            aria-hidden
                                                        />
                                                    </Link>
                                                </li>
                                            );
                                        })}
                                        <li className="flex justify-between border-t-[3px] border-double border-line-strong px-4 py-3 font-medium">
                                            <span>
                                                Total ·{' '}
                                                {plural(
                                                    visible.length,
                                                    'solicitud',
                                                    'solicitudes',
                                                )}
                                            </span>
                                            <Monto cents={total} />
                                        </li>
                                    </ul>
                                </>
                            )}
                        </section>

                        {inFlight.length > 0 ? (
                            <section
                                aria-labelledby="t-curso"
                                className="overflow-hidden rounded-md border border-line bg-sheet"
                            >
                                <div className="flex items-center justify-between gap-3 border-b border-line px-4 py-3 sm:px-5">
                                    <h2 id="t-curso" className="t-h4">
                                        En curso con otras personas
                                    </h2>
                                    <Link
                                        href={ExpenseRequestController.index.url()}
                                        className="text-sm font-medium text-brand-text hover:underline"
                                    >
                                        Ver todas mis solicitudes
                                    </Link>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[640px] text-sm">
                                        <thead className="bg-sunken text-left">
                                            <tr className="t-overline">
                                                <th className="px-5 py-2.5 font-medium">
                                                    Folio
                                                </th>
                                                <th className="px-5 py-2.5 font-medium">
                                                    Concepto
                                                </th>
                                                <th className="px-5 py-2.5 font-medium">
                                                    Estado
                                                </th>
                                                <th className="px-5 py-2.5 font-medium">
                                                    Quién la tiene
                                                </th>
                                                <th className="px-5 py-2.5 text-right font-medium">
                                                    Monto
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-line">
                                            {inFlight.map((r) => (
                                                <tr
                                                    key={r.expense_request_id}
                                                    className="hover:bg-paper"
                                                >
                                                    <td className="px-5 py-2.5">
                                                        <Link
                                                            href={ExpenseRequestController.show.url(
                                                                r.expense_request_id,
                                                            )}
                                                            className="t-folio whitespace-nowrap text-brand-text hover:underline"
                                                        >
                                                            {r.folio}
                                                        </Link>
                                                    </td>
                                                    <td className="px-5 py-2.5">
                                                        <span className="block font-medium">
                                                            {r.concept_label}
                                                        </span>
                                                        {r.created_at ? (
                                                            <span className="text-[13px] text-ink-3">
                                                                Creada{' '}
                                                                {formatDate(
                                                                    r.created_at,
                                                                )}
                                                            </span>
                                                        ) : null}
                                                    </td>
                                                    <td className="px-5 py-2.5">
                                                        <StatusBadge
                                                            status={r.status}
                                                            size="sm"
                                                        />
                                                    </td>
                                                    <td className="px-5 py-2.5 text-ink-2">
                                                        {r.holder}
                                                    </td>
                                                    <td className="px-5 py-2.5 text-right">
                                                        <Monto
                                                            cents={
                                                                r.amount_cents
                                                            }
                                                        />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                        <tfoot>
                                            <tr className="border-t-[3px] border-double border-line-strong font-medium">
                                                <td className="px-5 py-3">
                                                    Total
                                                </td>
                                                <td
                                                    className="px-5 py-3"
                                                    colSpan={3}
                                                >
                                                    {plural(
                                                        inFlight.length,
                                                        'solicitud en curso',
                                                        'solicitudes en curso',
                                                    )}
                                                </td>
                                                <td className="px-5 py-3 text-right">
                                                    <Monto
                                                        cents={inFlight.reduce(
                                                            (a, r) =>
                                                                a +
                                                                r.amount_cents,
                                                            0,
                                                        )}
                                                    />
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </section>
                        ) : null}
                    </div>

                    <aside className="flex flex-col gap-5 lg:sticky lg:top-6">
                        {budget ? (
                            <section className="overflow-hidden rounded-md border border-line bg-sheet">
                                <h2 className="t-h4 border-b border-line px-5 py-3">
                                    Presupuesto de {budget.label}
                                </h2>
                                <div className="flex flex-col gap-3 px-5 py-4">
                                    <span className="t-overline">
                                        Disponible
                                    </span>
                                    <Monto
                                        cents={budget.available_cents}
                                        className="text-[28px] leading-8 font-semibold"
                                    />
                                    <span className="text-[13px] text-ink-3">
                                        de {formatCentsMx(budget.limit_cents)}{' '}
                                        asignados
                                    </span>
                                    <div className="h-2 overflow-hidden rounded-full bg-sunken">
                                        <div
                                            className="h-full bg-brand"
                                            style={{
                                                width: `${Math.min(100, Math.max(0, ((budget.limit_cents - budget.available_cents) / Math.max(1, budget.limit_cents)) * 100))}%`,
                                            }}
                                        />
                                    </div>
                                    {approveTotal > 0 ? (
                                        <dl className="divide-y divide-line text-sm">
                                            <div className="flex justify-between py-2">
                                                <dt className="text-ink-3">
                                                    Por aprobar, te toca
                                                </dt>
                                                <dd>
                                                    <Monto
                                                        cents={approveTotal}
                                                    />
                                                </dd>
                                            </div>
                                            <div className="flex justify-between py-2">
                                                <dt className="text-ink-3">
                                                    Quedaría si apruebas todo
                                                </dt>
                                                <dd>
                                                    <Monto
                                                        cents={
                                                            budget.available_cents -
                                                            approveTotal
                                                        }
                                                    />
                                                </dd>
                                            </div>
                                        </dl>
                                    ) : null}
                                </div>
                            </section>
                        ) : null}
                        {stats.active > 0 ? (
                            <section className="overflow-hidden rounded-md border border-line bg-sheet">
                                <h2 className="t-h4 border-b border-line px-5 py-3">
                                    Tus gastos en números
                                </h2>
                                <dl className="divide-y divide-line px-5 text-sm">
                                    <div className="flex justify-between py-2.5">
                                        <dt className="text-ink-3">
                                            Solicitudes activas
                                        </dt>
                                        <dd className="font-medium tabular-nums">
                                            {stats.active}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between py-2.5">
                                        <dt className="text-ink-3">
                                            Te tocan a ti
                                        </dt>
                                        <dd className="font-medium tabular-nums">
                                            {items.length}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between py-2.5">
                                        <dt className="text-ink-3">
                                            Monto en curso
                                        </dt>
                                        <dd>
                                            <Monto cents={stats.amount_cents} />
                                        </dd>
                                    </div>
                                </dl>
                            </section>
                        ) : null}
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}
