import { usePage } from '@inertiajs/react';
import { Check, Monitor, Moon, Sun } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { StatusBadge } from '@/components/status-badge';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import SettingsLayout, { Hoja } from '@/layouts/settings/layout';
import { cn } from '@/lib/utils';

const THEMES: {
    value: Appearance;
    icon: LucideIcon;
    label: string;
    hint: string;
    look: ('light' | 'dark')[];
}[] = [
    {
        value: 'light',
        icon: Sun,
        label: 'Claro',
        hint: 'Papel claro. Para oficina y luz de día.',
        look: ['light'],
    },
    {
        value: 'dark',
        icon: Moon,
        label: 'Oscuro',
        hint: 'Fondo oscuro. Descansa la vista de noche.',
        look: ['dark'],
    },
    {
        value: 'system',
        icon: Monitor,
        label: 'Sistema',
        hint: 'Cambia solo, según el ajuste de tu equipo.',
        look: ['light', 'dark'],
    },
];

/** Miniatura de pantalla pintada con los tokens del tema que se le pasa. */
function Miniatura({ look }: { look: ('light' | 'dark')[] }) {
    const brand = usePage().props.brand.key;

    return (
        <div className="flex h-28 overflow-hidden rounded-sm border border-line">
            {look.map((t) => (
                <div
                    key={t}
                    data-brand={brand}
                    className={cn(t, 'flex flex-1 flex-col bg-paper')}
                >
                    <div className="flex h-4 items-center gap-1 bg-brand-deep px-2">
                        <i className="size-1.5 rounded-xs bg-white" />
                        <i className="h-0.5 w-4 bg-brand-accent" />
                        <i className="h-0.5 w-4 bg-white/40" />
                    </div>
                    <div className="m-2 flex flex-1 flex-col gap-1.5 rounded-xs border border-line bg-sheet p-2">
                        <i className="h-1 w-3/5 bg-ink" />
                        <i className="h-1 w-4/5 bg-line-strong" />
                        <div className="mt-auto flex justify-between">
                            <i className="h-2.5 w-8 border border-pending-solid bg-pending-soft" />
                            <i className="h-2.5 w-8 bg-brand" />
                        </div>
                    </div>
                </div>
            ))}
        </div>
    );
}

const SAMPLE = [
    ['EXP-2026-019', 'expense_report_in_review', '$9,800'],
    ['EXP-2026-010', 'expense_report_approved', '$1,750'],
    ['EXP-2026-007', 'rejected', '$3,200'],
] as const;

function Muestra({ theme }: { theme: 'light' | 'dark' }) {
    const brand = usePage().props.brand.key;

    return (
        <div
            data-brand={brand}
            className={cn(
                theme,
                'flex flex-col gap-3 rounded-md border border-line bg-paper p-4 text-ink',
            )}
        >
            <div className="flex items-center justify-between">
                <span className="t-overline">
                    {theme === 'light' ? 'Claro' : 'Oscuro'}
                </span>
                <StatusBadge status="awaiting_expense_report" size="sm" />
            </div>
            <table className="w-full overflow-hidden rounded-sm border border-line bg-sheet text-sm">
                <thead className="bg-sunken text-left">
                    <tr className="t-overline">
                        <th className="px-3 py-2 font-medium">Folio</th>
                        <th className="px-3 py-2 font-medium">Estado</th>
                        <th className="px-3 py-2 text-right font-medium">
                            Monto
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-line">
                    {SAMPLE.map(([f, st, m]) => (
                        <tr key={f}>
                            <td className="t-folio px-3 py-2 whitespace-nowrap">
                                {f}
                            </td>
                            <td className="px-3 py-2">
                                <StatusBadge status={st} size="sm" />
                            </td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {m}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <div className="flex items-center gap-2 text-sm">
                <span className="rounded-sm bg-brand px-3 py-1.5 font-medium text-white">
                    Registrar pago
                </span>
                <span className="rounded-sm border border-line-strong bg-sheet px-3 py-1.5 font-medium">
                    Exportar
                </span>
                <span className="ms-auto text-brand-text">Ver detalle</span>
            </div>
        </div>
    );
}

export default function AppearancePage() {
    const { appearance, updateAppearance } = useAppearance();

    return (
        <SettingsLayout
            title="Apariencia"
            description="Elige cómo se ve el sistema en este equipo."
        >
            <Hoja
                title="Tema"
                aside={
                    <span className="text-[13px] text-ink-3">
                        Se aplica al momento y se guarda en este equipo
                    </span>
                }
            >
                <div
                    role="radiogroup"
                    aria-label="Tema"
                    className="grid gap-3 sm:grid-cols-3"
                >
                    {THEMES.map((t) => {
                        const on = appearance === t.value;

                        return (
                            <button
                                key={t.value}
                                type="button"
                                role="radio"
                                aria-checked={on}
                                onClick={() => updateAppearance(t.value)}
                                className={cn(
                                    'flex flex-col gap-3 rounded-md border border-line p-3 text-left hover:border-line-strong',
                                    on &&
                                        'border-brand ring-1 ring-brand hover:border-brand',
                                )}
                            >
                                <Miniatura look={t.look} />
                                <span className="flex items-start gap-2">
                                    <t.icon
                                        className="mt-0.5 size-4 shrink-0"
                                        aria-hidden
                                    />
                                    <span className="flex-1">
                                        <b className="block text-sm font-medium">
                                            {t.label}
                                        </b>
                                        <span className="text-[13px] text-ink-3">
                                            {t.hint}
                                        </span>
                                    </span>
                                    <span
                                        className={cn(
                                            'grid size-5 shrink-0 place-items-center rounded-full border border-line-strong',
                                            on &&
                                                'border-brand bg-brand text-white',
                                        )}
                                    >
                                        {on ? (
                                            <Check className="size-3" />
                                        ) : null}
                                    </span>
                                </span>
                            </button>
                        );
                    })}
                </div>
            </Hoja>
            <Hoja
                title="Así se ven tus cifras"
                aside={
                    <span className="text-[13px] text-ink-3">
                        Los mismos colores de estado en los dos temas
                    </span>
                }
            >
                <div className="grid gap-4 md:grid-cols-2">
                    <Muestra theme="light" />
                    <Muestra theme="dark" />
                </div>
            </Hoja>
        </SettingsLayout>
    );
}
