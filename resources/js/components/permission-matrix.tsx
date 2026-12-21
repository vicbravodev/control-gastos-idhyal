import { ChevronRight } from 'lucide-react';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

export type PermissionItem = {
    id: number;
    slug: string;
    name: string;
    module: string;
    description: string | null;
};

export type PermissionGroup = Record<string, PermissionItem[]>;

/** Orden y nombre de los módulos de permisos. */
export const MODULE_LABELS: Record<string, string> = {
    expense_requests: 'Solicitudes de gasto',
    expense_reports: 'Comprobaciones',
    payments: 'Pagos',
    budgets: 'Presupuestos',
    approval_policies: 'Políticas de aprobación',
    admin: 'Administración',
    reports: 'Reportes',
    syndicates: 'Sindicatos',
    system: 'Sistema',
};

export function orderedModules(modules: string[]): string[] {
    const known = Object.keys(MODULE_LABELS).filter((m) => modules.includes(m));

    return [...known, ...modules.filter((m) => !(m in MODULE_LABELS))];
}

/** Permisos por módulo, plegables, con casilla para todo el módulo. */
export function PermissionMatrix({
    permissions,
    selectedIds,
    onChange,
}: {
    permissions: PermissionGroup;
    selectedIds: number[];
    onChange: (ids: number[]) => void;
}) {
    const selected = new Set(selectedIds);

    const setMany = (ids: number[], on: boolean) => {
        const next = new Set(selected);
        ids.forEach((id) => (on ? next.add(id) : next.delete(id)));
        onChange(Array.from(next));
    };

    return (
        <div className="divide-y divide-line">
            {orderedModules(Object.keys(permissions)).map((module) => {
                const items = permissions[module];
                const ids = items.map((p) => p.id);
                const n = ids.filter((id) => selected.has(id)).length;
                const state =
                    n === 0 ? false : n === ids.length ? true : 'indeterminate';

                return (
                    <Collapsible
                        key={module}
                        defaultOpen={state === 'indeterminate'}
                    >
                        <div className="flex items-center gap-3 px-5 py-3">
                            <CollapsibleTrigger
                                className="group grid size-6 place-items-center rounded-sm text-ink-3 hover:bg-sunken"
                                aria-label={`Ver permisos de ${MODULE_LABELS[module] ?? module}`}
                            >
                                <ChevronRight className="size-4 transition-transform group-data-[state=open]:rotate-90" />
                            </CollapsibleTrigger>
                            <Checkbox
                                id={`module-${module}`}
                                checked={state}
                                onCheckedChange={() =>
                                    setMany(ids, state !== true)
                                }
                            />
                            <label
                                htmlFor={`module-${module}`}
                                className="font-medium"
                            >
                                {MODULE_LABELS[module] ?? module}
                            </label>
                            {module === 'system' ? (
                                <span className="inline-flex items-center gap-1 rounded-xs bg-danger-soft px-1.5 py-0.5 text-xs text-danger-ink">
                                    <span className="size-1.5 rounded-full bg-danger-solid" />
                                    Acceso total
                                </span>
                            ) : null}
                            <span className="ms-auto text-[13px] text-ink-3 tabular-nums">
                                {state === true
                                    ? 'Todos'
                                    : n === 0
                                      ? 'Ninguno'
                                      : `${n} de ${ids.length}`}
                            </span>
                        </div>
                        <CollapsibleContent>
                            <div className="grid gap-x-6 gap-y-3 px-5 ps-[76px] pb-4 sm:grid-cols-2">
                                {items.map((p) => (
                                    <label
                                        key={p.id}
                                        className="flex items-start gap-2.5"
                                    >
                                        <Checkbox
                                            className="mt-0.5"
                                            checked={selected.has(p.id)}
                                            onCheckedChange={(v) =>
                                                setMany([p.id], v === true)
                                            }
                                        />
                                        <span className="min-w-0">
                                            <span className="block text-sm">
                                                {p.name}
                                            </span>
                                            <span className="block font-mono text-xs break-all text-ink-3">
                                                {p.slug}
                                            </span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </CollapsibleContent>
                    </Collapsible>
                );
            })}
        </div>
    );
}
