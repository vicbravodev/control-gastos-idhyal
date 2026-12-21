import { Head, Link, router } from '@inertiajs/react';
import { ArrowDownToLine, Search } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import ExpenseAnalyticsController from '@/actions/App/Http/Controllers/Reports/ExpenseAnalyticsController';
import { Monto } from '@/components/monto';
import { PaginationNav } from '@/components/pagination-nav';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { formatCentsMx } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type StatusBreakdown = {
    status: string;
    count: number;
    total_cents: number;
};

type Summary = {
    total_count: number;
    total_requested_cents: number;
    total_approved_cents: number;
    total_paid_cents: number;
    by_status: StatusBreakdown[];
    open_count: number;
    by_region: {
        label: string;
        count: number;
        requested_cents: number;
        paid_cents: number;
    }[];
    by_concept: { label: string; count: number; requested_cents: number }[];
};

/** Tres tramos del ciclo, en el orden en que pasa el dinero. */
const STATUS_GROUPS = [
    {
        id: 'tramite',
        label: 'En trámite',
        bar: 'bg-brand/40',
        statuses: [
            'submitted',
            'approval_in_progress',
            'approved',
            'pending_payment',
        ],
    },
    {
        id: 'pagadas',
        label: 'Pagadas, por comprobar o cuadrar',
        bar: 'bg-pending-solid',
        statuses: [
            'paid',
            'awaiting_expense_report',
            'expense_report_in_review',
            'expense_report_rejected',
            'expense_report_approved',
            'settlement_pending',
        ],
    },
    {
        id: 'terminadas',
        label: 'Terminadas',
        bar: 'bg-brand',
        statuses: ['closed', 'rejected', 'cancelled'],
    },
];

type ListItem = {
    id: number;
    folio: string | null;
    status: string;
    requested_amount_cents: number;
    approved_amount_cents: number | null;
    paid_amount_cents: number;
    concept_label: string;
    concept_description: string | null;
    delivery_method: string;
    user_name: string;
    user_role: string | null;
    region_name: string | null;
    state_name: string | null;
    created_at: string | null;
};

type Paginator = {
    data: ListItem[];
    links: { url: string | null; label: string; active: boolean }[];
    last_page: number;
    current_page: number;
};

type FilterOption = { value: string; label: string };
type StateOption = FilterOption & { region_id: string };

type FilterOptions = {
    statuses: FilterOption[];
    regions: FilterOption[];
    states: StateOption[];
    users: FilterOption[];
    expense_concepts: FilterOption[];
    delivery_methods: FilterOption[];
};

type Filters = {
    search: string;
    status: string;
    region_id: string;
    state_id: string;
    user_id: string;
    expense_concept_id: string;
    delivery_method: string;
    date_from: string;
    date_to: string;
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Reporte de gastos',
        href: ExpenseAnalyticsController.index.url(),
    },
];

const DELIVERY_METHOD_LABELS: Record<string, string> = {
    cash: 'Efectivo',
    transfer: 'Transferencia',
};

const DEBOUNCE_MS = 400;

