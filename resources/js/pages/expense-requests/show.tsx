import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    ChevronRight,
    EllipsisVertical,
    Pencil,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import ExpenseRequestDossierController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestDossierController';
import { InfoAlert } from '@/components/idhyal';
import { ApprovalTimeline } from '@/components/idhyal';
import type { ApprovalTimelineStep } from '@/components/idhyal';
import InputError from '@/components/input-error';
import { Monto } from '@/components/monto';
import { StatusBadge } from '@/components/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/dates';
import { formatCentsMx } from '@/lib/money';
import type { ApprovalRow, BreadcrumbItem } from '@/types';
import ActionRequiredCard from './_show/action-required-card';
import type { BudgetCheck } from './_show/budget-check-notice';
import DocumentTimelineCard from './_show/document-timeline-card';
import DocumentsSection from './_show/documents-section';
import ExpenseReportsSection from './_show/expense-reports-section';
import PaymentSummaryCard from './_show/payment-summary-card';
import type { BalanceSummary, Detail } from './_show/types';

const breadcrumbs = (id: number, folio: string | null): BreadcrumbItem[] => [
    { title: 'Solicitudes', href: ExpenseRequestController.index.url() },
    { title: folio ?? `#${id}`, href: ExpenseRequestController.show.url(id) },
];

function buildApprovalSteps(
    detail: Detail,
    activeApprovalId: number | null,
): ApprovalTimelineStep[] {
    const steps: ApprovalTimelineStep[] = [
        {
            actor: detail.user.name,
            role: 'Envió la solicitud',
            status: 'done',
            timestamp: detail.created_at
                ? formatDateTime(detail.created_at)
                : undefined,
        },
    ];

    for (const approval of detail.approvals) {
        const isCurrent = activeApprovalId === approval.id;
        const status =
            approval.status === 'approved'
                ? ('done' as const)
                : approval.status === 'rejected'
                  ? ('rejected' as const)
                  : isCurrent
                    ? ('current' as const)
                    : ('pending' as const);

        const actor = approval.approver.name?.trim()
            ? approval.approver.name
            : approval.approver.type_label;
        const role =
            actor === approval.approver.type_label
                ? undefined
                : approval.approver.type_label;

        let timestamp: string | undefined;

        if (status === 'done' || status === 'rejected') {
            timestamp = approval.acted_at
                ? formatDateTime(approval.acted_at)
                : undefined;
        } else if (status === 'current') {
            timestamp = 'Pendiente · esperando decisión';
        } else {
            timestamp = 'Pendiente';
        }

        steps.push({
            actor,
            role,
            status,
            timestamp,
            note: approval.note ?? undefined,
        });
    }

    // Después de aprobar: pago, comprobación y, si queda diferencia, cuadre.
    if (
        ['rejected', 'cancelled', 'draft', 'submitted'].includes(detail.status)
    ) {
        return steps;
    }

    const st = detail.status;
    const step = (
        done: boolean,
        current: boolean,
    ): ApprovalTimelineStep['status'] =>
        done ? 'done' : current ? 'current' : 'pending';
    const paid = detail.payment !== null;

    steps.push({
        actor: 'Pago',
        status: step(paid, st === 'pending_payment'),
        timestamp: detail.payment
            ? `${formatDate(detail.payment.paid_on)} · ${formatCentsMx(detail.payment.amount_cents)}`
            : st === 'pending_payment'
              ? 'Lo registra contabilidad'
              : 'Pendiente',
    });

    const reportDone = [
        'expense_report_approved',
        'settlement_pending',
        'closed',
    ].includes(st);
    steps.push({
        actor: 'Comprobación del gasto',
        status: step(reportDone, paid && !reportDone),
        timestamp: reportDone
            ? `${formatCentsMx(detail.balance.reported_cents)} comprobados`
            : st === 'expense_report_in_review'
              ? 'La revisa contabilidad'
              : `La sube ${detail.user.name}`,
    });

    if (detail.settlement || st === 'closed') {
        steps.push({
            actor: 'Cuadre y cierre',
            status: step(st === 'closed', st === 'settlement_pending'),
            timestamp:
                st === 'closed'
                    ? 'Cerrada'
                    : 'Pendiente de cuadrar la diferencia',
        });
    }

    return steps;
}

function describeAmount(detail: Detail): {
    primaryCents: number;
    showApproved: boolean;
} {
    if (detail.approved_amount_cents !== null) {
        return {
            primaryCents: detail.approved_amount_cents,
            showApproved: true,
        };
    }

    return { primaryCents: detail.requested_amount_cents, showApproved: false };
}

