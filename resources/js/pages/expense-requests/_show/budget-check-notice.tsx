import { TriangleAlert, Wallet } from 'lucide-react';
import { formatCentsMx } from '@/lib/money';

export type BudgetCheck = {
    budget_label: string;
    limit_cents: number;
    available_cents: number;
    requested_cents: number;
    exceeds: boolean;
};

/** Le dice al aprobador cómo queda el presupuesto. Solo informa: no bloquea. */
export function BudgetCheckNotice({ check }: { check: BudgetCheck }) {
    if (check.exceeds) {
        return (
            <div
                role="alert"
                className="flex gap-3 rounded-lg border border-warning bg-warning-bg p-4 text-sm text-warning-fg"
            >
                <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                <div>
                    <p className="font-semibold">
                        Esta solicitud rebasa el presupuesto de{' '}
                        {check.budget_label}
                    </p>
                    <p>
                        Pide {formatCentsMx(check.requested_cents)} y quedan{' '}
                        {formatCentsMx(Math.max(0, check.available_cents))} de{' '}
                        {formatCentsMx(check.limit_cents)}. Puedes aprobarla
                        igual.
                    </p>
                </div>
            </div>
        );
    }

    return (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
            <Wallet className="size-4 shrink-0" />
            Presupuesto de {check.budget_label}: quedan{' '}
            {formatCentsMx(check.available_cents)} de{' '}
            {formatCentsMx(check.limit_cents)}.
        </p>
    );
}
