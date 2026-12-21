import ExpenseRequestApprovalController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestApprovalController';
import ActiveApprovalCard from '@/components/active-approval-card';
import { formatDate } from '@/lib/dates';
import { formatCentsMx } from '@/lib/money';
import type { ApprovalRow } from '@/types';
import type { BudgetCheck } from './budget-check-notice';
import ExpenseReportReviewCard from './expense-report-review-card';
import ExpenseReportSubmitCard from './expense-report-submit-card';
import RecordPaymentCard from './record-payment-card';
import SettlementCard from './settlement-card';
import type { Detail, SettlementSummary } from './types';

type Props = {
    expenseRequest: Detail;
    canRecordPayment: boolean;
    canSubmitExpenseReport: boolean;
    canRecordSettlementLiquidation: boolean;
    canCloseSettlement: boolean;
    canDownloadSettlementLiquidationReceipt: boolean;
    activeApproval: ApprovalRow | undefined;
    canReviewExpenseReport: boolean;
    budgetCheck?: BudgetCheck | null;
};

export default function ActionRequiredCard({
    expenseRequest,
    canRecordPayment,
    canSubmitExpenseReport,
    canRecordSettlementLiquidation,
    canCloseSettlement,
    canDownloadSettlementLiquidationReceipt,
    activeApproval,
    canReviewExpenseReport,
    budgetCheck,
}: Props) {
    const remainingCents = expenseRequest.balance?.remaining_cents ?? null;
    const defaultReportedCents =
        remainingCents != null && remainingCents > 0
            ? remainingCents
            : (expenseRequest.approved_amount_cents ??
              expenseRequest.requested_amount_cents);

    if (activeApproval) {
        return (
            <Section
                label="Te toca aprobar"
                context={`Paso ${activeApproval.step_order} de la cadena`}
            >
                <ActiveApprovalCard
                    approval={activeApproval}
                    concept={expenseRequest.concept_label}
                    requestedCents={expenseRequest.requested_amount_cents}
                    budget={budgetCheck}
                    approveAction={ExpenseRequestApprovalController.approve.form.post(
                        {
                            expenseRequest: expenseRequest.id,
                            approval: activeApproval.id,
                        },
                    )}
                    rejectAction={ExpenseRequestApprovalController.reject.form.post(
                        {
                            expenseRequest: expenseRequest.id,
                            approval: activeApproval.id,
                        },
                    )}
                />
            </Section>
        );
    }

    const toReview = canReviewExpenseReport
        ? expenseRequest.expense_reports.filter(
              (r) => r.status === 'accounting_review',
          )
        : [];

    if (toReview.length > 0) {
        const report = toReview[0];
        const n = expenseRequest.expense_reports.indexOf(report) + 1;

        return (
            <Section
                label="Te toca revisar"
                context={[
                    report.label ?? `Comprobación ${n}`,
                    report.submitted_at
                        ? `enviada el ${formatDate(report.submitted_at)}`
                        : null,
                    toReview.length > 1
                        ? `${toReview.length} por revisar`
                        : null,
                ]
                    .filter(Boolean)
                    .join(' · ')}
            >
                <ExpenseReportReviewCard
                    expenseRequestId={expenseRequest.id}
                    expenseReportId={report.id}
                    reportLabel={report.label}
                    reportedAmountCents={report.reported_amount_cents}
                    approvedCents={
                        expenseRequest.approved_amount_cents ??
                        expenseRequest.requested_amount_cents
                    }
                    balance={expenseRequest.balance}
                    missingFiles={
                        !report.has_pdf_and_xml &&
                        report.document_type === 'factura'
                    }
                />
            </Section>
        );
    }

    if (canRecordPayment) {
        return (
            <Section label="Te toca pagar" context="Aprobada, espera su pago">
                <RecordPaymentCard
                    expenseRequestId={expenseRequest.id}
                    defaultAmountCents={
                        expenseRequest.approved_amount_cents ?? 0
                    }
                    requestedCents={expenseRequest.requested_amount_cents}
                    requesterName={expenseRequest.user.name}
                    requestedMethod={expenseRequest.delivery_method}
                />
            </Section>
        );
    }

    if (canSubmitExpenseReport) {
        return (
            <Section
                label="Te toca comprobar"
                context={
                    expenseRequest.payment
                        ? `Te pagaron ${formatCentsMx(expenseRequest.payment.amount_cents)} el ${formatDate(expenseRequest.payment.paid_on)}`
                        : undefined
                }
            >
                <ExpenseReportSubmitCard
                    expenseRequestId={expenseRequest.id}
                    defaultReportedCents={defaultReportedCents}
                    paidCents={
                        expenseRequest.payment?.amount_cents ??
                        expenseRequest.approved_amount_cents ??
                        expenseRequest.requested_amount_cents
                    }
                    canSubmit={canSubmitExpenseReport}
                    reports={expenseRequest.expense_reports}
                />
            </Section>
        );
    }

    if (
        expenseRequest.settlement &&
        (canRecordSettlementLiquidation || canCloseSettlement)
    ) {
        return (
            <Section label="Te toca cuadrar">
                <SettlementCard
                    expenseRequestId={expenseRequest.id}
                    settlement={expenseRequest.settlement as SettlementSummary}
                    canRecordLiquidation={canRecordSettlementLiquidation}
                    canClose={canCloseSettlement}
                    canDownloadLiquidationReceipt={
                        canDownloadSettlementLiquidationReceipt
                    }
                    requesterName={expenseRequest.user.name}
                />
            </Section>
        );
    }

    return null;
}

function Section({
    label,
    context,
    children,
}: {
    label: string;
    context?: string;
    children: React.ReactNode;
}) {
    return (
        <section
            aria-label={label}
            className="overflow-hidden rounded-md border border-pending-solid/60 bg-sheet"
        >
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-line px-5 py-3">
                <span className="inline-flex items-center gap-1.5 rounded-sm bg-pending-soft px-2 py-1 text-[13px] font-semibold text-pending-ink before:size-1.5 before:rounded-full before:bg-current">
                    {label}
                </span>
                {context ? (
                    <span className="text-[13px] text-ink-3">{context}</span>
                ) : null}
            </div>
            <div className="p-5">{children}</div>
        </section>
    );
}