export default function ExpenseRequestsShow({
    expenseRequest,
    canUpdate,
    canDownloadSubmissionReceipt,
    canDownloadFinalApprovalReceipt,
    canDownloadPaymentReceipt,
    canDownloadPaymentEvidence,
    canDownloadSettlementLiquidationReceipt,
    canDownloadExpenseReportVerificationReceipt,
    canDownloadExpenseReportVerificationPdf,
    canDownloadExpenseReportVerificationXml,
    canRecordPayment,
    canSubmitExpenseReport,
    canReviewExpenseReport,
    canRecordSettlementLiquidation,
    canCloseSettlement,
    canCancel,
    canAddSubmissionAttachments,
    canRebuildWorkflow = false,
    canDownloadDossier = false,
    activeApprovalId,
    budgetCheck = null,
}: {
    expenseRequest: Detail;
    canUpdate: boolean;
    canDownloadSubmissionReceipt: boolean;
    canDownloadFinalApprovalReceipt: boolean;
    canDownloadPaymentReceipt: boolean;
    canDownloadPaymentEvidence: boolean;
    canDownloadSettlementLiquidationReceipt: boolean;
    canDownloadExpenseReportVerificationReceipt: boolean;
    canDownloadExpenseReportVerificationPdf: boolean;
    canDownloadExpenseReportVerificationXml: boolean;
    canRecordPayment: boolean;
    canSubmitExpenseReport: boolean;
    canReviewExpenseReport: boolean;
    canRecordSettlementLiquidation: boolean;
    canCloseSettlement: boolean;
    canCancel: boolean;
    canAddSubmissionAttachments: boolean;
    canRebuildWorkflow?: boolean;
    canDownloadDossier?: boolean;
    activeApprovalId: number | null;
    budgetCheck?: BudgetCheck | null;
}) {
    const { flash } = usePage<{ flash?: { status?: string } }>().props;

    const activeApproval: ApprovalRow | undefined =
        expenseRequest.approvals.find((a) => a.id === activeApprovalId);

    const hasAction =
        !!activeApproval ||
        canRecordPayment ||
        canSubmitExpenseReport ||
        (canReviewExpenseReport &&
            expenseRequest.expense_reports.some(
                (r) => r.status === 'accounting_review',
            )) ||
        canRecordSettlementLiquidation ||
        canCloseSettlement;

    const readOnly =
        expenseRequest.status === 'closed'
            ? 'Cerrada: el gasto quedó comprobado y cuadrado. Es de solo lectura.'
            : expenseRequest.status === 'cancelled'
              ? 'Cancelada: ya no avanza. Es de solo lectura.'
              : expenseRequest.status === 'rejected'
                ? 'Rechazada en la aprobación. La razón está en la cadena. Es de solo lectura.'
                : null;

    const deliveryLabel =
        expenseRequest.delivery_method === 'cash'
            ? 'Efectivo'
            : expenseRequest.delivery_method === 'transfer'
              ? 'Transferencia'
              : expenseRequest.delivery_method;

    const { primaryCents, showApproved } = describeAmount(expenseRequest);
    const approvalSteps = buildApprovalSteps(expenseRequest, activeApprovalId);
    // Las facturas quitadas por el solicitante no se muestran.
    const visibleReports = expenseRequest.expense_reports.filter(
        (r) => r.status !== 'cancelled',
    );

    const downloadButtons = [
        {
            show: canDownloadSubmissionReceipt,
            href: ExpenseRequestController.downloadSubmissionReceipt.url(
                expenseRequest.id,
            ),
            label: 'Acuse envío',
        },
        {
            show: canDownloadFinalApprovalReceipt,
            href: ExpenseRequestController.downloadFinalApprovalReceipt.url(
                expenseRequest.id,
            ),
            label: 'Recibo aprobación',
        },
        {
            show: canDownloadPaymentReceipt,
            href: ExpenseRequestController.downloadPaymentReceipt.url(
                expenseRequest.id,
            ),
            label: 'Recibo pago',
        },
        {
            show: canDownloadSettlementLiquidationReceipt,
            href: ExpenseRequestController.downloadSettlementLiquidationReceipt.url(
                expenseRequest.id,
            ),
            label: 'Recibo liquidación',
        },
        {
            show: canDownloadExpenseReportVerificationReceipt,
            href: ExpenseRequestController.downloadExpenseReportVerificationReceipt.url(
                expenseRequest.id,
            ),
            label: 'Acuse comprobación',
        },
        {
            show:
                canDownloadPaymentEvidence &&
                expenseRequest.payment?.evidence_attachment_id != null,
            href:
                expenseRequest.payment?.evidence_attachment_id != null
                    ? ExpenseRequestController.downloadPaymentEvidence.url({
                          expense_request: expenseRequest.id,
                          attachment:
                              expenseRequest.payment.evidence_attachment_id,
                      })
                    : '#',
            label: 'Evidencia pago',
        },
        {
            show: canDownloadDossier,
            href: ExpenseRequestDossierController.url(expenseRequest.id),
            label: 'Expediente (ZIP)',
        },
    ].filter((b) => b.show);

    return (
        <AppLayout
            breadcrumbs={breadcrumbs(expenseRequest.id, expenseRequest.folio)}
        >
            <Head
                title={
                    expenseRequest.folio
                        ? `Solicitud ${expenseRequest.folio}`
                        : 'Solicitud de gasto'
                }
            />
            <div className="flex flex-col gap-5 p-4 pb-16 sm:p-6">
                {flash?.status && (
                    <Alert className="border-done-soft bg-done-soft text-done-ink">
                        <CheckCircle2 className="size-4" />
                        <AlertTitle>Listo</AlertTitle>
                        <AlertDescription>{flash.status}</AlertDescription>
                    </Alert>
                )}

                <nav
                    aria-label="Migas"
                    className="hidden items-center gap-2 text-sm text-ink-3 lg:flex"
                >
                    <Link
                        href={ExpenseRequestController.index.url()}
                        className="hover:text-ink hover:underline"
                    >
                        Solicitudes
                    </Link>
                    <ChevronRight className="size-3.5" aria-hidden />
                    <span className="text-ink-2">
                        {expenseRequest.folio ?? `#${expenseRequest.id}`}
                    </span>
                </nav>

                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex min-w-0 flex-col gap-2">
                        <div className="flex flex-wrap items-center gap-3">
                            <span className="t-folio text-ink-2">
                                {expenseRequest.folio ??
                                    `#${expenseRequest.id}`}
                            </span>
                            <StatusBadge status={expenseRequest.status} />
                        </div>
                        <h1 className="t-h1">{expenseRequest.concept_label}</h1>
                        <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm text-ink-3">
                            <span>
                                {expenseRequest.user.name} ·{' '}
                                {expenseRequest.region}
                            </span>
                            {expenseRequest.created_at ? (
                                <span>
                                    Creada{' '}
                                    {formatDate(expenseRequest.created_at)}
                                </span>
                            ) : null}
                            <span>
                                Entrega por {deliveryLabel.toLowerCase()}
                            </span>
                        </div>
                    </div>
                    <div className="flex items-start gap-3">
                        <div className="flex flex-col items-end">
                            <span className="t-overline">
                                {showApproved ? 'Aprobado' : 'Solicitado'}
                            </span>
                            <Monto
                                cents={primaryCents}
                                className="text-[28px] leading-9 font-semibold"
                            />
                            {showApproved &&
                            expenseRequest.requested_amount_cents !==
                                primaryCents ? (
                                <span className="text-sm text-ink-3">
                                    solicitado{' '}
                                    {formatCentsMx(
                                        expenseRequest.requested_amount_cents,
                                    )}
                                </span>
                            ) : null}
                        </div>
                        <HeaderActions
                            expenseRequestId={expenseRequest.id}
                            canUpdate={canUpdate}
                            canCancel={canCancel}
                        />
                    </div>
                </header>

                {readOnly ? (
                    <p className="rounded-md border border-dashed border-line-strong bg-sunken px-4 py-3 text-sm text-ink-2">
                        {readOnly}
                    </p>
                ) : null}

                {hasAction && (
                    <ActionRequiredCard
                        expenseRequest={expenseRequest}
                        canRecordPayment={canRecordPayment}
                        canSubmitExpenseReport={canSubmitExpenseReport}
                        canRecordSettlementLiquidation={
                            canRecordSettlementLiquidation
                        }
                        canCloseSettlement={canCloseSettlement}
                        canDownloadSettlementLiquidationReceipt={
                            canDownloadSettlementLiquidationReceipt
                        }
                        activeApproval={activeApproval}
                        canReviewExpenseReport={canReviewExpenseReport}
                        budgetCheck={budgetCheck}
                    />
                )}

                <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="flex min-w-0 flex-col gap-5">
                        {(expenseRequest.travel_warnings ?? []).length > 0 ? (
                            <InfoAlert
                                tone="warning"
                                title="Avisos de viáticos"
                            >
                                <ul className="mt-1 list-disc ps-4">
                                    {expenseRequest.travel_warnings?.map(
                                        (w) => (
                                            <li key={w}>{w}</li>
                                        ),
                                    )}
                                </ul>
                            </InfoAlert>
                        ) : null}
                        {visibleReports.length > 0 && (
                            <ExpenseReportsSection
                                reports={visibleReports}
                                expenseRequestId={expenseRequest.id}
                                canDownloadPdf={
                                    canDownloadExpenseReportVerificationPdf
                                }
                                canDownloadXml={
                                    canDownloadExpenseReportVerificationXml
                                }
                                canReview={canReviewExpenseReport}
                                canRemove={canSubmitExpenseReport}
                            />
                        )}

                        <Hoja title="Datos">
                            <div className="px-5 py-2">
                                <Fila label="Concepto">
                                    {expenseRequest.concept_label}
                                </Fila>
                                {expenseRequest.syndicate ? (
                                    <Fila label="Sindicato">
                                        {expenseRequest.syndicate}
                                    </Fila>
                                ) : null}
                                {expenseRequest.concept_description ? (
                                    <Fila label="Justificación">
                                        <span className="whitespace-pre-wrap">
                                            {expenseRequest.concept_description}
                                        </span>
                                    </Fila>
                                ) : null}
                                {expenseRequest.trip ? (
                                    <Fila label="Viaje">
                                        <span className="block">
                                            {expenseRequest.trip.destination}
                                            {expenseRequest.trip.starts_on
                                                ? ` · ${formatDate(expenseRequest.trip.starts_on)} al ${formatDate(expenseRequest.trip.ends_on)}`
                                                : ''}
                                        </span>
                                        {expenseRequest.trip.purpose ? (
                                            <span className="block text-ink-3">
                                                {expenseRequest.trip.purpose}
                                            </span>
                                        ) : null}
                                    </Fila>
                                ) : null}
                                <Fila label="Solicitante">
                                    {expenseRequest.user.name}
                                </Fila>
                                <Fila label="Región">
                                    {expenseRequest.region}
                                </Fila>
                                <Fila label="Forma de entrega">
                                    {deliveryLabel}
                                </Fila>
                                <Fila label="Monto solicitado">
                                    <Monto
                                        cents={
                                            expenseRequest.requested_amount_cents
                                        }
                                    />
                                </Fila>
                                {expenseRequest.approved_amount_cents !==
                                null ? (
                                    <Fila label="Monto aprobado">
                                        <Monto
                                            cents={
                                                expenseRequest.approved_amount_cents
                                            }
                                        />
                                    </Fila>
                                ) : null}
                            </div>
                        </Hoja>

                        <Hoja title="Documentos">
                            <div className="p-5">
                                <DocumentsSection
                                    expenseRequestId={expenseRequest.id}
                                    attachments={
                                        expenseRequest.submission_attachments
                                    }
                                    canAddAttachments={
                                        canAddSubmissionAttachments
                                    }
                                    downloads={downloadButtons}
                                />
                            </div>
                        </Hoja>
                    </div>

                    <aside className="flex min-w-0 flex-col gap-5">
                        <Hoja title="Cadena de aprobación">
                            <div className="px-5 py-5">
                                <ApprovalTimeline steps={approvalSteps} />
                                {canRebuildWorkflow && (
                                    <RebuildWorkflowAction
                                        expenseRequestId={expenseRequest.id}
                                    />
                                )}
                            </div>
                        </Hoja>

                        <BalanceCard balance={expenseRequest.balance} />

                        {expenseRequest.payment ? (
                            <PaymentSummaryCard
                                expenseRequestId={expenseRequest.id}
                                payment={expenseRequest.payment}
                                canDownloadEvidence={canDownloadPaymentEvidence}
                            />
                        ) : null}

                        <DocumentTimelineCard
                            timeline={expenseRequest.document_timeline}
                        />
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}

function BalanceCard({ balance }: { balance: BalanceSummary }) {
    const over = balance.remaining_cents < 0;
    const rows: [string, number, string?][] = [
        ['Aprobado', balance.approved_cents],
        ['Comprobado', balance.reported_cents],
        over
            ? ['Comprobado de más', -balance.remaining_cents, 'text-danger-ink']
            : ['Falta comprobar', balance.remaining_cents],
    ];

    return (
        <section className="overflow-hidden rounded-md border border-line bg-sheet">
            <header className="flex items-center border-b border-line px-5 py-3">
                <h2 className="t-h4">Balance comprobado</h2>
            </header>
            <div className="px-5 py-2">
                {rows.map(([label, cents, tone]) => (
                    <div
                        key={label}
                        className="flex items-baseline justify-between gap-4 border-b border-line py-2.5 text-sm last:border-b-0"
                    >
                        <span className="text-ink-3">{label}</span>
                        <Monto cents={cents} className={tone} />
                    </div>
                ))}
                {balance.over_cap ? (
                    <p className="my-3 rounded-md border border-pending-solid/40 bg-pending-soft px-3 py-2 text-sm text-pending-ink">
                        {balance.over_cap_pending_extra_approval
                            ? 'Se pasó del monto aprobado: el excedente espera otra aprobación.'
                            : balance.over_cap_within_tolerance
                              ? 'Se pasó del monto aprobado, dentro de la tolerancia: contabilidad lo revisa sin otra aprobación.'
                              : 'Se pasó del monto aprobado: el excedente necesita otra aprobación.'}
                    </p>
                ) : null}
            </div>
        </section>
    );
}

function Fila({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex items-baseline justify-between gap-6 border-b border-line py-2.5 text-sm last:border-b-0">
            <span className="shrink-0 text-ink-3">{label}</span>
            <span className="min-w-0 text-right font-medium">{children}</span>
        </div>
    );
}

function Hoja({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="overflow-hidden rounded-md border border-line bg-sheet">
            <header className="flex items-center border-b border-line px-5 py-3">
                <h2 className="t-h4">{title}</h2>
            </header>
            {children}
        </section>
    );
}

function HeaderActions({
    expenseRequestId,
    canUpdate,
    canCancel,
}: {
    expenseRequestId: number;
    canUpdate: boolean;
    canCancel: boolean;
}) {
    const [cancelConfirm, setCancelConfirm] = useState(false);

    if (!canUpdate && !canCancel) {
        return null;
    }

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="icon" className="size-9">
                        <EllipsisVertical className="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    {canUpdate && (
                        <DropdownMenuItem asChild>
                            <Link
                                href={ExpenseRequestController.edit.url(
                                    expenseRequestId,
                                )}
                            >
                                <Pencil className="mr-2 size-3.5" />
                                Editar solicitud
                            </Link>
                        </DropdownMenuItem>
                    )}
                    {canCancel && (
                        <DropdownMenuItem
                            variant="destructive"
                            onSelect={() => setCancelConfirm(true)}
                        >
                            <XCircle className="mr-2 size-3.5" />
                            Cancelar solicitud
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>

            {canCancel && (
                <CancelDialog
                    open={cancelConfirm}
                    onOpenChange={setCancelConfirm}
                    expenseRequestId={expenseRequestId}
                />
            )}
        </>
    );
}

