import { cn } from '@/lib/utils';

type StatusVariant =
    | 'info'
    | 'success'
    | 'warning'
    | 'danger'
    | 'muted'
    | 'brand'
    | 'gold';

type StatusSize = 'sm' | 'md' | 'lg';

type StatusEntry = {
    label: string;
    variant: StatusVariant;
};

const STATUS_CONFIG: Record<string, StatusEntry> = {
    // --- Lifecycle (ExpenseRequestStatus / VacationRequestStatus) ---
    draft: { label: 'Borrador', variant: 'muted' },
    submitted: { label: 'Enviada', variant: 'info' },
    approval_in_progress: {
        label: 'En aprobación',
        variant: 'info',
    },
    approved: { label: 'Aprobada', variant: 'success' },
    pending_payment: {
        label: 'Por pagar',
        variant: 'warning',
    },
    paid: { label: 'Pagada', variant: 'success' },
    awaiting_expense_report: {
        label: 'Por comprobar',
        variant: 'info',
    },
    expense_report_in_review: {
        label: 'En revisión',
        variant: 'warning',
    },
    expense_report_approved: {
        label: 'Comprobada',
        variant: 'success',
    },
    expense_report_rejected: {
        label: 'Comprobación rechazada',
        variant: 'danger',
    },
    accounting_review: {
        label: 'Revisión contable',
        variant: 'info',
    },
    settlement_pending: {
        label: 'Por cuadrar',
        variant: 'warning',
    },
    closed: { label: 'Cerrada', variant: 'muted' },
    rejected: { label: 'Rechazada', variant: 'danger' },
    cancelled: { label: 'Cancelada', variant: 'muted' },
    expired: { label: 'Vencida', variant: 'danger' },
    completed: { label: 'Completada', variant: 'success' },

    // --- ApprovalInstanceStatus ---
    pending: { label: 'Pendiente', variant: 'warning' },
    skipped: { label: 'Omitido', variant: 'muted' },

    // --- ExpenseReportStatus ---
    expense_report_draft: {
        label: 'Comprobación borrador',
        variant: 'muted',
    },
    expense_report_submitted: {
        label: 'Comprobación enviada',
        variant: 'info',
    },

    // --- SettlementStatus ---
    calculated: { label: 'Calculado', variant: 'info' },
    pending_user_return: {
        label: 'Pendiente: devolución',
        variant: 'warning',
    },
    pending_company_payment: {
        label: 'Pendiente: pago complementario',
        variant: 'warning',
    },
    settled: { label: 'Liquidado', variant: 'success' },

    // --- Fallback used when status comes through as an in-flight loader value ---
    in_progress: { label: 'En curso', variant: 'info' },
};

// Sellos del design system: cuadrados, con punto, en tono suave.
const VARIANT_CLASSES: Record<StatusVariant, string> = {
    info: 'bg-review-soft text-review-ink',
    success: 'bg-done-soft text-done-ink',
    warning: 'bg-pending-soft text-pending-ink',
    danger: 'bg-danger-soft text-danger-ink',
    muted: 'bg-neutral-soft text-neutral-ink',
    brand: 'bg-brand-soft text-brand-text',
    gold: 'bg-pending-soft text-pending-ink',
};

const SIZE_CLASSES: Record<StatusSize, string> = {
    sm: 'h-5 px-1.5 text-[11px]',
    md: 'h-[22px] px-2 text-xs',
    lg: 'h-6 px-2.5 text-[13px]',
};

export function StatusBadge({
    status,
    size = 'md',
    className,
}: {
    status: string;
    size?: StatusSize;
    className?: string;
}) {
    const config = STATUS_CONFIG[status];

    return (
        <span
            data-status={status}
            className={cn(
                'inline-flex items-center gap-1.5 rounded-xs leading-none font-medium whitespace-nowrap before:size-1.5 before:shrink-0 before:rounded-full before:bg-current',
                VARIANT_CLASSES[config?.variant ?? 'muted'],
                SIZE_CLASSES[size],
                className,
            )}
        >
            {config?.label ?? status}
        </span>
    );
}

export function getStatusLabel(status: string): string {
    return STATUS_CONFIG[status]?.label ?? status;
}

export function getStatusVariant(status: string): StatusVariant {
    return STATUS_CONFIG[status]?.variant ?? 'muted';
}
