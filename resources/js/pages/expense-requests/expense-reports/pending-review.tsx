import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, FileSearch } from 'lucide-react';

import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import { EmptyState } from '@/components/empty-state';
import { ListFooter, ListTable, PageHeader } from '@/components/idhyal';
import type { ListFooterPaginator } from '@/components/idhyal';
import InputError from '@/components/input-error';
import { StatusBadge } from '@/components/status-badge';
import { TableToolbar } from '@/components/table-toolbar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { formatCentsMx } from '@/lib/money';
import { dashboard } from '@/routes';
import type { BreadcrumbItem } from '@/types';

type ExpenseRequestRow = {
    id: number;
    folio: string | null;
    concept_label: string;
    approved_amount_cents: number | null;
    created_at: string | null;
    user: { id: number; name: string };
};

type Row = {
    id: number;
    reported_amount_cents: number;
    submitted_at: string | null;
    label: string | null;
    expense_request: ExpenseRequestRow;
};

type Paginator = ListFooterPaginator & {
    data: Row[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: dashboard() },
    {
        title: 'Comprobaciones por revisar',
        href: ExpenseReportController.pendingReview.url(),
    },
];

export default function ExpenseReportsPendingReview({
    expenseReports,
    filters,
    overCapTolerancePercent,
    canEditTolerance,
}: {
    expenseReports: Paginator;
    filters: Record<string, string>;
    overCapTolerancePercent: number;
    canEditTolerance: boolean;
}) {
    const isEmpty = expenseReports.data.length === 0;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Comprobaciones por revisar" />
            <div className="flex animate-fade-in flex-col gap-5 p-4 sm:p-6">
                <PageHeader
                    eyebrow="Gastos"
                    title="Comprobaciones por revisar"
                    subtitle="Solicitudes con comprobación enviada pendiente de revisión contable."
                    actions={
                        <Button variant="outline" asChild>
                            <Link href={ExpenseRequestController.index.url()}>
                                Mis solicitudes
                            </Link>
                        </Button>
                    }
                />

                {canEditTolerance && (
                    <ToleranceForm initialPercent={overCapTolerancePercent} />
                )}

                <div className="rounded-xl border border-border bg-card p-3.5">
                    <TableToolbar
                        currentUrl={ExpenseReportController.pendingReview.url()}
                        filters={filters}
                        searchPlaceholder="Buscar por folio o solicitante…"
                    />
                </div>

                {isEmpty ? (
                    <div className="overflow-hidden rounded-xl border border-border bg-card">
                        <EmptyState
                            icon={FileSearch}
                            title="Sin comprobaciones"
                            description="No hay comprobaciones en revisión en este momento."
                        />
                    </div>
                ) : (
                    <ListTable aria-label="Comprobaciones por revisar">
                        <thead>
                            <tr>
                                <th>Folio</th>
                                <th>Solicitante</th>
                                <th>Concepto</th>
                                <th>Enviada</th>
                                <th className="is-num">Monto comprobado</th>
                                <th>Estado</th>
                                <th aria-label="Acciones" />
                            </tr>
                        </thead>
                        <tbody>
                            {expenseReports.data.map((row) => {
                                const request = row.expense_request;

                                return (
                                    <tr key={row.id}>
                                        <td>
                                            <Link
                                                href={`${ExpenseRequestController.show.url(
                                                    request.id,
                                                )}#report-${row.id}`}
                                                className="folio hover:underline"
                                            >
                                                {request.folio ??
                                                    `#${request.id}`}
                                            </Link>
                                            {row.label ? (
                                                <span className="ml-2 text-xs text-muted-foreground">
                                                    {row.label}
                                                </span>
                                            ) : null}
                                        </td>
                                        <td>
                                            <span className="font-medium text-foreground">
                                                {request.user.name}
                                            </span>
                                        </td>
                                        <td className="max-w-[300px]">
                                            <span className="line-clamp-1 text-sm text-muted-foreground">
                                                {request.concept_label}
                                            </span>
                                        </td>
                                        <td className="text-muted-foreground">
                                            <span className="t-num">
                                                {formatDate(
                                                    row.submitted_at ??
                                                        request.created_at,
                                                )}
                                            </span>
                                        </td>
                                        <td className="is-num">
                                            <span className="t-money">
                                                {formatCentsMx(
                                                    row.reported_amount_cents,
                                                )}
                                            </span>
                                        </td>
                                        <td>
                                            <StatusBadge status="expense_report_in_review" />
                                        </td>
                                        <td className="is-num">
                                            <Button
                                                size="sm"
                                                variant="brand-soft"
                                                asChild
                                            >
                                                <Link
                                                    href={`${ExpenseRequestController.show.url(
                                                        request.id,
                                                    )}#report-${row.id}`}
                                                >
                                                    Revisar
                                                    <ArrowRight />
                                                </Link>
                                            </Button>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </ListTable>
                )}

                <ListFooter
                    paginator={expenseReports}
                    label={
                        expenseReports.total === 1
                            ? 'comprobación'
                            : 'comprobaciones'
                    }
                />
            </div>
        </AppLayout>
    );
}

/** Cuánto puede pasarse lo comprobado de lo aprobado sin pedir otra aprobación. */
function ToleranceForm({ initialPercent }: { initialPercent: number }) {
    const form = useForm({ over_cap_tolerance_percent: initialPercent });

    return (
        <form
            className="flex flex-wrap items-end gap-3 rounded-xl border border-border bg-card p-3.5"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(ExpenseReportController.updateTolerance.url(), {
                    preserveScroll: true,
                });
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="over-cap-tolerance">
                    Tolerancia de excedente (%)
                </Label>
                <Input
                    id="over-cap-tolerance"
                    type="number"
                    min={0}
                    max={100}
                    step={0.5}
                    className="w-32"
                    value={form.data.over_cap_tolerance_percent}
                    onChange={(e) =>
                        form.setData(
                            'over_cap_tolerance_percent',
                            Number(e.target.value),
                        )
                    }
                />
                <InputError message={form.errors.over_cap_tolerance_percent} />
            </div>
            <p className="max-w-md flex-1 text-sm text-muted-foreground">
                Si lo comprobado rebasa lo aprobado hasta este porcentaje, lo
                apruebas al revisar. Si lo rebasa más, pasa otra vez por la
                cadena de aprobación.
            </p>
            <Button type="submit" variant="outline" disabled={form.processing}>
                Guardar
            </Button>
        </form>
    );
}
