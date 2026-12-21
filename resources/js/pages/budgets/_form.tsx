import type { ReactNode } from 'react';
import { useEffect, useRef } from 'react';
import { Segmented } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Monto } from '@/components/monto';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

type Named = { id: number; name: string };
type RegionRow = { id: number; name: string | null; code: string | null };

export type BudgetOptions = {
    budgetableTypes: { value: string; label: string }[];
    users: Named[];
    roles: Named[];
    states: Named[];
    regions: RegionRow[];
};

export type BudgetData = {
    budgetable_type: string;
    budgetable_id: number;
    period_starts_on: string;
    period_ends_on: string;
    amount_limit_cents: number;
    priority: number | null;
};

const SCOPE_HINT: Record<string, string> = {
    user: 'Cubre las solicitudes de una persona.',
    role: 'Cubre las solicitudes de todas las personas con un rol.',
    state: 'Cubre las solicitudes de un estado de la república.',
    region: 'Cubre las solicitudes de una región.',
};

const ENTITY_LABEL: Record<string, string> = {
    user: 'Persona',
    role: 'Rol',
    state: 'Estado',
    region: 'Región',
};

export function usage(b: {
    amount_limit_cents: number;
    committed_cents: number;
    spent_cents: number;
}) {
    const used = Math.max(b.committed_cents, b.spent_cents);
    const pct = (n: number) =>
        b.amount_limit_cents > 0
            ? Math.min(100, (n / b.amount_limit_cents) * 100)
            : 0;

    return {
        pendingPay: Math.max(0, b.committed_cents - b.spent_cents),
        available: b.amount_limit_cents - used,
        usedPct: pct(used),
        paidPct: pct(b.spent_cents),
        pendingPct: pct(Math.max(0, b.committed_cents - b.spent_cents)),
        over: used > b.amount_limit_cents,
    };
}

export function Barra({
    paidPct,
    pendingPct,
    over,
    className,
}: {
    paidPct: number;
    pendingPct: number;
    over: boolean;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex h-2 overflow-hidden rounded-xs bg-sunken',
                className,
            )}
            aria-hidden
        >
            {over ? (
                <div className="h-full w-full bg-danger-ink" />
            ) : (
                <>
                    <div
                        className="h-full bg-brand"
                        style={{ width: `${paidPct}%` }}
                    />
                    <div
                        className="h-full bg-pending-solid"
                        style={{ width: `${pendingPct}%` }}
                    />
                </>
            )}
        </div>
    );
}