function RebuildWorkflowAction({
    expenseRequestId,
}: {
    expenseRequestId: number;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({});

    return (
        <>
            <div className="mt-4 border-t border-border pt-4">
                <Button
                    variant="outline"
                    size="sm"
                    className="w-full"
                    onClick={() => setOpen(true)}
                >
                    Rearmar cadena con política vigente
                </Button>
                <p className="mt-2 text-xs text-muted-foreground">
                    Úsalo solo si la cadena quedó desactualizada por un cambio
                    en la política de aprobación.
                </p>
            </div>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogTitle>¿Rearmar la cadena de aprobación?</DialogTitle>
                    <DialogDescription>
                        Se eliminarán los pasos pendientes y aprobados de la
                        cadena inicial, y se generará una nueva cadena usando la
                        política activa actual. Esta acción se registra en el
                        historial de la solicitud.
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="secondary">No, volver</Button>
                        </DialogClose>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={form.processing}
                            onClick={() => {
                                form.post(
                                    `/expense-requests/${expenseRequestId}/approvals/rebuild-workflow`,
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => setOpen(false),
                                    },
                                );
                            }}
                        >
                            {form.processing
                                ? 'Procesando…'
                                : 'Sí, rearmar cadena'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function CancelDialog({
    open,
    onOpenChange,
    expenseRequestId,
}: {
    open: boolean;
    onOpenChange: (v: boolean) => void;
    expenseRequestId: number;
}) {
    const form = useForm({ note: '' });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>¿Cancelar esta solicitud?</DialogTitle>
                <DialogDescription>
                    Escribe un motivo. Esta acción no se puede deshacer.
                </DialogDescription>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(
                            ExpenseRequestController.cancel.url({
                                expenseRequest: expenseRequestId,
                            }),
                            {
                                preserveScroll: true,
                                onSuccess: () => onOpenChange(false),
                            },
                        );
                    }}
                    className="space-y-3"
                >
                    <Textarea
                        rows={3}
                        required
                        placeholder="Motivo de cancelación..."
                        value={form.data.note}
                        onChange={(e) => form.setData('note', e.target.value)}
                    />
                    <InputError message={form.errors.note} />
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="secondary">No, volver</Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={form.processing}
                        >
                            {form.processing ? 'Procesando…' : 'Sí, cancelar'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
