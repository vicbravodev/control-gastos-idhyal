import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronRight,
    SlidersHorizontal,
    Download,
    FileText,
    Plus,
    ReceiptText,
    Search,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import { Monto } from '@/components/monto';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-picker';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { cn } from '@/lib/utils';

type ListItem = {
    id: number;
    folio: string | null;
    status: string;
    requested_amount_cents: number;
    concept_label: string;
    created_at: string | null;
    requester_name: string | null;
    is_reimbursement: boolean;
    region: string;
};

type Paginator = {
    data: ListItem[];
    from: number | null;
    to: number | null;
    total: number;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Filters = {
    search: string;
    group: string;
    region: string;
    state: string;
    from: string;
    to: string;
};

type Props = {
    expenseRequests: Paginator;
    totalCents: number;
    filters: Filters;
    groups: { id: string; label: string; count: number }[];
    regions: { id: number; name: string }[];
    states: { id: number; name: string; region_id: number }[];
    supervises: boolean;
};

const plural = (n: number) => (n === 1 ? '1 solicitud' : `${n} solicitudes`);

const control =
    'h-9 rounded-sm border border-line-strong bg-sheet px-2.5 text-sm text-ink outline-none focus-visible:ring-2 focus-visible:ring-focus';

export default function ExpenseRequestsIndex({
    expenseRequests: page,
    totalCents,
    filters,
    groups,
    regions,
    states,
    supervises,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [showFilters, setShowFilters] = useState(false);
    const activeExtra = [
        filters.region,
        filters.state,
        filters.from,
        filters.to,
    ].filter(Boolean).length;
    const first = useRef(true);

    const apply = (next: Partial<Filters>) => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(([, v]) => v !== ''),
        );
        router.get(ExpenseRequestController.index.url(), query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    // La búsqueda se aplica sola al dejar de escribir.
    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const t = setTimeout(() => apply({ search }), 300);

        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const exportQuery = new URLSearchParams(
        Object.entries(filters).filter(([, v]) => v !== ''),
    ).toString();
    const exportHref = `${ExpenseRequestController.export.url()}${exportQuery ? `?${exportQuery}` : ''}`;
    const pageSum = page.data.reduce((a, r) => a + r.requested_amount_cents, 0);
    const filtered =
        filters.search ||
        filters.group ||
        filters.region ||
        filters.state ||
        filters.from ||
        filters.to;

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Solicitudes',
                    href: ExpenseRequestController.index.url(),
                },
            ]}
        >
            <Head title="Solicitudes de gasto" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="t-h1">Solicitudes de gasto</h1>
                        <p className="mt-1 text-ink-3">
                            {supervises
                                ? 'Las que creaste o supervisas, de la más reciente a la más vieja.'
                                : 'Las solicitudes que creaste, de la más reciente a la más vieja.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <Link
                                href={ExpenseRequestController.createReimbursement.url()}
                            >
                                <ReceiptText />
                                Comprobar directo
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link
                                href={ExpenseRequestController.create.url()}
                                prefetch
                            >
                                <Plus />
                                Nueva solicitud
                            </Link>
                        </Button>
                    </div>
                </div>

                <section
                    aria-labelledby="t-lista"
                    className="rounded-md border border-line bg-sheet"
                >
                    <h2 id="t-lista" className="sr-only">
                        Lista de solicitudes
                    </h2>
                    <div className="flex flex-col gap-3 border-b border-line px-4 py-3 sm:px-5">
                        <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
                            <label
                                className={cn(
                                    control,
                                    'flex min-w-0 flex-1 items-center gap-2 sm:w-64 sm:flex-none',
                                )}
                            >
                                <Search
                                    className="size-4 text-ink-3"
                                    aria-hidden
                                />
                                <input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    aria-label="Buscar solicitudes"
                                    placeholder="Folio, persona o concepto"
                                    className="min-w-0 flex-1 bg-transparent outline-none placeholder:text-ink-3"
                                />
                            </label>
                            <Button
                                type="button"
                                variant="outline"
                                className="sm:hidden"
                                aria-expanded={showFilters}
                                onClick={() => setShowFilters((v) => !v)}
                            >
                                <SlidersHorizontal />
                                Filtros
                                {activeExtra > 0 ? (
                                    <span className="text-ink-3 tabular-nums group-aria-pressed:text-sheet/70">
                                        {activeExtra}
                                    </span>
                                ) : null}
                            </Button>
                            <Button
                                variant="outline"
                                className="hidden sm:ml-auto sm:inline-flex"
                                asChild
                            >
                                {/* Descarga normal, no visita de Inertia. */}
                                <a href={exportHref}>
                                    <Download />
                                    Exportar a Excel
                                </a>
                            </Button>
                            <div
                                className={cn(
                                    'w-full flex-col gap-3 sm:flex sm:flex-row sm:flex-wrap sm:items-center sm:gap-x-5',
                                    showFilters ? 'flex' : 'hidden',
                                )}
                            >
                                {regions.length > 0 ? (
                                    <FilterSelect
                                        id="f-region"
                                        label="Región"
                                        value={filters.region}
                                        all="Todas"
                                        options={regions}
                                        onChange={(v) =>
                                            apply({
                                                region: v,
                                                // Un estado de otra región ya no aplica.
                                                state:
                                                    v &&
                                                    states.find(
                                                        (s) =>
                                                            String(s.id) ===
                                                            filters.state,
                                                    )?.region_id !== Number(v)
                                                        ? ''
                                                        : filters.state,
                                            })
                                        }
                                    />
                                ) : null}
                                {states.length > 0 ? (
                                    <FilterSelect
                                        id="f-estado"
                                        label="Estado de la república"
                                        value={filters.state}
                                        all="Todos"
                                        options={
                                            filters.region
                                                ? states.filter(
                                                      (s) =>
                                                          s.region_id ===
                                                          Number(
                                                              filters.region,
                                                          ),
                                                  )
                                                : states
                                        }
                                        onChange={(v) => apply({ state: v })}
                                    />
                                ) : null}
                                <div className="flex items-center gap-2">
                                    <label
                                        htmlFor="f-del"
                                        className="w-14 shrink-0 text-xs text-ink-3 sm:w-auto"
                                    >
                                        Creada
                                    </label>
                                    <DatePicker
                                        id="f-del"
                                        value={filters.from}
                                        max={filters.to || undefined}
                                        onChange={(v) => apply({ from: v })}
                                        clearable
                                        placeholder="Desde"
                                        className="h-9 min-w-0 flex-1 sm:w-[170px] sm:flex-none"
                                    />
                                    <label
                                        htmlFor="f-al"
                                        className="text-xs text-ink-3"
                                    >
                                        a
                                    </label>
                                    <DatePicker
                                        id="f-al"
                                        value={filters.to}
                                        min={filters.from || undefined}
                                        onChange={(v) => apply({ to: v })}
                                        clearable
                                        placeholder="Hasta"
                                        className="h-9 min-w-0 flex-1 sm:w-[170px] sm:flex-none"
                                    />
                                </div>
                                <Button
                                    variant="outline"
                                    className="sm:hidden"
                                    asChild
                                >
                                    <a href={exportHref}>
                                        <Download />
                                        Exportar a Excel
                                    </a>
                                </Button>
                            </div>
                        </div>
                        <div
                            role="group"
                            aria-label="Filtrar por estado"
                            className="flex gap-1.5 overflow-x-auto pb-0.5 sm:flex-wrap"
                        >
                            {groups.map((g) => (
                                <button
                                    key={g.id || 'todas'}
                                    type="button"
                                    aria-pressed={filters.group === g.id}
                                    onClick={() => apply({ group: g.id })}
                                    className="group inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-sm border border-line-strong bg-sheet px-3 text-[13px] font-medium text-ink-2 hover:bg-sunken aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-sheet"
                                >
                                    {g.label}
                                    <span className="text-ink-3 tabular-nums group-aria-pressed:text-sheet/70">
                                        {g.count}
                                    </span>
                                </button>
                            ))}
                        </div>
                    </div>

                    {page.total === 0 ? (
                        <div className="flex flex-col items-center gap-2 px-6 py-16 text-center">
                            <span className="grid size-10 place-items-center rounded-full bg-sunken text-ink-3">
                                <FileText className="size-5" aria-hidden />
                            </span>
                            <h3 className="t-h3">
                                {filtered
                                    ? 'Ninguna solicitud con estos filtros'
                                    : 'Todavía no hay solicitudes'}
                            </h3>
                            <p className="text-ink-3">
                                {filtered
                                    ? 'Prueba con otro estado u otras fechas, o quita los filtros para ver todo.'
                                    : 'Crea una para empezar el flujo de aprobación.'}
                            </p>
                            {filtered ? (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        setSearch('');
                                        router.get(
                                            ExpenseRequestController.index.url(),
                                        );
                                    }}
                                >
                                    Quitar filtros
                                </Button>
                            ) : null}
                        </div>
                    ) : (
                        <>
                            <table className="hidden w-full border-collapse md:table">
                                <thead>
                                    <tr className="bg-sunken text-left">
                                        {[
                                            'Folio',
                                            'Concepto y solicitante',
                                            'Región',
                                            'Creada',
                                            'Estado',
                                        ].map((h) => (
                                            <th
                                                key={h}
                                                scope="col"
                                                className="t-overline px-5 py-2.5"
                                            >
                                                {h}
                                            </th>
                                        ))}
                                        <th
                                            scope="col"
                                            className="t-overline px-5 py-2.5 text-right"
                                        >
                                            Monto
                                        </th>
                                        <th scope="col" className="px-3 py-2.5">
                                            <span className="sr-only">
                                                Abrir
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {page.data.map((r) => {
                                        const href =
                                            ExpenseRequestController.show.url(
                                                r.id,
                                            );
                                        const folio = r.folio ?? `#${r.id}`;

                                        return (
                                            <tr
                                                key={r.id}
                                                className="h-12 border-t border-line hover:bg-paper"
                                            >
                                                <td className="px-5 py-2">
                                                    <Link
                                                        href={href}
                                                        className="t-folio text-brand-text hover:underline"
                                                    >
                                                        {folio}
                                                    </Link>
                                                </td>
                                                <td className="px-5 py-2">
                                                    <span className="block font-medium">
                                                        {r.concept_label}
                                                    </span>
                                                    <span className="block text-[13px] text-ink-3">
                                                        {r.requester_name}
                                                        {r.is_reimbursement
                                                            ? ' · reembolso'
                                                            : ''}
                                                    </span>
                                                </td>
                                                <td className="px-5 py-2 text-ink-2">
                                                    {r.region || '—'}
                                                </td>
                                                <td className="px-5 py-2 text-ink-2 tabular-nums">
                                                    {formatDate(r.created_at)}
                                                </td>
                                                <td className="px-5 py-2">
                                                    <StatusBadge
                                                        status={r.status}
                                                    />
                                                </td>
                                                <td className="px-5 py-2 text-right">
                                                    <Monto
                                                        cents={
                                                            r.requested_amount_cents
                                                        }
                                                    />
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    <Link
                                                        href={href}
                                                        aria-label={`Abrir ${folio}`}
                                                        className="inline-flex size-8 items-center justify-center rounded-sm text-ink-3 hover:bg-sunken hover:text-ink"
                                                    >
                                                        <ChevronRight className="size-4" />
                                                    </Link>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                                <tfoot>
                                    <tr className="border-t-[3px] border-double border-line-strong font-medium">
                                        <td className="px-5 py-3">Suma</td>
                                        <td
                                            colSpan={4}
                                            className="px-5 py-3 text-ink-3"
                                        >
                                            {plural(page.data.length)} en esta
                                            página
                                        </td>
                                        <td className="px-5 py-3 text-right">
                                            <Monto cents={pageSum} />
                                        </td>
                                        <td />
                                    </tr>
                                </tfoot>
                            </table>

                            <ul className="divide-y divide-line md:hidden">
                                {page.data.map((r) => (
                                    <li key={r.id}>
                                        <Link
                                            href={ExpenseRequestController.show.url(
                                                r.id,
                                            )}
                                            className="flex min-h-16 flex-col gap-1 px-4 py-3 hover:bg-paper"
                                        >
                                            <span className="flex items-center justify-between gap-2">
                                                <StatusBadge
                                                    status={r.status}
                                                />
                                                <span className="text-xs text-ink-3 tabular-nums">
                                                    {formatDate(r.created_at)}
                                                </span>
                                            </span>
                                            <span className="flex items-baseline justify-between gap-2">
                                                <span className="truncate font-medium">
                                                    {r.concept_label}
                                                </span>
                                                <Monto
                                                    cents={
                                                        r.requested_amount_cents
                                                    }
                                                />
                                            </span>
                                            <span className="truncate text-[13px] text-ink-3">
                                                <span className="t-folio text-xs">
                                                    {r.folio ?? `#${r.id}`}
                                                </span>
                                                {r.requester_name
                                                    ? ` · ${r.requester_name}`
                                                    : ''}
                                                {r.is_reimbursement
                                                    ? ' · reembolso'
                                                    : ''}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>

                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3 text-[13px] text-ink-3 sm:px-5">
                                <span>
                                    Mostrando{' '}
                                    <b className="font-medium text-ink tabular-nums">
                                        {page.from}–{page.to}
                                    </b>{' '}
                                    de {plural(page.total)} · suma de todo el
                                    filtro{' '}
                                    <Monto
                                        cents={totalCents}
                                        className="text-ink"
                                    />
                                </span>
                                {page.last_page > 1 ? (
                                    <div className="flex items-center gap-2">
                                        <Pager href={page.prev_page_url}>
                                            Anterior
                                        </Pager>
                                        <span className="tabular-nums">
                                            Página {page.current_page} de{' '}
                                            {page.last_page}
                                        </span>
                                        <Pager href={page.next_page_url}>
                                            Siguiente
                                        </Pager>
                                    </div>
                                ) : null}
                            </div>
                        </>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}

function Pager({ href, children }: { href: string | null; children: string }) {
    return href ? (
        <Button variant="outline" size="sm" asChild>
            <Link href={href} preserveScroll>
                {children}
            </Link>
        </Button>
    ) : (
        <Button variant="outline" size="sm" disabled>
            {children}
        </Button>
    );
}

function FilterSelect({
    id,
    label,
    value,
    all,
    options,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    all: string;
    options: { id: number; name: string }[];
    onChange: (v: string) => void;
}) {
    return (
        <div className="flex items-center gap-2">
            <label
                htmlFor={id}
                className="w-14 shrink-0 text-xs text-ink-3 sm:w-auto"
            >
                {label}
            </label>
            <Select
                value={value || 'all'}
                onValueChange={(v) => onChange(v === 'all' ? '' : v)}
            >
                <SelectTrigger id={id} className="h-9 flex-1 sm:w-[170px]">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">{all}</SelectItem>
                    {options.map((o) => (
                        <SelectItem key={o.id} value={String(o.id)}>
                            {o.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}
