import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { PermissionMatrix } from '@/components/permission-matrix';
import type { PermissionGroup } from '@/components/permission-matrix';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

export type RoleData = {
    slug?: string;
    name: string;
    description: string;
    permission_ids: number[];
};

/** Hoja del rol: identificador, nombre, descripción y permisos plegables. */
export function RoleFormSheet({
    overline,
    title,
    aside,
    data,
    setData,
    errors,
    permissions,
    slugLocked,
    footer,
}: {
    overline: string;
    title: string;
    aside?: ReactNode;
    data: RoleData;
    setData: <K extends keyof RoleData>(k: K, v: RoleData[K]) => void;
    errors: Partial<Record<string, string>>;
    permissions: PermissionGroup;
    slugLocked: boolean;
    footer: ReactNode;
}) {
    const all = Object.values(permissions)
        .flat()
        .map((p) => p.id);

    return (
        <section className="overflow-hidden rounded-md border border-line bg-sheet">
            <div className="flex items-start justify-between gap-3 border-b border-line px-5 py-3">
                <div>
                    <span className="t-overline">{overline}</span>
                    <p className="font-semibold">{title}</p>
                </div>
                {aside ? (
                    <span className="text-[13px] text-ink-3">{aside}</span>
                ) : null}
            </div>
            <div className="grid gap-4 p-5 sm:grid-cols-2">
                <div className="grid content-start gap-2">
                    <Label htmlFor="slug">Identificador</Label>
                    <Input
                        id="slug"
                        value={data.slug ?? ''}
                        onChange={(e) => setData('slug', e.target.value)}
                        readOnly={slugLocked}
                        className="font-mono read-only:bg-sunken read-only:text-ink-2"
                        placeholder="p. ej. auditor_externo"
                        autoComplete="off"
                        spellCheck={false}
                        required={!slugLocked}
                    />
                    <p className="text-xs text-ink-3">
                        Se fija al crear el rol; después no se puede cambiar.
                    </p>
                    <InputError message={errors.slug} />
                </div>
                <div className="grid content-start gap-2">
                    <Label htmlFor="name">Nombre</Label>
                    <Input
                        id="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        autoComplete="off"
                        required
                    />
                    <InputError message={errors.name} />
                </div>
                <div className="grid gap-2 sm:col-span-2">
                    <Label htmlFor="description">
                        Descripción{' '}
                        <span className="font-normal text-ink-3">
                            (opcional)
                        </span>
                    </Label>
                    <Textarea
                        id="description"
                        rows={2}
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                    />
                    <InputError message={errors.description} />
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-3 border-y border-line bg-sunken px-5 py-3">
                <span className="font-semibold">Permisos</span>
                <span className="text-[13px] text-ink-3 tabular-nums">
                    {data.permission_ids.length} de {all.length} marcados
                </span>
                <span className="ms-auto flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setData('permission_ids', all)}
                    >
                        Marcar todo
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setData('permission_ids', [])}
                    >
                        Quitar todo
                    </Button>
                </span>
            </div>
            <PermissionMatrix
                permissions={permissions}
                selectedIds={data.permission_ids}
                onChange={(ids) => setData('permission_ids', ids)}
            />
            <InputError className="px-5 pb-3" message={errors.permission_ids} />
            <div className="flex flex-wrap items-center gap-3 border-t border-line bg-sunken px-5 py-3">
                {footer}
            </div>
        </section>
    );
}