export default function ReportsIndex({
    summary,
    expenseRequests,
    filters,
    filter_options,
}: {
    summary: Summary;
    expenseRequests: Paginator;
    filters: Filters;
    filter_options?: FilterOptions;
}) {
    const [search, setSearch] = useState(filters.search);
    const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);
    const isFirstRender = useRef(true);

    const filteredStates = useMemo(() => {
        if (!filter_options || !filters.region_id) {
            return filter_options?.states ?? [];
        }

        return filter_options.states.filter(
            (s) => s.region_id === filters.region_id,
        );
    }, [filter_options, filters.region_id]);

    function applyFilter(key: string, value: string | undefined) {
        const params: Record<string, string> = {};
        const allKeys: (keyof Filters)[] = [
            'search',
            'status',
            'region_id',
            'state_id',
            'user_id',
            'expense_concept_id',
            'delivery_method',
            'date_from',
            'date_to',
        ];

        for (const k of allKeys) {
            if (k === key) {
                if (value) {
                    params[k] = value;
                }
            } else if (filters[k]) {
                if (key === 'region_id' && k === 'state_id') {
                    continue;
                }

                params[k] = filters[k];
            }
        }

        router.get(ExpenseAnalyticsController.index.url(), params, {
            preserveState: true,
            replace: true,
            preserveScroll: true,
            only: ['expenseRequests', 'summary', 'filters'],
        });
    }

    useEffect(() => {
        if (isFirstRender.current) {
            isFirstRender.current = false;

            return;
        }

        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        debounceRef.current = setTimeout(() => {
            applyFilter('search', search || undefined);
        }, DEBOUNCE_MS);

        return () => {
            if (debounceRef.current) {
                clearTimeout(debounceRef.current);
            }
        };
    }, [search]); // eslint-disable-line react-hooks/exhaustive-deps

    function clearAllFilters() {
        setSearch('');
        router.get(
            ExpenseAnalyticsController.index.url(),
            {},
            {
                preserveState: true,
                replace: true,
                preserveScroll: true,
            },
        );
    }

    const exportUrl = useMemo(() => {
        const params = new URLSearchParams();
        const allKeys: (keyof Filters)[] = [
            'search',
            'status',
            'region_id',
            'state_id',
            'user_id',
            'expense_concept_id',
            'delivery_method',
            'date_from',
            'date_to',
        ];

        for (const k of allKeys) {
            if (filters[k]) {
                params.set(k, filters[k]);
            }
        }

        const qs = params.toString();

        return (
            ExpenseAnalyticsController.exportPdf.url() + (qs ? `?${qs}` : '')
        );
    }, [filters]);

    const opts = filter_options;
    const statusCount = (st: string) =>
        summary.by_status.find((x) => x.status === st);
    const groups = STATUS_GROUPS.map((g) => ({
        ...g,
        rows: g.statuses
            .map((st) => ({
                count: statusCount(st)?.count ?? 0,
                total_cents: statusCount(st)?.total_cents ?? 0,
                status: st,
            }))
            .filter((r) => r.count > 0),
    })).map((g) => ({
        ...g,
        total: g.rows.reduce((a, r) => a + r.total_cents, 0),
    }));
    const maxStatus = Math.max(
        1,
        ...summary.by_status.map((x) => x.total_cents),
    );
    const maxRegion = Math.max(
        1,
        ...summary.by_region.map((x) => x.requested_cents),
    );
    const maxConcept = Math.max(
        1,
        ...summary.by_concept.map((x) => x.requested_cents),
    );
    const pct = (n: number, d: number) =>
        d > 0 ? Math.round((n / d) * 100) : 0;
    const pageTotals = expenseRequests.data.reduce(
        (a, r) => ({
            req: a.req + r.requested_amount_cents,
            apr: a.apr + (r.approved_amount_cents ?? 0),
            paid: a.paid + r.paid_amount_cents,
        }),
        { req: 0, apr: 0, paid: 0 },
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Reporte de gastos" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <span className="t-overline">Reportes</span>
                        <h1 className="t-h1">Reporte de gastos</h1>
                        <p className="text-ink-3">
                            {filters.date_from || filters.date_to
                                ? `Solicitudes creadas ${filters.date_from ? `del ${formatDate(filters.date_from)}` : ''} ${filters.date_to ? `al ${formatDate(filters.date_to)}` : 'a hoy'}. `
                                : 'Todas las solicitudes. '}
                            Lo que exportas respeta los filtros.
                        </p>
                    </div>
                    <Button asChild>
                        <a href={exportUrl}>
                            <ArrowDownToLine />
                            Exportar PDF
                        </a>
                    </Button>
                </div>

                <section className="rounded-md border border-line bg-sheet">
                    <div className="flex items-center justify-between border-b border-line px-5 py-3">
                        <h2 className="t-h4">Filtros</h2>
                        {hasActiveFilters(filters) ? (
                            <button
                                type="button"
                                onClick={clearAllFilters}
                                className="text-sm font-medium text-brand-text hover:underline"
                            >
                                Limpiar filtros
                            </button>
                        ) : null}
                    </div>
                    <div className="grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-5">
                        <div className="space-y-1.5">
                            <Label htmlFor="r-folio">Folio</Label>
                            <label className="flex h-9 items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5">
                                <Search
                                    className="size-4 text-ink-3"
                                    aria-hidden
                                />
                                <input
                                    id="r-folio"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Buscar folio"
                                    autoComplete="off"
                                    spellCheck={false}
                                    className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                                />
                            </label>
                        </div>
                        <div className="space-y-1.5">
                            <Label>Desde</Label>
                            <DatePicker
                                value={filters.date_from}
                                onChange={(v) =>
                                    applyFilter('date_from', v || undefined)
                                }
                                disableFuture
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label>Hasta</Label>
                            <DatePicker
                                value={filters.date_to}
                                onChange={(v) =>
                                    applyFilter('date_to', v || undefined)
                                }
                                disableFuture
                            />
                        </div>
                        <FilterSelect
                            label="Región"
                            value={filters.region_id}
                            options={opts?.regions ?? []}
                            onChange={(v) => applyFilter('region_id', v)}
                            allLabel="Todas las regiones"
                        />
                        <FilterSelect
                            label="Estado de la república"
                            value={filters.state_id}
                            options={filteredStates}
                            onChange={(v) => applyFilter('state_id', v)}
                            allLabel="Todos los estados"
                        />
                        <FilterSelect
                            label="Estado de la solicitud"
                            value={filters.status}
                            options={opts?.statuses ?? []}
                            onChange={(v) => applyFilter('status', v)}
                            allLabel="Todos los estados"
                        />
                        <FilterSelect
                            label="Persona"
                            value={filters.user_id}
                            options={opts?.users ?? []}
                            onChange={(v) => applyFilter('user_id', v)}
                            allLabel="Todas las personas"
                        />
                        <FilterSelect
                            label="Concepto"
                            value={filters.expense_concept_id}
                            options={opts?.expense_concepts ?? []}
                            onChange={(v) =>
                                applyFilter('expense_concept_id', v)
                            }
                            allLabel="Todos los conceptos"
                        />
                        <FilterSelect
                            label="Forma de entrega"
                            value={filters.delivery_method}
                            options={opts?.delivery_methods ?? []}
                            onChange={(v) => applyFilter('delivery_method', v)}
                            allLabel="Todas"
                        />
                        <p className="self-end text-xs text-ink-3">
                            Al elegir una región, la lista de estados se limita
                            a los de esa región.
                        </p>
                    </div>
                </section>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {[
                        {
                            label: 'Solicitudes',
                            value: (
                                <span className="text-2xl leading-8 font-semibold tabular-nums">
                                    {summary.total_count.toLocaleString(
                                        'es-MX',
                                    )}
                                </span>
                            ),
                            hint: `${summary.open_count} siguen abiertas`,
                        },
                        {
                            label: 'Solicitado',
                            value: (
                                <Monto
                                    cents={summary.total_requested_cents}
                                    className="text-2xl leading-8 font-semibold"
                                />
                            ),
                            hint:
                                summary.total_count > 0
                                    ? `Promedio de ${formatCentsMx(Math.round(summary.total_requested_cents / summary.total_count))} por solicitud`
                                    : '—',
                        },
                        {
                            label: 'Aprobado',
                            value: (
                                <Monto
                                    cents={summary.total_approved_cents}
                                    className="text-2xl leading-8 font-semibold"
                                />
                            ),
                            hint: `${pct(summary.total_approved_cents, summary.total_requested_cents)}% de lo solicitado`,
                        },
                        {
                            label: 'Pagado',
                            value: (
                                <Monto
                                    cents={summary.total_paid_cents}
                                    className="text-2xl leading-8 font-semibold"
                                />
                            ),
                            hint: `${pct(summary.total_paid_cents, summary.total_approved_cents)}% de lo aprobado · faltan ${formatCentsMx(Math.max(0, summary.total_approved_cents - summary.total_paid_cents))} por pagar`,
                        },
                    ].map((c) => (
                        <div
                            key={c.label}
                            className="flex flex-col gap-1 rounded-md border border-line bg-sheet px-5 py-4"
                        >
                            <span className="t-overline">{c.label}</span>
                            {c.value}
                            <span className="text-[13px] text-ink-3">
                                {c.hint}
                            </span>
                        </div>
                    ))}
                </div>

                <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                    <section className="rounded-md border border-line bg-sheet">
                        <div className="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                            <h2 className="t-h4">Por estado de la solicitud</h2>
                            <span className="text-[13px] text-ink-3">
                                Elige un estado para filtrar la tabla
                            </span>
                        </div>
                        <div className="flex flex-col gap-5 p-5">
                            {groups.some((g) => g.total > 0) ? (
                                <div>
                                    <div className="flex h-2.5 gap-0.5 overflow-hidden rounded-xs">
                                        {groups.map((g) =>
                                            g.total > 0 ? (
                                                <div
                                                    key={g.id}
                                                    className={g.bar}
                                                    style={{
                                                        flexGrow: g.total,
                                                    }}
                                                />
                                            ) : null,
                                        )}
                                    </div>
                                    <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-3">
                                        {groups.map((g) => (
                                            <span
                                                key={g.id}
                                                className="inline-flex items-center gap-1.5"
                                            >
                                                <i
                                                    className={cn(
                                                        'size-2 rounded-xs',
                                                        g.bar,
                                                    )}
                                                />
                                                {g.label} ·{' '}
                                                {formatCentsMx(g.total)}
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            ) : null}
                            {groups.map((g) =>
                                g.rows.length > 0 ? (
                                    <div
                                        key={g.id}
                                        className="flex flex-col gap-2"
                                    >
                                        <span className="t-overline">
                                            {g.label}
                                        </span>
                                        {g.rows.map((r) => (
                                            <button
                                                key={r.status}
                                                type="button"
                                                onClick={() =>
                                                    applyFilter(
                                                        'status',
                                                        filters.status ===
                                                            r.status
                                                            ? undefined
                                                            : r.status,
                                                    )
                                                }
                                                aria-pressed={
                                                    filters.status === r.status
                                                }
                                                className="grid grid-cols-[140px_28px_minmax(0,1fr)_110px] items-center gap-3 rounded-xs px-1 py-0.5 text-left text-sm hover:bg-sunken aria-pressed:bg-sunken"
                                            >
                                                <StatusBadge
                                                    status={r.status}
                                                    size="sm"
                                                />
                                                <span className="text-right tabular-nums">
                                                    {r.count}
                                                </span>
                                                <span className="h-1.5 overflow-hidden rounded-xs bg-sunken">
                                                    <span
                                                        className={cn(
                                                            'block h-full',
                                                            g.bar,
                                                        )}
                                                        style={{
                                                            width: `${(r.total_cents / maxStatus) * 100}%`,
                                                        }}
                                                    />
                                                </span>
                                                <Monto
                                                    cents={r.total_cents}
                                                    className="text-right"
                                                />
                                            </button>
                                        ))}
                                    </div>
                                ) : null,
                            )}
                        </div>
                    </section>

                    <div className="flex flex-col gap-5">
                        <section className="rounded-md border border-line bg-sheet">
                            <div className="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                                <h2 className="t-h4">Gasto por región</h2>
                                <span className="flex gap-3 text-xs text-ink-3">
                                    <span className="inline-flex items-center gap-1.5">
                                        <i className="size-2 rounded-xs bg-brand/40" />
                                        Solicitado
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <i className="size-2 rounded-xs bg-brand" />
                                        Pagado
                                    </span>
                                </span>
                            </div>
                            <ul className="divide-y divide-line px-5">
                                {summary.by_region.map((r) => (
                                    <li
                                        key={r.label}
                                        className="grid grid-cols-[minmax(0,140px)_minmax(0,1fr)_auto] items-center gap-4 py-3 text-sm"
                                    >
                                        <span>
                                            <span className="block font-medium">
                                                {r.label}
                                            </span>
                                            <span className="text-[13px] text-ink-3">
                                                {r.count}{' '}
                                                {r.count === 1
                                                    ? 'solicitud'
                                                    : 'solicitudes'}
                                            </span>
                                        </span>
                                        <span className="flex flex-col gap-1">
                                            <span className="h-1.5 rounded-xs bg-sunken">
                                                <span
                                                    className="block h-full rounded-xs bg-brand/40"
                                                    style={{
                                                        width: `${(r.requested_cents / maxRegion) * 100}%`,
                                                    }}
                                                />
                                            </span>
                                            <span className="h-1.5 rounded-xs bg-sunken">
                                                <span
                                                    className="block h-full rounded-xs bg-brand"
                                                    style={{
                                                        width: `${(r.paid_cents / maxRegion) * 100}%`,
                                                    }}
                                                />
                                            </span>
                                        </span>
                                        <span className="text-right">
                                            <Monto
                                                cents={r.requested_cents}
                                                className="block"
                                            />
                                            <span className="text-[13px] text-ink-3">
                                                {formatCentsMx(r.paid_cents)}{' '}
                                                pagado
                                            </span>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                        <section className="rounded-md border border-line bg-sheet">
                            <div className="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                                <h2 className="t-h4">Gasto por concepto</h2>
                                <span className="text-[13px] text-ink-3">
                                    Monto solicitado · % del total
                                </span>
                            </div>
                            <ul className="flex flex-col gap-2 p-5">
                                {summary.by_concept.map((c) => (
                                    <li
                                        key={c.label}
                                        className="grid grid-cols-[minmax(0,1fr)_120px_110px_40px] items-center gap-3 text-sm"
                                    >
                                        <span className="truncate">
                                            {c.label}
                                            <span className="text-ink-3">
                                                {' '}
                                                · {c.count}
                                            </span>
                                        </span>
                                        <span className="h-1.5 rounded-xs bg-sunken">
                                            <span
                                                className="block h-full rounded-xs bg-brand"
                                                style={{
                                                    width: `${(c.requested_cents / maxConcept) * 100}%`,
                                                }}
                                            />
                                        </span>
                                        <Monto
                                            cents={c.requested_cents}
                                            className="text-right"
                                        />
                                        <span className="text-right text-xs text-ink-3 tabular-nums">
                                            {pct(
                                                c.requested_cents,
                                                summary.total_requested_cents,
                                            )}
                                            %
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    </div>
                </div>

                <section className="overflow-hidden rounded-md border border-line bg-sheet">
                    <div className="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                        <h2 className="t-h4">Solicitudes de gasto</h2>
                        <span className="text-[13px] text-ink-3">
                            {summary.total_count}{' '}
                            {summary.total_count === 1
                                ? 'solicitud'
                                : 'solicitudes'}
                        </span>
                    </div>
                    {expenseRequests.data.length === 0 ? (
                        <div className="flex flex-col items-center gap-2 px-6 py-16 text-center">
                            <h3 className="t-h3">Sin resultados</h3>
                            <p className="text-ink-3">
                                No hay solicitudes con estos filtros.
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[1040px] text-sm">
                                <thead className="bg-sunken text-left">
                                    <tr className="t-overline">
                                        <th className="px-5 py-2.5 font-medium">
                                            Folio
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Persona
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Región
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Concepto
                                        </th>
                                        <th className="px-3 py-2.5 font-medium">
                                            Estado
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-medium">
                                            Solicitado
                                        </th>
                                        <th className="px-3 py-2.5 text-right font-medium">
                                            Aprobado
                                        </th>
                                        <th className="px-5 py-2.5 text-right font-medium">
                                            Pagado
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {expenseRequests.data.map((r) => (
                                        <tr
                                            key={r.id}
                                            className="hover:bg-paper"
                                        >
                                            <td className="px-5 py-2.5">
                                                <Link
                                                    href={ExpenseRequestController.show.url(
                                                        r.id,
                                                    )}
                                                    className="t-folio block whitespace-nowrap text-brand-text hover:underline"
                                                >
                                                    {r.folio ?? `#${r.id}`}
                                                </Link>
                                                <span className="text-[13px] text-ink-3">
                                                    {formatDate(r.created_at)}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <span className="block font-medium whitespace-nowrap">
                                                    {r.user_name}
                                                </span>
                                                <span className="text-[13px] text-ink-3">
                                                    {r.user_role ?? ''}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <span className="block whitespace-nowrap">
                                                    {r.region_name ?? '—'}
                                                </span>
                                                <span className="text-[13px] text-ink-3">
                                                    {r.state_name ?? ''}
                                                </span>
                                            </td>
                                            <td className="max-w-[260px] px-3 py-2.5">
                                                <span className="block font-medium">
                                                    {r.concept_label}
                                                </span>
                                                <span className="block truncate text-[13px] text-ink-3">
                                                    {DELIVERY_METHOD_LABELS[
                                                        r.delivery_method
                                                    ] ?? r.delivery_method}
                                                    {r.concept_description
                                                        ? ` · ${r.concept_description}`
                                                        : ''}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <StatusBadge
                                                    status={r.status}
                                                    size="sm"
                                                />
                                            </td>
                                            <td className="px-3 py-2.5 text-right">
                                                <Monto
                                                    cents={
                                                        r.requested_amount_cents
                                                    }
                                                />
                                            </td>
                                            <td className="px-3 py-2.5 text-right">
                                                {r.approved_amount_cents !=
                                                null ? (
                                                    <Monto
                                                        cents={
                                                            r.approved_amount_cents
                                                        }
                                                    />
                                                ) : (
                                                    <span className="text-ink-3">
                                                        —
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-5 py-2.5 text-right">
                                                {r.paid_amount_cents > 0 ? (
                                                    <Monto
                                                        cents={
                                                            r.paid_amount_cents
                                                        }
                                                    />
                                                ) : (
                                                    <span className="text-ink-3">
                                                        —
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot>
                                    <tr className="border-t-[3px] border-double border-line-strong font-medium">
                                        <td className="px-5 py-3">Total</td>
                                        <td className="px-3 py-3" colSpan={4}>
                                            {expenseRequests.data.length}{' '}
                                            {expenseRequests.data.length === 1
                                                ? 'solicitud'
                                                : 'solicitudes'}
                                            {expenseRequests.last_page > 1
                                                ? ' en esta página'
                                                : ''}
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <Monto cents={pageTotals.req} />
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <Monto cents={pageTotals.apr} />
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            <Monto cents={pageTotals.paid} />
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}
                    {expenseRequests.last_page > 1 ? (
                        <div className="border-t border-line px-5 py-3">
                            <PaginationNav
                                links={expenseRequests.links}
                                currentPage={expenseRequests.current_page}
                                lastPage={expenseRequests.last_page}
                            />
                        </div>
                    ) : null}
                </section>
            </div>
        </AppLayout>
    );
}

function FilterSelect({
    label,
    value,
    options,
    onChange,
    allLabel,
}: {
    label: string;
    value: string;
    options: FilterOption[];
    onChange: (v: string | undefined) => void;
    allLabel: string;
}) {
    return (
        <div className="space-y-1.5">
            <Label>{label}</Label>
            <Select
                value={value || '__all__'}
                onValueChange={(v) => onChange(v === '__all__' ? undefined : v)}
            >
                <SelectTrigger>
                    <SelectValue placeholder={label} />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="__all__">{allLabel}</SelectItem>
                    {options.map((opt) => (
                        <SelectItem key={opt.value} value={opt.value}>
                            {opt.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

function hasActiveFilters(filters: Filters): boolean {
    return Object.values(filters).some((v) => v !== '');
}
