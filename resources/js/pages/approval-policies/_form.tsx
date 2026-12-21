import { ChevronDown, ChevronUp, Plus, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { ApproverPicker } from '@/components/approval-policies/approver-picker';
import {
    StepAmountField,
    pesosToCents,
} from '@/components/approval-policies/step-amount-field';
import { Segmented } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Hoja } from '@/layouts/settings/layout';
import { buildChainPreview } from '@/lib/approval-chain-preview';
import { cn } from '@/lib/utils';

export type Option = { id: number; name: string };
export type AppliesToType = 'all' | 'role' | 'department' | 'user';

export type StepData = {
    approver_type: 'role' | 'department' | 'user';
    approver_id: string;
    approver_label: string;
    step_mode: string;
    min_amount: string;
};

export type PolicyFormData = {
    document_type: string;
    name: string;
    version: number;
    applies_to_kind: AppliesToType;
    applies_to_id: string;
    applies_to_user_label: string;
    effective_from: string;
    effective_to: string;
    is_active: boolean;
    steps: StepData[];
};

export const NEW_STEP: StepData = {
    approver_type: 'role',
    approver_id: '',
    approver_label: '',
    step_mode: 'sequential',
    min_amount: '',
};

/** Lo que espera el servidor. Igual para crear y editar. */
export function toPayload(d: PolicyFormData) {
    return {
        document_type: d.document_type,
        name: d.name,
        version: d.version,
        applies_to_type: d.applies_to_kind === 'all' ? null : d.applies_to_kind,
        applies_to_id: d.applies_to_kind === 'all' ? null : d.applies_to_id,
        effective_from: d.effective_from,
        effective_to: d.effective_to,
        is_active: d.is_active,
        steps: d.steps.map((s, i) => ({
            approver_type: s.approver_type,
            approver_id: s.approver_id,
            step_mode: s.step_mode,
            min_amount_cents:
                i > 0 && d.document_type === 'expense_request'
                    ? pesosToCents(s.min_amount)
                    : null,
        })),
    };
}

const MODES = [
    {
        value: 'sequential',
        label: 'En orden',
        help: 'Pasa al siguiente paso (en orden).',
    },
    {
        value: 'any_of',
        label: 'Basta con uno',
        help: 'Cualquiera de los siguientes también puede aprobar (basta con uno).',
    },
    {
        value: 'all_of',
        label: 'Todos firman',
        help: 'Todos los siguientes también deben aprobar (todos firman).',
    },
];

/** Índices de pasos agrupados como los agrupa el servidor: "en orden" cierra el grupo. */
function groupOf(steps: StepData[]): number[][] {
    const groups: number[][] = [[0]];
    steps.slice(0, -1).forEach((s, i) => {
        if (s.step_mode === 'sequential') {
            groups.push([i + 1]);
        } else {
            groups[groups.length - 1].push(i + 1);
        }
    });

    return groups;
}

const KIND: Record<StepData['approver_type'], string> = {
    role: 'Rol',
    department: 'Departamento',
    user: 'Persona',
};

