import { ArrowRight, Check, FileText } from 'lucide-react';
import { Fragment } from 'react';
import { formatCentsMx } from '@/lib/money';
import { cn } from '@/lib/utils';

export type ChainGroup = {
    mode: 'single' | 'any' | 'all';
    steps: {
        order: number;
        label: string;
        kind: string;
        min_amount_cents: number | null;
    }[];
};

function Arrow() {
    return (
        <ArrowRight
            className="size-5 shrink-0 self-center text-line-strong"
            aria-hidden
        />
    );
}

function Ends({
    icon,
    title,
    detail,
}: {
    icon: 'start' | 'end';
    title: string;
    detail: string;
}) {
    const Icon = icon === 'start' ? FileText : Check;

    return (
        <div className="flex shrink-0 items-start gap-2.5 self-center rounded-sm border border-line bg-sunken px-3.5 py-2.5">
            <Icon className="mt-0.5 size-4 text-ink-3" aria-hidden />
            <span>
                <span className="block font-medium">{title}</span>
                <span className="block text-[13px] text-ink-3">{detail}</span>
            </span>
        </div>
    );
}

function Step({ step }: { step: ChainGroup['steps'][number] }) {
    return (
        <div className="flex min-w-44 items-start gap-2.5 rounded-sm border border-line-strong bg-sheet px-3.5 py-2.5">
            <span className="grid size-6 shrink-0 place-items-center rounded-full bg-brand text-xs font-semibold text-white tabular-nums">
                {step.order}
            </span>
            <span>
                <span className="block font-medium">{step.label}</span>
                <span className="block text-[13px] text-ink-3">
                    {step.kind}
                    {step.min_amount_cents !== null
                        ? ` · si pasa de ${formatCentsMx(step.min_amount_cents)}`
                        : ''}
                </span>
            </span>
        </div>
    );
}

/** La cadena de firmas dibujada: enviada → pasos → aprobada. Varios pasos juntos van en un recuadro. */
export function ChainDiagram({ chain }: { chain: ChainGroup[] }) {
    return (
        <div className="flex flex-wrap items-center gap-x-3 gap-y-4">
            <Ends
                icon="start"
                title="Solicitud enviada"
                detail="La persona envía su gasto"
            />
            {chain.map((g) => (
                <Fragment key={g.steps[0].order}>
                    <Arrow />
                    {g.mode === 'single' ? (
                        <Step step={g.steps[0]} />
                    ) : (
                        <div
                            className={cn(
                                'flex flex-col gap-2 rounded-sm border border-dashed p-2',
                                'border-brand/60 bg-brand-soft/60',
                            )}
                        >
                            <span className="px-1 text-[13px] font-medium text-brand-text">
                                {g.mode === 'any'
                                    ? 'Basta con uno'
                                    : 'Todos firman'}
                            </span>
                            {g.steps.map((s) => (
                                <Step key={s.order} step={s} />
                            ))}
                        </div>
                    )}
                </Fragment>
            ))}
            <Arrow />
            <Ends icon="end" title="Aprobada" detail="Pasa a Por pagar" />
        </div>
    );
}

export function chainStepsLabel(chain: ChainGroup[]): string {
    const total = chain.reduce((n, g) => n + g.steps.length, 0);
    const kinds = [
        chain.some((g) => g.mode === 'single') && 'en orden',
        chain.some((g) => g.mode === 'any') && 'donde basta uno',
        chain.some((g) => g.mode === 'all') && 'donde firman todos',
    ].filter(Boolean);

    return `${total} · ${kinds.join(', ')}`;
}
