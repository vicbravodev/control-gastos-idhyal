import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Monto en pesos (texto del campo) a centavos; vacío o inválido es "sin condición". */
export function pesosToCents(pesos: string): number | null {
    const n = Number(pesos.replace(/[$,\s]/g, ''));

    return pesos.trim() === '' || !Number.isFinite(n) || n <= 0
        ? null
        : Math.round(n * 100);
}

export function centsToPesos(cents: number | null | undefined): string {
    return cents ? String(cents / 100) : '';
}

/** "Pedir este paso solo si el monto solicitado pasa de $X". Vacío: siempre se pide. */
export function StepAmountField({
    index,
    value,
    onChange,
    error,
}: {
    index: number;
    value: string;
    onChange: (v: string) => void;
    error?: string;
}) {
    const id = `min-amount-${index}`;

    return (
        <div className="flex flex-col gap-1.5 border-t pt-3">
            <Label htmlFor={id} className="text-xs text-muted-foreground">
                Pedir este paso solo si el monto solicitado pasa de
            </Label>
            <div className="flex items-center gap-2">
                <span className="text-sm text-muted-foreground">$</span>
                <Input
                    id={id}
                    inputMode="decimal"
                    placeholder="Siempre"
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    className="w-44 tabular-nums"
                />
                <span className="text-sm text-muted-foreground">MXN</span>
            </div>
            <p className="text-xs text-muted-foreground">
                Déjalo vacío para pedirlo siempre. Con monto, el paso va en
                orden con el anterior y con el siguiente.
            </p>
            <InputError message={error} />
        </div>
    );
}