export function PolicyFormBody({
    data,
    setData,
    errors,
    roles,
    departments,
    documentTypes,
    userSearchUrl,
    actions,
}: {
    data: PolicyFormData;
    setData: <K extends keyof PolicyFormData>(
        k: K,
        v: PolicyFormData[K],
    ) => void;
    errors: Partial<Record<string, string>>;
    roles: Option[];
    departments: Option[];
    documentTypes: { value: string; label: string }[];
    userSearchUrl: string;
    actions: ReactNode;
}) {
    const label = (s: StepData) =>
        (s.approver_type === 'role'
            ? roles.find((r) => String(r.id) === s.approver_id)?.name
            : s.approver_type === 'department'
              ? departments.find((d) => String(d.id) === s.approver_id)?.name
              : s.approver_label) || 'Sin elegir';
    const groups = groupOf(data.steps);
    const groupNote = (i: number) => {
        const g = groups.find((g) => g.includes(i))!;

        if (g.length < 2) {
            return null;
        }

        const any = g
            .slice(0, -1)
            .every((j) => data.steps[j].step_mode === 'any_of');

        return `${any ? 'Basta con uno' : 'Todos firman'} · pasos ${g.map((j) => j + 1).join(', ')}`;
    };
    const sentence = buildChainPreview(
        data.steps.map((s, i) => ({
            approver_type: s.approver_type,
            approver_id: s.approver_id,
            step_mode: s.step_mode,
            min_amount_cents: i > 0 ? pesosToCents(s.min_amount) : null,
        })),
        (t, id) =>
            label(
                data.steps.find(
                    (s) =>
                        s.approver_type === t && s.approver_id === String(id),
                ) ?? NEW_STEP,
            ),
    );

    const updateStep = (i: number, patch: Partial<StepData>) =>
        setData(
            'steps',
            data.steps.map((s, j) => (j === i ? { ...s, ...patch } : s)),
        );
    const move = (i: number, d: -1 | 1) => {
        const steps = [...data.steps];
        [steps[i], steps[i + d]] = [steps[i + d], steps[i]];
        setData('steps', steps);
    };
    const appliesTo =
        data.applies_to_kind === 'all'
            ? 'Aplica a todas las solicitudes'
            : data.applies_to_kind === 'role'
              ? `Aplica al rol ${roles.find((r) => String(r.id) === data.applies_to_id)?.name ?? '—'}`
              : data.applies_to_kind === 'department'
                ? `Aplica al departamento ${departments.find((d) => String(d.id) === data.applies_to_id)?.name ?? '—'}`
                : `Aplica a ${data.applies_to_user_label || '—'}`;
    const stepError = (i: number, f: string) =>
        (errors as Record<string, string>)[`steps.${i}.${f}`];

    return (
        <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_310px]">
            <div className="flex min-w-0 flex-col gap-6">
                <Hoja title="Datos generales">
                    <div className="flex flex-col gap-5">
                        <div className="grid gap-2">
                            <Label htmlFor="name">Nombre</Label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                                placeholder="Gastos — coordinador y contabilidad"
                                required
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-5 sm:grid-cols-2">
                            {documentTypes.length > 1 ? (
                                <div className="grid gap-2">
                                    <Label>Tipo de documento</Label>
                                    <Select
                                        value={data.document_type}
                                        onValueChange={(v) =>
                                            setData('document_type', v)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {documentTypes.map((dt) => (
                                                <SelectItem
                                                    key={dt.value}
                                                    value={dt.value}
                                                >
                                                    {dt.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            ) : null}
                            <div className="grid gap-2">
                                <Label htmlFor="version">Versión</Label>
                                <Input
                                    id="version"
                                    type="number"
                                    min={1}
                                    className="w-32 tabular-nums"
                                    value={data.version}
                                    onChange={(e) =>
                                        setData(
                                            'version',
                                            parseInt(e.target.value) || 1,
                                        )
                                    }
                                    required
                                />
                            </div>
                        </div>
                        <div className="grid gap-3">
                            <Label>¿A quién aplica esta política?</Label>
                            <RadioGroup
                                value={data.applies_to_kind}
                                onValueChange={(v) => {
                                    setData(
                                        'applies_to_kind',
                                        v as AppliesToType,
                                    );
                                    setData('applies_to_id', '');
                                    setData('applies_to_user_label', '');
                                }}
                                className="flex flex-col gap-2"
                            >
                                {(
                                    [
                                        ['all', 'A todos (por defecto)'],
                                        ['role', 'A un rol específico'],
                                        ['department', 'A un departamento'],
                                        ['user', 'A un usuario específico'],
                                    ] as const
                                ).map(([v, l]) => (
                                    <div
                                        key={v}
                                        className="flex items-center gap-2"
                                    >
                                        <RadioGroupItem
                                            value={v}
                                            id={`applies-${v}`}
                                        />
                                        <Label
                                            htmlFor={`applies-${v}`}
                                            className="font-normal"
                                        >
                                            {l}
                                        </Label>
                                    </div>
                                ))}
                            </RadioGroup>
                            {data.applies_to_kind === 'role' ||
                            data.applies_to_kind === 'department' ? (
                                <Select
                                    value={data.applies_to_id}
                                    onValueChange={(v) =>
                                        setData('applies_to_id', v)
                                    }
                                >
                                    <SelectTrigger aria-label="A quién aplica">
                                        <SelectValue
                                            placeholder={
                                                data.applies_to_kind === 'role'
                                                    ? 'Elige un rol'
                                                    : 'Elige un departamento'
                                            }
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {(data.applies_to_kind === 'role'
                                            ? roles
                                            : departments
                                        ).map((o) => (
                                            <SelectItem
                                                key={o.id}
                                                value={String(o.id)}
                                            >
                                                {o.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            ) : null}
                            {data.applies_to_kind === 'user' ? (
                                <ApproverPicker
                                    value={{
                                        type: 'user',
                                        id: data.applies_to_id,
                                        label: data.applies_to_user_label,
                                    }}
                                    roles={roles}
                                    departments={departments}
                                    userSearchUrl={userSearchUrl}
                                    onChange={(v) => {
                                        setData('applies_to_id', v.id);
                                        setData(
                                            'applies_to_user_label',
                                            v.label ?? '',
                                        );
                                    }}
                                />
                            ) : null}
                            <InputError message={errors.applies_to_id} />
                        </div>
                        <div className="grid gap-5 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="effective_from">
                                    Vigencia desde
                                </Label>
                                <DatePicker
                                    id="effective_from"
                                    value={data.effective_from}
                                    onChange={(v) =>
                                        setData('effective_from', v)
                                    }
                                    clearable
                                />
                                <InputError message={errors.effective_from} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="effective_to">
                                    Vigencia hasta
                                </Label>
                                <DatePicker
                                    id="effective_to"
                                    value={data.effective_to}
                                    onChange={(v) => setData('effective_to', v)}
                                    clearable
                                />
                                <InputError message={errors.effective_to} />
                            </div>
                        </div>
                        <label className="flex items-center gap-2">
                            <Checkbox
                                checked={data.is_active}
                                onCheckedChange={(v) =>
                                    setData('is_active', v === true)
                                }
                            />
                            <span className="text-sm font-medium">
                                Política activa
                            </span>
                        </label>
                    </div>
                </Hoja>

                <Hoja
                    title="Quién aprueba"
                    aside={
                        <span className="text-[13px] text-ink-3 tabular-nums">
                            {data.steps.length}{' '}
                            {data.steps.length === 1 ? 'paso' : 'pasos'}
                        </span>
                    }
                    footer={actions}
                >
                    <InputError message={errors.steps} />
                    <ol className="flex flex-col">
                        {data.steps.map((step, i) => (
                            <li key={i} className="flex flex-col">
                                <div className="overflow-hidden rounded-sm border border-line-strong">
                                    <div className="flex items-center gap-3 border-b border-line bg-sunken px-3 py-2">
                                        <span className="grid size-6 place-items-center rounded-full bg-brand text-xs font-semibold text-white tabular-nums">
                                            {i + 1}
                                        </span>
                                        <span className="font-medium">
                                            Paso {i + 1}
                                        </span>
                                        {groupNote(i) ? (
                                            <span className="text-[13px] text-ink-3">
                                                {groupNote(i)}
                                            </span>
                                        ) : null}
                                        <span className="ms-auto flex gap-1.5">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon"
                                                className="size-8"
                                                disabled={i === 0}
                                                aria-label={`Subir paso ${i + 1}`}
                                                onClick={() => move(i, -1)}
                                            >
                                                <ChevronUp />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon"
                                                className="size-8"
                                                disabled={
                                                    i === data.steps.length - 1
                                                }
                                                aria-label={`Bajar paso ${i + 1}`}
                                                onClick={() => move(i, 1)}
                                            >
                                                <ChevronDown />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon"
                                                className="size-8 text-danger-ink"
                                                disabled={
                                                    data.steps.length <= 1
                                                }
                                                aria-label={`Quitar paso ${i + 1}`}
                                                onClick={() =>
                                                    setData(
                                                        'steps',
                                                        data.steps.filter(
                                                            (_, j) => j !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </span>
                                    </div>
                                    <div className="flex flex-col gap-3 p-4">
                                        <ApproverPicker
                                            value={{
                                                type: step.approver_type,
                                                id: step.approver_id,
                                                label: step.approver_label,
                                            }}
                                            roles={roles}
                                            departments={departments}
                                            userSearchUrl={userSearchUrl}
                                            onChange={(v) =>
                                                updateStep(i, {
                                                    approver_type: v.type,
                                                    approver_id: v.id,
                                                    approver_label:
                                                        v.label ?? '',
                                                })
                                            }
                                        />
                                        <InputError
                                            message={stepError(
                                                i,
                                                'approver_id',
                                            )}
                                        />
                                        {i > 0 &&
                                        data.document_type ===
                                            'expense_request' ? (
                                            <StepAmountField
                                                index={i}
                                                value={step.min_amount}
                                                onChange={(v) =>
                                                    updateStep(i, {
                                                        min_amount: v,
                                                    })
                                                }
                                                error={stepError(
                                                    i,
                                                    'min_amount_cents',
                                                )}
                                            />
                                        ) : null}
                                    </div>
                                </div>
                                {i < data.steps.length - 1 ? (
                                    <div className="ms-6 flex flex-col gap-2 border-s-2 border-line py-3 ps-5">
                                        <span className="text-[13px] text-ink-3">
                                            Y después del paso {i + 1}…
                                        </span>
                                        <Segmented
                                            label={`Después del paso ${i + 1}`}
                                            value={step.step_mode}
                                            onChange={(v) =>
                                                updateStep(i, { step_mode: v })
                                            }
                                            options={MODES}
                                        />
                                        <span className="text-[13px] text-ink-2">
                                            {
                                                MODES.find(
                                                    (m) =>
                                                        m.value ===
                                                        step.step_mode,
                                                )?.help
                                            }
                                        </span>
                                    </div>
                                ) : null}
                            </li>
                        ))}
                    </ol>
                    <Button
                        type="button"
                        variant="outline"
                        className="mt-4"
                        onClick={() =>
                            setData('steps', [...data.steps, NEW_STEP])
                        }
                    >
                        <Plus />
                        Agregar paso
                    </Button>
                </Hoja>
            </div>

            <aside className="flex flex-col gap-5 lg:sticky lg:top-4">
                <section className="overflow-hidden rounded-md border border-line bg-sheet">
                    <h2 className="t-h4 border-b border-line px-5 py-3">
                        Vista previa de la cadena
                    </h2>
                    <ol className="flex flex-col gap-3 p-5 text-sm">
                        <Punto
                            done
                            title="Solicitud enviada"
                            detail={appliesTo}
                        />
                        {data.steps.map((s, i) => (
                            <Punto
                                key={i}
                                n={i + 1}
                                title={label(s)}
                                detail={[KIND[s.approver_type], groupNote(i)]
                                    .filter(Boolean)
                                    .join(' · ')}
                            />
                        ))}
                        <Punto end title="Aprobada" detail="Pasa a Por pagar" />
                    </ol>
                    <div className="mx-5 mb-5 rounded-sm bg-sunken px-4 py-3">
                        <span className="t-overline">En una frase</span>
                        <p className="text-sm">{sentence}</p>
                    </div>
                </section>
                <section className="overflow-hidden rounded-md border border-line bg-sheet">
                    <h2 className="t-h4 border-b border-line px-5 py-3">
                        Cómo se encadenan los pasos
                    </h2>
                    <dl className="flex flex-col gap-3 p-5 text-[13px]">
                        {MODES.map((m) => (
                            <div key={m.value}>
                                <dt className="font-medium">{m.label}</dt>
                                <dd className="text-ink-3">{m.help}</dd>
                            </div>
                        ))}
                        <div>
                            <dt className="font-medium">Con monto</dt>
                            <dd className="text-ink-3">
                                Un paso con monto solo se pide si la solicitud
                                pasa de esa cantidad.
                            </dd>
                        </div>
                    </dl>
                </section>
            </aside>
        </div>
    );
}

function Punto({
    n,
    done,
    end,
    title,
    detail,
}: {
    n?: number;
    done?: boolean;
    end?: boolean;
    title: string;
    detail: string;
}) {
    return (
        <li className="flex items-start gap-3">
            <span
                className={cn(
                    'grid size-6 shrink-0 place-items-center rounded-full border text-xs tabular-nums',
                    done
                        ? 'border-done-solid bg-done-solid text-white'
                        : 'border-line-strong text-ink-2',
                )}
            >
                {done || end ? '✓' : n}
            </span>
            <span>
                <span className={cn('block font-medium', end && 'text-ink-2')}>
                    {title}
                </span>
                <span className="block text-[13px] text-ink-3">{detail}</span>
            </span>
        </li>
    );
}
