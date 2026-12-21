import { useForm } from '@inertiajs/react';

import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import CuentasLayout from '@/layouts/cuentas-layout';

import type { Usuario } from './index';

type Opcion = { id: number; name: string };

type Acceso = {
    sistema: { id: string; nombre: string };
    error: string | null;
    datos: {
        persona: {
            role_id: number | null;
            region_id: number | null;
            state_id: number | null;
            department_id: number | null;
            syndicate_ids: number[] | null;
        };
        roles: (Opcion & { description: string | null })[];
        regions: Opcion[];
        states: (Opcion & { region_id: number })[];
        departments: Opcion[];
        syndicates: Opcion[] | null;
    } | null;
};

export default function UsuarioForm({
    usuario,
    sistemas,
    accesos = [],
}: {
    usuario: Usuario | null;
    sistemas: { id: string; nombre: string }[];
    accesos?: Acceso[];
}) {
    const form = useForm({
        name: usuario?.nombre ?? '',
        email: usuario?.correo ?? '',
        is_admin: usuario?.is_admin ?? false,
        sistemas: usuario?.sistemas ?? ([] as string[]),
    });
    const errors = form.errors as Record<string, string | undefined>;

    const toggle = (id: string, on: boolean) =>
        form.setData(
            'sistemas',
            on
                ? [...form.data.sistemas, id]
                : form.data.sistemas.filter((s) => s !== id),
        );

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (usuario) {
            form.put(`/usuarios/${usuario.id}`);
        } else {
            form.post('/usuarios');
        }
    };

    return (
        <CuentasLayout
            title={usuario ? `Editar a ${usuario.nombre}` : 'Nueva persona'}
        >
            <Heading
                title={usuario ? `Editar a ${usuario.nombre}` : 'Nueva persona'}
                description={
                    usuario
                        ? 'Si cambias el correo, se avisa al correo anterior.'
                        : 'Le llega un correo para crear su contraseña. Después, en cada sistema le asignan su rol.'
                }
            />
            <form onSubmit={submit} className="max-w-md space-y-5">
                <div className="grid gap-2">
                    <Label htmlFor="name">Nombre</Label>
                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                    <InputError message={errors.name} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="email">Correo</Label>
                    <Input
                        id="email"
                        type="email"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                    <InputError message={errors.email} />
                </div>
                <fieldset className="grid gap-3">
                    <legend className="mb-2 text-sm font-medium">
                        Entra a
                    </legend>
                    {sistemas.map((s) => (
                        <label
                            key={s.id}
                            className="flex items-center gap-3 text-sm"
                        >
                            <Checkbox
                                checked={form.data.sistemas.includes(s.id)}
                                onCheckedChange={(on) =>
                                    toggle(s.id, on === true)
                                }
                            />
                            {s.nombre}
                        </label>
                    ))}
                    <InputError
                        message={errors.sistemas ?? errors['sistemas.0']}
                    />
                </fieldset>
                <label className="flex items-center gap-3 text-sm">
                    <Checkbox
                        checked={form.data.is_admin}
                        onCheckedChange={(on) =>
                            form.setData('is_admin', on === true)
                        }
                    />
                    Puede administrar usuarios aquí
                </label>
                <InputError message={errors.is_admin} />
                <div className="flex gap-3">
                    <Button disabled={form.processing}>
                        {usuario ? 'Guardar' : 'Dar de alta'}
                    </Button>
                    <Button variant="outline" asChild>
                        <a href="/usuarios">Cancelar</a>
                    </Button>
                </div>
            </form>

            {usuario &&
                accesos.map((a) => (
                    <AccesoSistema
                        key={a.sistema.id}
                        usuarioId={usuario.id}
                        acceso={a}
                    />
                ))}
        </CuentasLayout>
    );
}

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

const num = (v: string) => (v === '' ? null : Number(v));

function Campo({
    id,
    label,
    value,
    opciones,
    onChange,
    error,
}: {
    id: string;
    label: string;
    value: number | null;
    opciones: Opcion[];
    onChange: (v: number | null) => void;
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className={selectClass}
                value={value ?? ''}
                onChange={(e) => onChange(num(e.target.value))}
            >
                <option value="">Sin asignar</option>
                {opciones.map((o) => (
                    <option key={o.id} value={o.id}>
                        {o.name}
                    </option>
                ))}
            </select>
            <InputError message={error} />
        </div>
    );
}

