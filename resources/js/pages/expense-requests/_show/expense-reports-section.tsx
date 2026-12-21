import { router } from '@inertiajs/react';
import { ChevronRight, FileText, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { formatCentsMx } from '@/lib/money';

import ExpenseReportCfdiCard from './expense-report-cfdi-card';
import ExpenseReportSummaryCard from './expense-report-summary-card';
import type { ExpenseReportSummary } from './types';

const REVIEW_STATUS = 'accounting_review';

function reportAnchorId(reportId: number): string {
    return `report-${reportId}`;
}

function ReportBody({
    report,
    expenseRequestId,
    canDownloadPdf,
    canDownloadXml,
}: {
    report: ExpenseReportSummary;
    expenseRequestId: number;
    canDownloadPdf: boolean;
    canDownloadXml: boolean;
}) {
    return (
        <div className="flex flex-col gap-4">
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 [&>*]:min-w-0">
                <ExpenseReportSummaryCard
                    expenseRequestId={expenseRequestId}
                    report={report}
                    canDownloadPdf={canDownloadPdf}
                    canDownloadXml={canDownloadXml}
                />
                {report.cfdi ? (
                    <ExpenseReportCfdiCard
                        cfdi={report.cfdi}
                        label={report.label}
                    />
                ) : null}
            </div>
        </div>
    );
}

function CollapsibleReport({
    report,
    expenseRequestId,
    canDownloadPdf,
    canDownloadXml,
    canReview,
    canRemove,
    index,
    open,
    onOpenChange,
}: {
    report: ExpenseReportSummary;
    expenseRequestId: number;
    canDownloadPdf: boolean;
    canDownloadXml: boolean;
    canReview: boolean;
    canRemove: boolean;
    index: number;
    open: boolean;
    onOpenChange: (next: boolean) => void;
}) {
    const headerTitle = report.label ?? `Comprobación ${index + 1}`;
    const needsReview = report.status === REVIEW_STATUS;
    const reviewerLine = report.reviewer_name
        ? `Revisada por ${report.reviewer_name}`
        : null;

    return (
        <Collapsible
            id={reportAnchorId(report.id)}
            open={open}
            onOpenChange={onOpenChange}
            className={`scroll-mt-24 overflow-hidden rounded-md border bg-sheet ${
                needsReview && canReview
                    ? 'border-warning/60 ring-1 ring-warning/30'
                    : 'border-border'
            }`}
        >
            <CollapsibleTrigger className="group flex w-full flex-wrap items-center gap-3 px-5 py-3.5 text-left transition-colors hover:bg-[var(--card-soft)]">
                <ChevronRight
                    className={`size-4 shrink-0 text-muted-foreground transition-transform ${open ? 'rotate-90' : ''}`}
                    aria-hidden
                />
                <FileText
                    className="size-4 shrink-0 text-[var(--brand-blue-600)]"
                    aria-hidden
                />
                <div className="flex min-w-0 flex-col">
                    <span className="truncate text-sm font-semibold">
                        {headerTitle}
                    </span>
                    {reviewerLine ? (
                        <span className="truncate text-xs text-muted-foreground">
                            {reviewerLine}
                        </span>
                    ) : null}
                </div>
                <StatusBadge
                    status={
                        report.status === 'submitted'
                            ? 'expense_report_draft'
                            : report.status
                    }
                />
                {needsReview && canReview ? (
                    <span className="rounded-full bg-warning px-2 py-0.5 text-[11px] font-semibold text-warning-foreground">
                        Te toca decidir
                    </span>
                ) : null}
                <span className="t-num ml-auto text-sm font-semibold tabular-nums">
                    {formatCentsMx(report.reported_amount_cents)}
                </span>
            </CollapsibleTrigger>
            <CollapsibleContent className="border-t border-border bg-[var(--card-soft)] p-4">
                <ReportBody
                    report={report}
                    expenseRequestId={expenseRequestId}
                    canDownloadPdf={canDownloadPdf}
                    canDownloadXml={canDownloadXml}
                />
                {canRemove &&
                (report.status === 'submitted' ||
                    report.status === 'rejected') ? (
                    <div className="mt-3 flex justify-end">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                router.delete(
                                    ExpenseReportController.destroy.url({
                                        expenseRequest: expenseRequestId,
                                        expenseReport: report.id,
                                    }),
                                    { preserveScroll: true },
                                )
                            }
                        >
                            <Trash2 />
                            Quitar factura
                        </Button>
                    </div>
                ) : null}
            </CollapsibleContent>
        </Collapsible>
    );
}

function readReportHash(): number | null {
    if (typeof window === 'undefined') {
        return null;
    }

    const match = window.location.hash.match(/^#report-(\d+)$/);

    return match ? Number(match[1]) : null;
}

function computeInitialOpen(
    reports: ExpenseReportSummary[],
    canReview: boolean,
): Set<number> {
    const hashId = readReportHash();

    if (hashId != null && reports.some((r) => r.id === hashId)) {
        return new Set([hashId]);
    }

    if (canReview) {
        const firstInReview = reports.find((r) => r.status === REVIEW_STATUS);

        if (firstInReview) {
            return new Set([firstInReview.id]);
        }
    }

    if (reports.length === 1) {
        return new Set([reports[0].id]);
    }

    return new Set([reports[0].id]);
}

export default function ExpenseReportsSection({
    reports,
    expenseRequestId,
    canDownloadPdf,
    canDownloadXml,
    canReview,
    canRemove,
}: {
    reports: ExpenseReportSummary[];
    expenseRequestId: number;
    canDownloadPdf: boolean;
    canDownloadXml: boolean;
    canReview: boolean;
    canRemove: boolean;
}) {
    const [openIds, setOpenIds] = useState<Set<number>>(() =>
        computeInitialOpen(reports, canReview),
    );

    useEffect(() => {
        const hashId = readReportHash();

        if (hashId == null) {
            return;
        }

        const exists = reports.some((r) => r.id === hashId);

        if (!exists) {
            return;
        }

        // El estado inicial ya abre la comprobación del enlace; aquí solo se desplaza.
        const element = document.getElementById(reportAnchorId(hashId));
        element?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, [reports]);

    if (reports.length === 0) {
        return null;
    }

    const toggleOpen = (reportId: number, next: boolean) => {
        setOpenIds((prev) => {
            const out = new Set(prev);

            if (next) {
                out.add(reportId);
            } else {
                out.delete(reportId);
            }

            return out;
        });
    };

    const headerTitle =
        reports.length === 1
            ? 'Comprobación'
            : `Comprobaciones (${reports.length})`;

    return (
        <section className="flex flex-col gap-3">
            <header className="flex items-center gap-2.5">
                <FileText
                    className="size-4 text-[var(--brand-blue-600)]"
                    aria-hidden
                />
                <h2 className="text-sm font-semibold">{headerTitle}</h2>
            </header>

            <div className="flex flex-col gap-2">
                {reports.map((report, index) => (
                    <CollapsibleReport
                        key={report.id}
                        report={report}
                        expenseRequestId={expenseRequestId}
                        canDownloadPdf={canDownloadPdf}
                        canDownloadXml={canDownloadXml}
                        canReview={canReview}
                        canRemove={canRemove}
                        index={index}
                        open={openIds.has(report.id)}
                        onOpenChange={(next) => toggleOpen(report.id, next)}
                    />
                ))}
            </div>
        </section>
    );
}
