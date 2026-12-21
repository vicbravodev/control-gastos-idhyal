import { cn } from '@/lib/utils';

/** $1,750.00 con los centavos tenues y números tabulares. */
export function Monto({
    cents,
    className,
}: {
    cents: number;
    className?: string;
}) {
    const [whole, frac] = (cents / 100)
        .toLocaleString('es-MX', { style: 'currency', currency: 'MXN' })
        .split('.');

    return (
        <span
            className={cn(
                'font-medium whitespace-nowrap tabular-nums',
                className,
            )}
        >
            {whole}
            <span className="font-normal text-ink-3">.{frac}</span>
        </span>
    );
}
