import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, Check, Send } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';

import ConfirmationDialog from '@/components/confirmation-dialog';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import CuentasLayout, { Hoja } from '@/layouts/cuentas-layout';
import { formatDate } from '@/lib/dates';
import { cn } from '@/lib/utils';

import type { Usuario } from './index';

type Opcion = { id: number; name: string };

type Acceso = {
    sistema: { id: string; nombre: string };
    error: string | null;
    /** El sistema da su propio rol y alcance (Informes): aquí solo se enlaza. */
    enlace: string | null;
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

export function Campo({
    id,
    title,
    hint,
    error,
    children,
}: {
    id?: string;
    title: string;
    hint?: ReactNode;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{title}</Label>
            {children}
            {hint ? <p className="text-xs text-ink-3">{hint}</p> : null}
            <InputError message={error} />
        </div>
    );
}

/** Casilla grande, como una ficha: título y una línea de ayuda. */
function Ficha({
    checked,
    onChange,
    title,
    hint,
}: {
    checked: boolean;
    onChange: (on: boolean) => void;
    title: string;
    hint?: string;
}) {
    return (
        <label
            className={cn(
                'flex cursor-pointer items-start gap-3 rounded-md border px-4 py-3',
                checked
                    ? 'border-brand bg-brand-soft/50'
                    : 'border-line hover:bg-sunken',
            )}
        >
            <Checkbox
                className="mt-0.5"
                checked={checked}
                onCheckedChange={(on) => onChange(on === true)}
            />
            <span>
                <span className="block text-sm font-medium">{title}</span>
                {hint ? (
                    <span className="block text-[13px] text-ink-3">{hint}</span>
                ) : null}
            </span>
        </label>
    );
}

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
    const [confirmar, setConfirmar] = useState<'baja' | 'invitar' | null>(null);
    const [procesando, setProcesando] = useState(false);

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

    const accion = (ruta: string) =>
        usuario &&
        router.post(
            `/usuarios/${usuario.id}/${ruta}`,
            {},
            {
                preserveScroll: true,
                onStart: () => setProcesando(true),
                onFinish: () => {
                    setProcesando(false);
                    setConfirmar(null);
                },
            },
        );

    const titulo = usuario ? usuario.nombre : 'Nueva persona';

    return (
        <CuentasLayout
            title={titulo}
            overline="Administración · Personas"
            back={{ href: '/usuarios', label: 'Usuarios' }}
            description={
                usuario
                    ? usuario.correo
                    : 'Al darla de alta le llega un correo para crear su contraseña. Después le asignas su rol en cada sistema.'
            }
        >
            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div className="flex min-w-0 flex-col gap-6">
                    <form onSubmit={submit}>
                        <Hoja
                            title="Identidad y acceso"
                            description="Lo mismo para todos los sistemas."
                            footer={
                                <>
                                    <Button variant="outline" asChild>
                                        <a href="/usuarios">Cancelar</a>
                                    </Button>
                                    <Button disabled={form.processing}>
                                        {usuario ? (
                                            <>
                                                <Check /> Guardar cambios
                                            </>
                                        ) : (
                                            <>
                                                <Send /> Dar de alta e invitar
                                            </>
                                        )}
                                    </Button>
                                </>
                            }
                        >
                            <div className="grid gap-5">
                                <div className="grid gap-5 sm:grid-cols-2">
                                    <Campo
                                        id="name"
                                        title="Nombre completo"
                                        error={errors.name}
                                    >
                                        <Input
                                            id="name"
                                            value={form.data.name}
                                            onChange={(e) =>
                                                form.setData(
                                                    'name',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Campo>
                                    <Campo
                                        id="email"
                                        title="Correo"
                                        error={errors.email}
                                        hint={
                                            usuario
                                                ? 'Si lo cambias, se avisa al correo anterior.'
                                                : undefined
                                        }
                                    >
                                        <Input
                                            id="email"
                                            type="email"
                                            value={form.data.email}
                                            onChange={(e) =>
                                                form.setData(
                                                    'email',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Campo>
                                </div>
                                <fieldset className="grid gap-2">
                                    <legend className="mb-2 text-sm font-medium">
                                        Sistemas a los que entra
                                    </legend>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {sistemas.map((s) => (
                                            <Ficha
                                                key={s.id}
                                                title={s.nombre}
                                                hint={
                                                    usuario?.sistemas.includes(
                                                        s.id,
                                                    )
                                                        ? undefined
                                                        : 'Rol y región se asignan abajo, después de guardar.'
                                                }
                                                checked={form.data.sistemas.includes(
                                                    s.id,
                                                )}
                                                onChange={(on) =>
                                                    toggle(s.id, on)
                                                }
                                            />
                                        ))}
                                    </div>
                                    <InputError
                                        message={
                                            errors.sistemas ??
                                            errors['sistemas.0']
                                        }
                                    />
                                </fieldset>
                                <div className="grid gap-2">
                                    <Ficha
                                        title="Administra usuarios"
                                        hint="Puede dar de alta, invitar y dar de baja en este panel. Le pide doble factor."
                                        checked={form.data.is_admin}
                                        onChange={(on) =>
                                            form.setData('is_admin', on)
                                        }
                                    />
                                    <InputError message={errors.is_admin} />
                                </div>
                            </div>
                        </Hoja>
                    </form>

                    {usuario
                        ? accesos.map((a) => (
                              <AccesoSistema
                                  key={a.sistema.id}
                                  usuarioId={usuario.id}
                                  acceso={a}
                              />
                          ))
                        : null}
                </div>

                {usuario ? (
                    <aside className="flex flex-col gap-6">
                        <Hoja title="Estado">
                            <dl className="grid gap-3 text-sm">
                                <div className="flex justify-between gap-3">
                                    <dt className="text-ink-3">Cuenta</dt>
                                    <dd className="font-medium">
                                        {!usuario.activo
                                            ? 'Dada de baja'
                                            : usuario.tiene_contrasena
                                              ? 'Activa'
                                              : usuario.invitado
                                                ? 'Invitada, sin contraseña'
                                                : 'Sin invitación'}
                                    </dd>
                                </div>
                                {usuario.invitado_el ? (
                                    <div className="flex justify-between gap-3">
                                        <dt className="text-ink-3">
                                            Última invitación
                                        </dt>
                                        <dd>
                                            {formatDate(usuario.invitado_el)}
                                        </dd>
                                    </div>
                                ) : null}
                            </dl>
                            {usuario.activo &&
                            !usuario.tiene_contrasena &&
                            usuario.sistemas.length > 0 ? (
                                <Button
                                    variant="outline"
                                    className="mt-4 w-full"
                                    onClick={() => setConfirmar('invitar')}
                                >
                                    <Send />
                                    {usuario.invitado
                                        ? 'Reenviar invitación'
                                        : 'Enviar invitación'}
                                </Button>
                            ) : null}
                        </Hoja>

                        <Hoja
                            title={
                                usuario.activo ? 'Dar de baja' : 'Dada de baja'
                            }
                        >
                            <p className="text-sm text-ink-2">
                                {usuario.activo
                                    ? 'Deja de entrar a todos los sistemas. No se borra nada: su historial se queda marcado como dado de baja.'
                                    : 'No entra a ningún sistema. Su historial se conserva.'}
                            </p>
                            {usuario.activo ? (
                                <Button
                                    variant="outline"
                                    className="mt-4 w-full text-danger-ink"
                                    onClick={() => setConfirmar('baja')}
                                >
                                    Dar de baja
                                </Button>
                            ) : (
                                <Button
                                    variant="outline"
                                    className="mt-4 w-full"
                                    disabled={procesando}
                                    onClick={() => accion('alta')}
                                >
                                    Reactivar
                                </Button>
                            )}
                        </Hoja>
                    </aside>
                ) : null}
            </div>

            {usuario ? (
                <>
                    <ConfirmationDialog
                        open={confirmar === 'baja'}
                        onOpenChange={(o) => !o && setConfirmar(null)}
                        title={`¿Dar de baja a ${usuario.nombre}?`}
                        description="Deja de entrar a todos los sistemas y se cierran sus sesiones. Se puede reactivar."
                        confirmLabel="Dar de baja"
                        variant="destructive"
                        processing={procesando}
                        onConfirm={() => accion('baja')}
                    />
                    <ConfirmationDialog
                        open={confirmar === 'invitar'}
                        onOpenChange={(o) => !o && setConfirmar(null)}
                        title={`¿${usuario.invitado ? 'Reenviar' : 'Enviar'} la invitación?`}
                        description={`Le llega a ${usuario.correo} un enlace para crear su contraseña. Vence en 24 horas.`}
                        confirmLabel="Enviar"
                        processing={procesando}
                        onConfirm={() => accion('invitacion')}
                    />
                </>
            ) : null}
        </CuentasLayout>
    );
}

const NONE = '__none__';
const str = (v: number | null) => (v === null ? NONE : String(v));
const num = (v: string) => (v === NONE ? null : Number(v));

export function Opciones({
    id,
    value,
    opciones,
    onChange,
    disabled,
    placeholder = 'Sin asignar',
}: {
    id: string;
    value: number | null;
    opciones: Opcion[];
    onChange: (v: number | null) => void;
    disabled?: boolean;
    placeholder?: string;
}) {
    return (
        <Select
            value={str(value)}
            onValueChange={(v) => onChange(num(v))}
            disabled={disabled}
        >
            <SelectTrigger id={id}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={NONE}>{placeholder}</SelectItem>
                {opciones.map((o) => (
                    <SelectItem key={o.id} value={String(o.id)}>
                        {o.name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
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
    const sinRol = datos !== null && form.data.role_id === null;

    if (acceso.enlace) {
        return (
            <Hoja title={`En ${sistema.nombre}`}>
                <p className="text-sm text-ink-2">
                    El rol, el alcance y las empresas se asignan en{' '}
                    <a
                        href={acceso.enlace}
                        className="text-brand underline"
                        target="_blank"
                        rel="noreferrer"
                    >
                        {sistema.nombre}
                    </a>
                    .
                </p>
            </Hoja>
        );
    }

    if (acceso.error || !datos) {
        return (
            <Hoja title={`En ${sistema.nombre}`}>
                <div className="flex items-start gap-2.5 text-sm text-ink-2">
                    <AlertTriangle
                        className="mt-0.5 size-4 shrink-0 text-pending-ink"
                        aria-hidden
                    />
                    {acceso.error}
                </div>
            </Hoja>
        );
    }

    const estados = datos.states.filter(
        (st) => st.region_id === form.data.region_id,
    );

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((d) =>
                    datos.syndicates === null
                        ? { ...d, syndicate_ids: undefined }
                        : d,
                );
                form.put(`/usuarios/${usuarioId}/acceso/${sistema.id}`, {
                    errorBag: sistema.id,
                    preserveScroll: true,
                });
            }}
        >
            <Hoja
                title={`En ${sistema.nombre}`}
                description="Se guarda en ese sistema, con los permisos que tú tienes allá."
                aside={
                    sinRol ? (
                        <span className="inline-flex h-[22px] items-center rounded-xs bg-pending-soft px-2 text-xs font-medium text-pending-ink">
                            Sin rol: entra pero no ve nada
                        </span>
                    ) : null
                }
                footer={
                    <Button disabled={form.processing || !form.isDirty}>
                        <Check /> Guardar en {sistema.nombre}
                    </Button>
                }
            >
                <div className="grid gap-5 sm:grid-cols-2">
                    <Campo
                        id={id('rol')}
                        title="Rol"
                        error={errors.role_id}
                        hint={
                            datos.roles.find((r) => r.id === form.data.role_id)
                                ?.description ?? undefined
                        }
                    >
                        <Opciones
                            id={id('rol')}
                            value={form.data.role_id}
                            opciones={datos.roles}
                            onChange={(v) => form.setData('role_id', v)}
                        />
                    </Campo>
                    <Campo
                        id={id('area')}
                        title="Área"
                        error={errors.department_id}
                    >
                        <Opciones
                            id={id('area')}
                            value={form.data.department_id}
                            opciones={datos.departments}
                            onChange={(v) => form.setData('department_id', v)}
                        />
                    </Campo>
                    <Campo
                        id={id('region')}
                        title="Región"
                        error={errors.region_id}
                    >
                        <Opciones
                            id={id('region')}
                            value={form.data.region_id}
                            opciones={datos.regions}
                            onChange={(v) =>
                                form.setData((d) => ({
                                    ...d,
                                    region_id: v,
                                    state_id: null,
                                }))
                            }
                        />
                    </Campo>
                    <Campo
                        id={id('estado')}
                        title="Estado"
                        error={errors.state_id}
                    >
                        <Opciones
                            id={id('estado')}
                            value={form.data.state_id}
                            opciones={estados}
                            disabled={form.data.region_id === null}
                            placeholder={
                                form.data.region_id === null
                                    ? 'Elige primero la región'
                                    : 'Sin estado'
                            }
                            onChange={(v) => form.setData('state_id', v)}
                        />
                    </Campo>
                </div>

                {datos.syndicates !== null ? (
                    <fieldset className="mt-5 grid gap-2">
                        <legend className="mb-2 text-sm font-medium">
                            Sindicatos que ve
                        </legend>
                        <div className="flex flex-wrap gap-2">
                            {datos.syndicates.map((sy) => {
                                const on = form.data.syndicate_ids.includes(
                                    sy.id,
                                );

                                return (
                                    <button
                                        key={sy.id}
                                        type="button"
                                        aria-pressed={on}
                                        onClick={() =>
                                            form.setData(
                                                'syndicate_ids',
                                                on
                                                    ? form.data.syndicate_ids.filter(
                                                          (x) => x !== sy.id,
                                                      )
                                                    : [
                                                          ...form.data
                                                              .syndicate_ids,
                                                          sy.id,
                                                      ],
                                            )
                                        }
                                        className="inline-flex h-8 items-center gap-1.5 rounded-sm border border-line-strong bg-sheet px-2.5 text-sm aria-pressed:border-brand aria-pressed:bg-brand-soft aria-pressed:text-brand-text"
                                    >
                                        {on ? (
                                            <Check
                                                className="size-3.5"
                                                aria-hidden
                                            />
                                        ) : null}
                                        {sy.name}
                                    </button>
                                );
                            })}
                        </div>
                        <InputError message={errors.syndicate_ids} />
                    </fieldset>
                ) : null}
                <InputError message={errors.acceso} />
            </Hoja>
        </form>
    );
}
