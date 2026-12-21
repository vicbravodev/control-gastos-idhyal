import { cn } from '@/lib/utils';

/** Activo o Inactivo, para catálogos. */
export function ActivePill({
    active,
    labels = ['Activo', 'Inactivo'],
}: {
    active: boolean;
    labels?: [string, string];
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-xs px-1.5 py-0.5 text-xs',
                active ? 'bg-done-soft text-done-ink' : 'bg-sunken text-ink-3',
            )}
        >
            <span
                className={cn(
                    'size-1.5 rounded-full',
                    active ? 'bg-done-solid' : 'bg-ink-3',
                )}
            />
            {active ? labels[0] : labels[1]}
        </span>
    );
}