/** Rol, región, área y sindicatos de la persona en un sistema. Se guardan allá, con tus permisos de allá. */
function AccesoSistema({
    usuarioId,
    acceso,
}: {
    usuarioId: number;
    acceso: Acceso;
}) {
    const { sistema, datos } = acceso;
    const form = useForm({
        role_id: datos?.persona.role_id ?? null,
        region_id: datos?.persona.region_id ?? null,
        state_id: datos?.persona.state_id ?? null,
        department_id: datos?.persona.department_id ?? null,
        syndicate_ids: datos?.persona.syndicate_ids ?? ([] as number[]),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const id = (campo: string) => `${sistema.id}-${campo}`;

    return (
        <section className="max-w-md space-y-5 border-t pt-6">
            <Heading
                variant="small"
                title={`Acceso en ${sistema.nombre}`}
                description="Los permisos salen del rol. Se guarda en ese sistema, con los permisos que tú tienes allá."
            />
            {acceso.error || !datos ? (
                <p className="text-sm text-muted-foreground">{acceso.error}</p>
            ) : (
                <form
                    className="space-y-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((d) =>
                            datos.syndicates === null
                                ? { ...d, syndicate_ids: undefined }
                                : d,
                        );
                        form.put(
                            `/usuarios/${usuarioId}/acceso/${sistema.id}`,
                            {
                                errorBag: sistema.id,
                                preserveScroll: true,
                            },
                        );
                    }}
                >
                    <Campo
                        id={id('rol')}
                        label="Rol"
                        value={form.data.role_id}
                        opciones={datos.roles}
                        onChange={(v) => form.setData('role_id', v)}
                        error={errors.role_id}
                    />
                    {form.data.role_id !== null && (
                        <p className="-mt-3 text-sm text-muted-foreground">
                            {
                                datos.roles.find(
                                    (r) => r.id === form.data.role_id,
                                )?.description
                            }
                        </p>
                    )}
                    <Campo
                        id={id('region')}
                        label="Región"
                        value={form.data.region_id}
                        opciones={datos.regions}
                        onChange={(v) =>
                            form.setData((d) => ({
                                ...d,
                                region_id: v,
                                state_id: null,
                            }))
                        }
                        error={errors.region_id}
                    />
                    <Campo
                        id={id('estado')}
                        label="Estado"
                        value={form.data.state_id}
                        opciones={datos.states.filter(
                            (st) => st.region_id === form.data.region_id,
                        )}
                        onChange={(v) => form.setData('state_id', v)}
                        error={errors.state_id}
                    />
                    <Campo
                        id={id('area')}
                        label="Área"
                        value={form.data.department_id}
                        opciones={datos.departments}
                        onChange={(v) => form.setData('department_id', v)}
                        error={errors.department_id}
                    />
                    {datos.syndicates !== null && (
                        <fieldset className="grid gap-3">
                            <legend className="mb-2 text-sm font-medium">
                                Sindicatos que ve
                            </legend>
                            {datos.syndicates.map((sy) => (
                                <label
                                    key={sy.id}
                                    className="flex items-center gap-3 text-sm"
                                >
                                    <Checkbox
                                        checked={form.data.syndicate_ids.includes(
                                            sy.id,
                                        )}
                                        onCheckedChange={(on) =>
                                            form.setData(
                                                'syndicate_ids',
                                                on === true
                                                    ? [
                                                          ...form.data
                                                              .syndicate_ids,
                                                          sy.id,
                                                      ]
                                                    : form.data.syndicate_ids.filter(
                                                          (x) => x !== sy.id,
                                                      ),
                                            )
                                        }
                                    />
                                    {sy.name}
                                </label>
                            ))}
                            <InputError message={errors.syndicate_ids} />
                        </fieldset>
                    )}
                    <InputError message={errors.acceso} />
                    <Button disabled={form.processing}>
                        Guardar acceso en {sistema.nombre}
                    </Button>
                </form>
            )}
        </section>
    );
}
