import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/** Por qué un gasto no tiene factura: lo pide la marca que deduce gastos. */
export function NoCfdiReasonField({
    id = 'no_cfdi_reason',
    value,
    onChange,
    error,
}: {
    id?: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>¿Por qué no tiene factura?</Label>
            <Textarea
                id={id}
                rows={2}
                required
                maxLength={2000}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                placeholder="Por ejemplo: taxi o caseta sin facturación, compra en mercado"
            />
            <span className="text-xs text-ink-3">
                Contabilidad lo guarda en el expediente del gasto.
            </span>
            <InputError message={error} />
        </div>
    );
}
