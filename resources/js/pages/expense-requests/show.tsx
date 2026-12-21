import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, EllipsisVertical, Pencil, XCircle } from 'lucide-react';
import { useState } from 'react';

import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import { ApprovalTimeline, DetailRow } from '@/components/idhyal';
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
                                <DetailRow label="Concepto">
                                    {expenseRequest.concept_label}
                                </DetailRow>
                                {expenseRequest.concept_description ? (
                                    <DetailRow label="Justificación">
                                        <span className="whitespace-pre-wrap">
                                            {expenseRequest.concept_description}
                                        </span>
                                    </DetailRow>
                                ) : null}
                                <DetailRow label="Solicitante">
                                    {expenseRequest.user.name}
                                </DetailRow>
                                <DetailRow label="Región">
                                    {expenseRequest.region}
                                </DetailRow>
                                <DetailRow label="Forma de entrega">
                                    {deliveryLabel}
                                </DetailRow>
                                <DetailRow label="Monto solicitado">
                                    <Monto
                                        cents={
                                            expenseRequest.requested_amount_cents
                                        }
                                    />
                                </DetailRow>
                                {expenseRequest.approved_amount_cents !==
                                null ? (
                                    <DetailRow label="Monto aprobado">
                                        <Monto
                                            cents={
                                                expenseRequest.approved_amount_cents
                                            }
                                        />
                                    </DetailRow>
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

                        {expenseRequest.document_timeline.length > 0 && (
                            <section className="rounded-md border border-line bg-sheet px-5 py-3">
                                <DocumentTimelineCard
                                    timeline={expenseRequest.document_timeline}
                                />
                            </section>
                        )}
                    </aside>
                </div>
            </div>
        </AppLayout>
    );
}

function BalanceCard({ balance }: { balance: BalanceSummary }) {
    const remainingNegative = balance.remaining_cents < 0;

    return (
        <section className="overflow-hidden rounded-md border border-line bg-sheet">
            <header className="flex items-center border-b border-line px-5 py-3">
                <h2 className="t-h4">Balance comprobado</h2>
            </header>
            <div className="px-5 py-3">
                <div className="flex items-baseline justify-between gap-4 py-1">
                    <span className="text-sm text-muted-foreground">
                        Aprobado
                    </span>
                    <span className="t-num text-sm font-medium">
                        {formatCentsMx(balance.approved_cents)}
                    </span>
                </div>
                <div className="flex items-baseline justify-between gap-4 py-1">
                    <span className="text-sm text-muted-foreground">
                        Comprobado
                    </span>
                    <span className="t-num text-sm font-medium">
                        {formatCentsMx(balance.reported_cents)}
                    </span>
                </div>
                <div className="flex items-baseline justify-between gap-4 py-1">
                    <span className="text-sm text-muted-foreground">
                        Restante
                    </span>
                    <span
                        className={`t-num text-sm font-semibold ${remainingNegative ? 'text-destructive' : ''}`}
                    >
                        {formatCentsMx(balance.remaining_cents)}
                    </span>
                </div>
                {balance.over_cap ? (
                    <Alert className="mt-3 border-warning/50 bg-warning-bg text-warning-fg">
                        <AlertTitle>Excediste el monto aprobado</AlertTitle>
                        <AlertDescription>
                            {balance.over_cap_within_tolerance
                                ? 'El exceso está dentro de la tolerancia: contabilidad lo revisa sin otra aprobación.'
                                : 'El exceso necesita otra aprobación.'}
                        </AlertDescription>
                    </Alert>
                ) : null}
                {balance.over_cap_pending_extra_approval ? (
                    <Alert className="mt-3 border-warning/50 bg-warning-bg text-warning-fg">
                        <AlertTitle>Aprobación extra requerida</AlertTitle>
                        <AlertDescription>
                            Hay pasos de aprobación pendientes por el exceso de
                            presupuesto.
                        </AlertDescription>
                    </Alert>
                ) : null}
            </div>
        </section>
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
