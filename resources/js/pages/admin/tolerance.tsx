import { Head, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { Hoja } from '@/layouts/settings/layout';

type Reminders = { days: number[]; repeat_days: number };

/** Reglas de comprobación: cada hoja se ve solo con su permiso. */
export default function Tolerance({
    overCapTolerancePercent,
    reminders,
}: {
    overCapTolerancePercent: number | null;
    reminders: Reminders | null;
}) {
    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Tolerancia y recordatorios',
                    href: ExpenseReportController.tolerance.url(),
                },
            ]}
        >
            <Head title="Tolerancia y recordatorios" />
            <div className="flex max-w-3xl flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">Administración · Reglas</span>
                    <h1 className="t-h1">Tolerancia y recordatorios</h1>
                    <p className="text-ink-3">
                        Cuánto puede pasarse una comprobación y cuándo se le
                        recuerda a cada quien que tiene saldo por cuadrar.
                    </p>
                </div>
                {overCapTolerancePercent !== null ? (
                    <ToleranceSheet value={overCapTolerancePercent} />
                ) : null}
                {reminders ? <RemindersSheet value={reminders} /> : null}
            </div>
        </AppLayout>
    );
}

function ToleranceSheet({ value }: { value: number }) {
    const form = useForm({ over_cap_tolerance_percent: value });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put(ExpenseReportController.updateTolerance.url(), {
                    preserveScroll: true,
                });
            }}
        >
            <Hoja
                title="Tolerancia de excedente"
                footer={
                    <Button type="submit" disabled={form.processing}>
                        Guardar tolerancia
                    </Button>
                }
            >
                <p className="mb-4 text-sm text-ink-3">
                    Si lo comprobado rebasa lo aprobado hasta este porcentaje,
                    contabilidad lo aprueba al revisar. Si lo rebasa más, pasa
                    otra vez por la cadena de aprobación.
                </p>
                <div className="grid gap-1.5">
                    <Label htmlFor="over-cap-tolerance">Porcentaje</Label>
                    <div className="flex items-center gap-2">
                        <Input
                            id="over-cap-tolerance"
                            type="number"
                            min={0}
                            max={100}
                            step={0.5}
                            className="w-28 tabular-nums"
                            value={form.data.over_cap_tolerance_percent}
                            onChange={(e) =>
                                form.setData(
                                    'over_cap_tolerance_percent',
                                    Number(e.target.value),
                                )
                            }
                        />
                        <span className="text-ink-3">%</span>
                    </div>
                    <InputError
                        message={form.errors.over_cap_tolerance_percent}
                    />
                </div>
            </Hoja>
        </form>
    );
}

function RemindersSheet({ value }: { value: Reminders }) {
    const form = useForm<Reminders>(value);
    const [draft, setDraft] = useState('');
    const errors = form.errors as Record<string, string>;
    const dayError = Object.entries(errors).find(([k]) =>
        k.startsWith('days'),
    )?.[1];
    const add = () => {
        const n = parseInt(draft, 10);

        if (n > 0 && !form.data.days.includes(n)) {
            form.setData(
                'days',
                [...form.data.days, n].sort((a, b) => a - b),
            );
        }

        setDraft('');
    };
    const last = form.data.days.at(-1);
    const repeat = form.data.repeat_days;

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.put(ExpenseReportController.updateReminders.url(), {
                    preserveScroll: true,
                });
            }}
        >
            <Hoja
                title="Recordatorio de saldo pendiente"
                footer={
                    <Button type="submit" disabled={form.processing}>
                        Guardar recordatorios
                    </Button>
                }
            >
                <p className="mb-4 text-sm text-ink-3">
                    A quien tiene dinero por comprobar o un saldo por cuadrar le
                    llega un aviso los días que pongas aquí, contados desde que
                    quedó pendiente.
                </p>
                <div className="flex flex-col gap-5">
                    <div className="grid gap-2">
                        <Label htmlFor="reminder-day">Avisar a los</Label>
                        <div className="flex flex-wrap items-center gap-2">
                            {form.data.days.map((d) => (
                                <span
                                    key={d}
                                    className="inline-flex h-8 items-center gap-1 rounded-sm border border-line-strong bg-sunken ps-3 pe-1 text-sm tabular-nums"
                                >
                                    {d} {d === 1 ? 'día' : 'días'}
                                    <button
                                        type="button"
                                        aria-label={`Quitar ${d} días`}
                                        disabled={form.data.days.length <= 1}
                                        onClick={() =>
                                            form.setData(
                                                'days',
                                                form.data.days.filter(
                                                    (x) => x !== d,
                                                ),
                                            )
                                        }
                                        className="grid size-6 place-items-center rounded-xs text-ink-3 hover:bg-sheet hover:text-ink disabled:opacity-40"
                                    >
                                        <X className="size-3.5" />
                                    </button>
                                </span>
                            ))}
                            <span className="inline-flex items-center gap-1.5">
                                <Input
                                    id="reminder-day"
                                    type="number"
                                    min={1}
                                    max={365}
                                    placeholder="Días"
                                    className="h-8 w-20 tabular-nums"
                                    value={draft}
                                    onChange={(e) => setDraft(e.target.value)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') {
                                            e.preventDefault();
                                            add();
                                        }
                                    }}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={add}
                                    disabled={
                                        !draft || form.data.days.length >= 10
                                    }
                                >
                                    <Plus />
                                    Agregar
                                </Button>
                            </span>
                        </div>
                        <InputError message={dayError} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="repeat-days">
                            Después, repetir cada
                        </Label>
                        <div className="flex items-center gap-2">
                            <Input
                                id="repeat-days"
                                type="number"
                                min={0}
                                max={90}
                                className="w-20 tabular-nums"
                                value={repeat}
                                onChange={(e) =>
                                    form.setData(
                                        'repeat_days',
                                        Math.max(0, Number(e.target.value)),
                                    )
                                }
                            />
                            <span className="text-ink-3">días</span>
                        </div>
                        <p className="text-[13px] text-ink-3">
                            0 para no repetir.
                        </p>
                        <InputError message={form.errors.repeat_days} />
                    </div>
                    <div className="rounded-sm bg-sunken px-4 py-3 text-sm">
                        <span className="t-overline">Así queda</span>
                        <p>
                            Avisa a los {form.data.days.join(', ')} días
                            {last !== undefined && repeat > 0
                                ? ` y luego cada ${repeat} días (${last + repeat}, ${last + 2 * repeat}…) hasta que se cuadre.`
                                : ' y ya no vuelve a avisar.'}
                        </p>
                    </div>
                </div>
            </Hoja>
        </form>
    );
}
