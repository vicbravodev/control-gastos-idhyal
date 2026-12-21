import ExpenseRequestApprovalController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestApprovalController';
import ActiveApprovalCard from '@/components/active-approval-card';
import type { ApprovalRow } from '@/types';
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
};

export default function ActionRequiredCard({
    expenseRequest,
    canRecordPayment,
    canSubmitExpenseReport,
    canRecordSettlementLiquidation,
    canCloseSettlement,
    canDownloadSettlementLiquidationReceipt,
    activeApproval,
}: Props) {
    const remainingCents = expenseRequest.balance?.remaining_cents ?? null;
    const defaultReportedCents =
        remainingCents != null && remainingCents > 0
            ? remainingCents
            : (expenseRequest.approved_amount_cents ??
              expenseRequest.requested_amount_cents);

    if (activeApproval) {
        return (
            <Section label="Te toca aprobar">
                <ActiveApprovalCard
                    approval={activeApproval}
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

    if (canRecordPayment) {
        return (
            <Section label="Te toca pagar">
                <RecordPaymentCard
                    expenseRequestId={expenseRequest.id}
                    defaultAmountCents={
                        expenseRequest.approved_amount_cents ?? 0
                    }
                />
            </Section>
        );
    }

    if (canSubmitExpenseReport) {
        return (
            <Section label="Te toca comprobar">
                <ExpenseReportSubmitCard
                    expenseRequestId={expenseRequest.id}
                    defaultReportedCents={defaultReportedCents}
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
            <Section label="Te toca cuadrar el saldo">
                <SettlementCard
                    expenseRequestId={expenseRequest.id}
                    settlement={expenseRequest.settlement as SettlementSummary}
                    canRecordLiquidation={canRecordSettlementLiquidation}
                    canClose={canCloseSettlement}
                    canDownloadLiquidationReceipt={
                        canDownloadSettlementLiquidationReceipt
                    }
                />
            </Section>
        );
    }

    return null;
}

function Section({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <section
            aria-label={label}
            className="overflow-hidden rounded-md border border-pending-solid/60 bg-sheet"
        >
            <div className="flex items-center gap-3 border-b border-line bg-pending-soft px-5 py-2.5">
                <span className="relative inline-flex items-center gap-1.5 text-[13px] font-semibold text-pending-ink before:size-1.5 before:rounded-full before:bg-current">
                    {label}
                </span>
            </div>
            <div className="p-5">{children}</div>
        </section>
    );
}
