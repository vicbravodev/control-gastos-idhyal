import { Monto } from '@/components/monto';
import { cn } from '@/lib/utils';

export type Cifra = {
    label: string;
    cents?: number;
    text?: string;
    tone?: 'pending' | 'danger' | 'done';
};

const tones = {
    pending: 'bg-pending-soft text-pending-ink',
    danger: 'bg-danger-soft text-danger-ink',
    done: 'bg-done-soft text-done-ink',
};

/** Franja de cifras de una decisión: etiqueta chica arriba, monto grande abajo. */
export function Cifras({ items }: { items: Cifra[] }) {
    return (
        <dl
            className={cn(
                'grid grid-cols-2 gap-px overflow-hidden rounded-md border border-line bg-line',
                items.length >= 4 ? 'lg:grid-cols-4' : 'sm:grid-cols-3',
            )}
        >
            {items.map((c) => (
                <div
                    key={c.label}
                    className={cn(
                        'flex min-w-0 flex-col gap-1 bg-sheet px-4 py-3',
                        c.tone && tones[c.tone],
                    )}
                >
                    <dt
                        className={cn(
                            'text-xs',
                            c.tone ? 'text-current' : 'text-ink-3',
                        )}
                    >
                        {c.label}
                    </dt>
                    <dd className="text-xl font-semibold">
                        {c.cents != null ? (
                            <Monto cents={c.cents} className="font-semibold" />
                        ) : (
                            <span className="text-base">{c.text}</span>
                        )}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