function shortDate(d: string): string {
    return new Date(`${d}T12:00:00`).toLocaleDateString('es-MX', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

/**
 * Campos del presupuesto con la vista previa de cómo queda en la lista.
 * Lo usan Nuevo y Editar.
 */
export function BudgetFormBody({
    data,
    setData,
    errors,
    options,
    disabled = false,
    used = { committed_cents: 0, spent_cents: 0 },
    statusLabel = 'Activo',
    actions,
    children,
}: {
    data: BudgetData;
    setData: <K extends keyof BudgetData>(k: K, v: BudgetData[K]) => void;
    errors: Partial<Record<keyof BudgetData, string>>;
    options: BudgetOptions;
    disabled?: boolean;
    used?: { committed_cents: number; spent_cents: number };
    statusLabel?: string;
    actions: ReactNode;
    /** Va debajo del formulario, en la misma columna. */
    children?: ReactNode;
}) {
    const entities = (() => {
        switch (data.budgetable_type) {
            case 'user':
                return options.users.map((u) => ({ id: u.id, label: u.name }));
            case 'role':
                return options.roles.map((r) => ({ id: r.id, label: r.name }));
            case 'state':
                return options.states.map((s) => ({ id: s.id, label: s.name }));
            default:
                return options.regions.map((r) => ({
                    id: r.id,
                    label: r.name ?? r.code ?? `Región #${r.id}`,
                }));
        }
    })();

    // Al cambiar el alcance, elige la primera entidad de la lista nueva.
    const typeRef = useRef(data.budgetable_type);
    useEffect(() => {
        if (typeRef.current !== data.budgetable_type) {
            typeRef.current = data.budgetable_type;
            setData('budgetable_id', entities[0]?.id ?? 0);
        }
    }, [data.budgetable_type]); // eslint-disable-line react-hooks/exhaustive-deps

    const entity = entities.find((e) => e.id === data.budgetable_id);
    const typeLabel =
        options.budgetableTypes.find((t) => t.value === data.budgetable_type)
            ?.label ?? '';
    const u = usage({ amount_limit_cents: data.amount_limit_cents, ...used });

    return (
        <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div className="flex min-w-0 flex-col gap-6">
                <section className="overflow-hidden rounded-md border border-line bg-sheet">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-5 py-3">
                        <h2 className="t-h4">Datos del presupuesto</h2>
                        <span className="text-[13px] text-ink-3">
                            Todos los campos son obligatorios, salvo la
                            prioridad
                        </span>
                    </div>
                    <fieldset
                        disabled={disabled}
                        className="flex flex-col gap-5 p-5 disabled:opacity-70"
                    >
                        <div className="grid gap-2">
                            <Label>Alcance</Label>
                            <Segmented
                                label="Alcance"
                                value={data.budgetable_type}
                                onChange={(v) => setData('budgetable_type', v)}
                                options={options.budgetableTypes}
                            />
                            <p className="text-xs text-ink-3">
                                {SCOPE_HINT[data.budgetable_type]}
                            </p>
                            <InputError message={errors.budgetable_type} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="budgetable_id">
                                {ENTITY_LABEL[data.budgetable_type] ??
                                    'Entidad'}
                            </Label>
                            <Select
                                value={
                                    data.budgetable_id
                                        ? String(data.budgetable_id)
                                        : undefined
                                }
                                onValueChange={(v) =>
                                    setData('budgetable_id', Number(v))
                                }
                                disabled={disabled || entities.length === 0}
                            >
                                <SelectTrigger id="budgetable_id">
                                    <SelectValue placeholder="Elige…" />
                                </SelectTrigger>
                                <SelectContent>
                                    {entities.map((o) => (
                                        <SelectItem
                                            key={o.id}
                                            value={String(o.id)}
                                        >
                                            {o.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.budgetable_id} />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="period_starts_on">
                                    Inicio del periodo
                                </Label>
                                <DatePicker
                                    id="period_starts_on"
                                    value={data.period_starts_on}
                                    onChange={(v) =>
                                        setData('period_starts_on', v)
                                    }
                                />
                                <InputError message={errors.period_starts_on} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="period_ends_on">
                                    Fin del periodo
                                </Label>
                                <DatePicker
                                    id="period_ends_on"
                                    value={data.period_ends_on}
                                    onChange={(v) =>
                                        setData('period_ends_on', v)
                                    }
                                />
                                <InputError message={errors.period_ends_on} />
                            </div>
                            <div className="grid content-start gap-2">
                                <Label htmlFor="amount_limit_cents">
                                    Tope del periodo
                                </Label>
                                <CurrencyInput
                                    id="amount_limit_cents"
                                    value={data.amount_limit_cents}
                                    onChange={(c) =>
                                        setData('amount_limit_cents', c)
                                    }
                                    required
                                />
                                <p className="text-xs text-ink-3">
                                    Lo máximo que se puede comprometer y pagar
                                    en el periodo.
                                </p>
                                <InputError
                                    message={errors.amount_limit_cents}
                                />
                            </div>
                            <div className="grid content-start gap-2">
                                <Label htmlFor="priority">
                                    Prioridad{' '}
                                    <span className="font-normal text-ink-3">
                                        (opcional)
                                    </span>
                                </Label>
                                <Input
                                    id="priority"
                                    type="number"
                                    inputMode="numeric"
                                    min={0}
                                    max={65535}
                                    value={data.priority ?? ''}
                                    onChange={(e) =>
                                        setData(
                                            'priority',
                                            e.target.value === ''
                                                ? null
                                                : Number(e.target.value),
                                        )
                                    }
                                />
                                <p className="text-xs text-ink-3">
                                    Número mayor = mayor prioridad. Decide cuál
                                    gana si dos presupuestos se enciman.
                                </p>
                                <InputError message={errors.priority} />
                            </div>
                        </div>
                    </fieldset>
                    <div className="flex flex-wrap items-center justify-end gap-2 border-t border-line bg-sunken px-5 py-3">
                        {actions}
                    </div>
                </section>

                {children}
            </div>

            <aside className="flex flex-col gap-5">
                <section className="rounded-md border border-line bg-sheet">
                    <h2 className="t-h4 border-b border-line px-5 py-3">
                        Así queda en la lista
                    </h2>
                    <div className="flex flex-col gap-3 p-5">
                        <div className="flex items-start justify-between gap-2">
                            <div>
                                <p className="font-medium">
                                    {entity?.label ?? '—'}
                                </p>
                                <p className="text-[13px] text-ink-3">
                                    {typeLabel}
                                    {data.priority != null
                                        ? ` · prioridad ${data.priority}`
                                        : ''}
                                </p>
                            </div>
                            <span
                                className={cn(
                                    'rounded-xs px-1.5 py-0.5 text-xs font-medium',
                                    statusLabel === 'Activo'
                                        ? 'bg-done-soft text-done-ink'
                                        : 'bg-sunken text-ink-3',
                                )}
                            >
                                {statusLabel}
                            </span>
                        </div>
                        <div>
                            <span className="t-overline">Asignado</span>
                            <Monto
                                cents={data.amount_limit_cents}
                                className="block text-2xl leading-8 font-semibold"
                            />
                        </div>
                        <Barra
                            paidPct={u.paidPct}
                            pendingPct={u.pendingPct}
                            over={u.over}
                        />
                        <dl className="divide-y divide-line text-sm">
                            {[
                                [
                                    'Periodo',
                                    data.period_starts_on && data.period_ends_on
                                        ? `${shortDate(data.period_starts_on)} – ${shortDate(data.period_ends_on)}`
                                        : '—',
                                ],
                                [
                                    'Comprometido',
                                    <Monto key="c" cents={u.pendingPay} />,
                                ],
                                [
                                    'Pagado',
                                    <Monto key="p" cents={used.spent_cents} />,
                                ],
                                [
                                    'Disponible',
                                    <Monto
                                        key="d"
                                        cents={u.available}
                                        className={
                                            u.available < 0
                                                ? 'text-danger-ink'
                                                : 'text-done-ink'
                                        }
                                    />,
                                ],
                            ].map(([k, v]) => (
                                <div
                                    key={String(k)}
                                    className="flex justify-between gap-3 py-2"
                                >
                                    <dt className="text-ink-3">{k}</dt>
                                    <dd className="text-right">{v}</dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                </section>
                <section className="rounded-md border border-line bg-sheet">
                    <h2 className="t-h4 border-b border-line px-5 py-3">
                        Cómo se descuenta
                    </h2>
                    <ol className="flex flex-col gap-3 p-5 text-sm text-ink-2">
                        {[
                            <>
                                Al aprobar una solicitud, su monto queda{' '}
                                <b className="text-ink">comprometido</b>.
                            </>,
                            <>
                                Al registrar el pago, pasa de comprometido a{' '}
                                <b className="text-ink">pagado</b>.
                            </>,
                            <>
                                Si dos presupuestos se enciman, gana el de mayor
                                prioridad.
                            </>,
                        ].map((t, i) => (
                            <li key={i} className="flex gap-3">
                                <span className="grid size-6 shrink-0 place-items-center rounded-full border border-line-strong text-xs tabular-nums">
                                    {i + 1}
                                </span>
                                <span>{t}</span>
                            </li>
                        ))}
                    </ol>
                </section>
            </aside>
        </div>
    );
}
