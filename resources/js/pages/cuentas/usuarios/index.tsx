import { router, usePoll } from '@inertiajs/react';
import {
    MailCheck,
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    Send,
    UserCog,
    UserX,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import ConfirmationDialog from '@/components/confirmation-dialog';
import { PaginationNav } from '@/components/pagination-nav';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useInitials } from '@/hooks/use-initials';
import CuentasLayout from '@/layouts/cuentas-layout';
import { formatDate } from '@/lib/dates';
import { cn } from '@/lib/utils';

export type Usuario = {
    id: number;
    nombre: string;
    correo: string;
    is_admin: boolean;
    activo: boolean;
    tiene_contrasena: boolean;
    invitado: boolean;
    en_cola?: boolean;
    invitacion_error?: string | null;
    invitado_el?: string | null;
    sistemas: string[];
    sistemas_nombres: string[];
};

type Page = {
    data: Usuario[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};

type Sistema = { id: string; nombre: string };
type Estado =
    | ''
    | 'sin_invitar'
    | 'en_cola'
    | 'sin_sistema'
    | 'invitado'
    | 'activo'
    | 'baja';

const ESTADOS: [Estado, string, keyof Conteos][] = [
    ['', 'Todos', 'todos'],
    ['sin_invitar', 'Sin invitación', 'sin_invitar'],
    ['en_cola', 'En cola', 'en_cola'],
    ['sin_sistema', 'Sin sistema', 'sin_sistema'],
    ['invitado', 'Invitados', 'invitado'],
    ['activo', 'Activos', 'activo'],
    ['baja', 'De baja', 'baja'],
];

type Conteos = {
    todos: number;
    sin_invitar: number;
    en_cola: number;
    sin_sistema: number;
    invitado: number;
    activo: number;
    baja: number;
};

/** Las invitaciones en bloque salen poco a poco, sin pasar del límite diario del correo. */
type Cola = {
    pendientes: number;
    /** 0: sin tope diario. */
    por_dia: number;
    /** Cuántas caben todavía hoy; null si no hay tope. */
    caben_hoy: number | null;
    pausa_hasta: string | null;
};

const personas = (n: number) => (n === 1 ? '1 persona' : `${n} personas`);

/** En cuántos días salen n invitaciones, contando lo que ya está en cola y lo que cabe hoy. */
const dias = (cola: Cola, n: number) =>
    cola.caben_hoy === null || cola.por_dia === 0
        ? 1
        : 1 + Math.ceil(Math.max(0, n - cola.caben_hoy) / cola.por_dia);

const ALL = '__all';
const DAY = 24 * 60 * 60 * 1000;

/** El enlace de la invitación vence a las 24 horas. */
const vencida = (u: Usuario) =>
    !!u.invitado_el && Date.now() - new Date(u.invitado_el).getTime() > DAY;

const invitable = (u: Usuario) =>
    u.activo && !u.tiene_contrasena && !u.en_cola && u.sistemas.length > 0;

function Sello({ u }: { u: Usuario }) {
    const [texto, clase] = !u.activo
        ? ['Dado de baja', 'bg-neutral-soft text-neutral-ink']
        : u.tiene_contrasena
          ? ['Activo', 'bg-done-soft text-done-ink']
          : u.sistemas.length === 0
            ? ['Sin sistema', 'bg-neutral-soft text-neutral-ink']
            : u.en_cola
              ? ['En cola', 'bg-review-soft text-review-ink']
              : !u.invitado
                ? ['Sin invitación', 'bg-pending-soft text-pending-ink']
                : vencida(u)
                  ? ['Invitación vencida', 'bg-danger-soft text-danger-ink']
                  : ['Invitado', 'bg-review-soft text-review-ink'];

    return (
        <span
            className={cn(
                'inline-flex h-[22px] items-center gap-1.5 rounded-xs px-2 text-xs leading-none font-medium whitespace-nowrap before:size-1.5 before:shrink-0 before:rounded-full before:bg-current',
                clase,
            )}
        >
            {texto}
        </span>
    );
}

type Pendiente =
    | { tipo: 'baja'; u: Usuario }
    | { tipo: 'invitar'; u: Usuario }
    | { tipo: 'seleccion' }
    | { tipo: 'detener' };

export default function UsuariosIndex({
    usuarios,
    q,
    estado,
    sistema,
    sistemas,
    sin_invitar,
    sin_sistema = 0,
    por_sistema = [],
    en_varios = 0,
    conteos,
    cola,
}: {
    usuarios: Page;
    q: string;
    estado: Estado;
    sistema: string;
    sistemas: Sistema[];
    sin_invitar: number;
    sin_sistema?: number;
    por_sistema?: (Sistema & { sin_invitar: number })[];
    en_varios?: number;
    conteos?: Conteos;
    cola: Cola;
}) {
    const initials = useInitials();
    const { start, stop } = usePoll(5000, {}, { autoStart: false });
    const enviando = cola.pendientes > 0;
    useEffect(() => {
        if (enviando) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [enviando]); // eslint-disable-line react-hooks/exhaustive-deps
    const [seleccion, setSeleccion] = useState<number[]>([]);
    const [pendiente, setPendiente] = useState<Pendiente | null>(null);
    const [lote, setLote] = useState<string | null>(null);
    const [procesando, setProcesando] = useState(false);

    const apply = (next: { q?: string; estado?: string; sistema?: string }) => {
        const params = { q, estado, sistema, ...next };
        router.get(
            '/usuarios',
            Object.fromEntries(Object.entries(params).filter(([, v]) => v)),
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const [busqueda, setBusqueda] = useState(q);
    const first = useRef(true);
    useEffect(() => {
        if (first.current) {
            first.current = false;

            return;
        }

        const t = setTimeout(() => apply({ q: busqueda }), 300);

        return () => clearTimeout(t);
    }, [busqueda]); // eslint-disable-line react-hooks/exhaustive-deps

    const opts = {
        preserveScroll: true,
        onStart: () => setProcesando(true),
        onFinish: () => {
            setProcesando(false);
            setPendiente(null);
            setLote(null);
        },
    };
    const post = (u: Usuario, accion: string) =>
        router.post(`/usuarios/${u.id}/${accion}`, {}, opts);
    const invitar = (datos: {
        todos?: boolean;
        sistema?: string;
        ids?: number[];
    }) =>
        router.post('/usuarios/invitaciones', datos, {
            ...opts,
            onSuccess: () => setSeleccion([]),
        });

    const seleccionables = usuarios.data.filter(invitable);
    const todosMarcados =
        seleccionables.length > 0 &&
        seleccionables.every((u) => seleccion.includes(u.id));
    const marcar = (id: number, on: boolean) =>
        setSeleccion((s) => (on ? [...s, id] : s.filter((x) => x !== id)));

    const loteSistema = por_sistema.find((s) => s.id === lote);
    const loteTotal =
        lote === ALL ? sin_invitar : (loteSistema?.sin_invitar ?? 0);
    const opcionesLote = por_sistema.filter((s) => s.sin_invitar > 0);

    const persona = (u: Usuario) => (
        <a
            href={`/usuarios/${u.id}`}
            className="flex min-w-0 items-center gap-3"
        >
            <span
                className={cn(
                    'grid size-8 shrink-0 place-items-center rounded-full text-xs font-semibold',
                    u.activo
                        ? 'bg-brand-soft text-brand-text'
                        : 'bg-sunken text-ink-3',
                )}
            >
                {initials(u.nombre)}
            </span>
            <span className="min-w-0">
                <span
                    className={cn(
                        'flex items-center gap-2 font-medium',
                        !u.activo && 'text-ink-3',
                    )}
                >
                    <span className="truncate">{u.nombre}</span>
                    {u.is_admin ? (
                        <span className="rounded-xs bg-brand-soft px-1.5 py-0.5 text-[11px] font-medium text-brand-text">
                            Admin
                        </span>
                    ) : null}
                </span>
                <span className="block truncate text-[13px] text-ink-3">
                    {u.correo}
                </span>
            </span>
        </a>
    );

    const pastillas = (u: Usuario) =>
        u.sistemas_nombres.map((n) => (
            <span
                key={n}
                className="rounded-xs border border-line px-1.5 py-0.5 text-[12px] text-ink-2"
            >
                {n}
            </span>
        ));

    const enviada = (u: Usuario) =>
        u.tiene_contrasena || !u.activo ? null : u.invitacion_error ? (
            <span
                className="mt-0.5 block max-w-64 truncate text-[12px] text-danger-ink"
                title={u.invitacion_error}
            >
                {u.en_cola ? 'Falló, se reintenta: ' : 'No salió: '}
                {u.invitacion_error}
            </span>
        ) : u.invitado_el ? (
            <span className="mt-0.5 block text-[12px] text-ink-3">
                Enviada el {formatDate(u.invitado_el)}
            </span>
        ) : null;

    const casilla = (u: Usuario) =>
        invitable(u) ? (
            <Checkbox
                aria-label={`Seleccionar a ${u.nombre}`}
                checked={seleccion.includes(u.id)}
                onCheckedChange={(on) => marcar(u.id, on === true)}
            />
        ) : null;

    const acciones = (u: Usuario) => (
        <>
            {invitable(u) ? (
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => setPendiente({ tipo: 'invitar', u })}
                >
                    <Send />
                    {u.invitado ? 'Reenviar' : 'Invitar'}
                </Button>
            ) : null}
            <Button variant="outline" size="icon" className="size-8" asChild>
                <a
                    href={`/usuarios/${u.id}`}
                    aria-label={`Editar a ${u.nombre}`}
                >
                    <Pencil />
                </a>
            </Button>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        aria-label={`Más acciones para ${u.nombre}`}
                    >
                        <MoreHorizontal />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem asChild>
                        <a href={`/usuarios/${u.id}`}>
                            <Pencil />
                            Editar ficha
                        </a>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    {u.activo ? (
                        <DropdownMenuItem
                            className="text-danger-ink"
                            onSelect={() => setPendiente({ tipo: 'baja', u })}
                        >
                            <UserX />
                            Dar de baja
                        </DropdownMenuItem>
                    ) : (
                        <DropdownMenuItem onSelect={() => post(u, 'alta')}>
                            Reactivar
                        </DropdownMenuItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        </>
    );

    return (
        <CuentasLayout
            title="Usuarios"
            overline="Administración · Personas"
            description="Quién existe y a qué sistema entra. El rol, la región y los sindicatos se asignan en la ficha de cada persona o, a muchas a la vez, en «Asignar roles»."
            actions={
                <>
                    <Button variant="outline" asChild>
                        <a href="/usuarios/accesos">
                            <UserCog /> Asignar roles
                        </a>
                    </Button>
                    <Button asChild>
                        <a href="/usuarios/nuevo">
                            <Plus /> Nueva persona
                        </a>
                    </Button>
                </>
            }
        >
            {enviando ? (
                <section
                    aria-live="polite"
                    className="flex flex-col gap-4 rounded-md border border-line bg-sheet p-5 sm:flex-row sm:items-center"
                >
                    <span className="grid size-10 shrink-0 place-items-center rounded-full bg-review-soft text-review-ink">
                        <Send className="size-5" aria-hidden />
                    </span>
                    <div className="min-w-0 flex-1">
                        <h2 className="t-h4">
                            {cola.pendientes === 1
                                ? 'Falta 1 invitación por salir'
                                : `Faltan ${cola.pendientes} invitaciones por salir`}
                        </h2>
                        <p className="text-sm text-ink-3">
                            {cola.pausa_hasta
                                ? `El correo está fallando. Se vuelve a intentar a las ${new Date(cola.pausa_hasta).toLocaleTimeString('es-MX', { hour: 'numeric', minute: '2-digit' })}; nadie pierde su lugar.`
                                : cola.caben_hoy === 0
                                  ? `Ya salieron las ${cola.por_dia} que caben en 24 horas. Las demás siguen solas.`
                                  : dias(cola, cola.pendientes) > 1
                                    ? `Salen solas, hasta ${cola.por_dia} cada 24 horas: terminan en unos ${dias(cola, cola.pendientes)} días.`
                                    : 'Salen solas, poco a poco. Puedes cerrar esta página.'}
                        </p>
                    </div>
                    <Button
                        variant="outline"
                        onClick={() => setPendiente({ tipo: 'detener' })}
                    >
                        Detener envío
                    </Button>
                </section>
            ) : null}

            {sin_invitar > 0 && !sistema ? (
                <section className="flex flex-col gap-4 rounded-md border border-line bg-sheet p-5 sm:flex-row sm:items-center">
                    <span className="grid size-10 shrink-0 place-items-center rounded-full bg-pending-soft text-pending-ink">
                        <MailCheck className="size-5" aria-hidden />
                    </span>
                    <div className="min-w-0 flex-1">
                        <h2 className="t-h4">
                            {sin_invitar}{' '}
                            {sin_invitar === 1
                                ? 'persona aún no recibe'
                                : 'personas aún no reciben'}{' '}
                            su invitación
                        </h2>
                        <p className="text-sm text-ink-3">
                            Ya tienen cuenta, pero no pueden entrar hasta que
                            creen su contraseña.{' '}
                            {por_sistema
                                .filter((s) => s.sin_invitar > 0)
                                .map((s) => `${s.nombre} ${s.sin_invitar}`)
                                .join(' · ')}
                            {en_varios > 0
                                ? ` (${en_varios} en ${sistemas.length === 2 ? 'ambos' : 'más de uno'})`
                                : null}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            onClick={() =>
                                apply({ estado: 'sin_invitar', q: '' })
                            }
                        >
                            Ver quiénes
                        </Button>
                        <Button onClick={() => setLote(ALL)}>
                            <Send /> Enviar invitaciones
                        </Button>
                    </div>
                </section>
            ) : null}

            <section className="overflow-hidden rounded-md border border-line bg-sheet">
                <div className="flex flex-col gap-3 border-b border-line px-5 py-4">
                    <div
                        className="flex flex-wrap gap-2"
                        role="group"
                        aria-label="Estado"
                    >
                        {ESTADOS.filter(
                            ([valor, , clave]) =>
                                (valor !== 'sin_sistema' &&
                                    valor !== 'en_cola') ||
                                estado === valor ||
                                (conteos?.[clave] ?? 0) > 0,
                        ).map(([valor, texto, clave]) => (
                            <button
                                key={valor}
                                type="button"
                                aria-pressed={estado === valor}
                                onClick={() => apply({ estado: valor })}
                                className="group inline-flex h-8 items-center gap-1.5 rounded-sm border border-line-strong bg-sheet px-2.5 text-sm aria-pressed:border-ink aria-pressed:bg-ink aria-pressed:text-sheet"
                            >
                                {texto}
                                {conteos ? (
                                    <span className="text-ink-3 tabular-nums group-aria-pressed:text-sheet/70">
                                        {conteos[clave]}
                                    </span>
                                ) : null}
                            </button>
                        ))}
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Select
                            value={sistema || ALL}
                            onValueChange={(v) =>
                                apply({ sistema: v === ALL ? '' : v })
                            }
                        >
                            <SelectTrigger
                                className="w-56"
                                aria-label="Sistema"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value={ALL}>
                                    Todos los sistemas
                                </SelectItem>
                                {sistemas.map((s) => (
                                    <SelectItem key={s.id} value={s.id}>
                                        {s.nombre}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <label className="flex h-9 w-full items-center gap-2 rounded-sm border border-line-strong bg-sheet px-2.5 sm:w-72">
                            <Search className="size-4 text-ink-3" aria-hidden />
                            <input
                                value={busqueda}
                                onChange={(e) => setBusqueda(e.target.value)}
                                placeholder="Nombre o correo"
                                aria-label="Buscar por nombre o correo"
                                autoComplete="off"
                                spellCheck={false}
                                className="min-w-0 flex-1 bg-transparent text-sm outline-none placeholder:text-ink-3"
                            />
                        </label>
                        {sistema &&
                        estado === 'sin_invitar' &&
                        sin_invitar > 0 ? (
                            <Button
                                variant="outline"
                                className="ms-auto"
                                onClick={() => setLote(sistema)}
                            >
                                <Send /> Invitar a los {sin_invitar} de{' '}
                                {sistemas.find((s) => s.id === sistema)?.nombre}
                            </Button>
                        ) : null}
                    </div>
                </div>

                {seleccion.length > 0 ? (
                    <div className="flex flex-wrap items-center gap-3 border-b border-line bg-brand-soft px-5 py-2.5 text-sm text-brand-text">
                        <b className="font-semibold tabular-nums">
                            {seleccion.length}{' '}
                            {seleccion.length === 1
                                ? 'seleccionada'
                                : 'seleccionadas'}
                        </b>
                        <Button
                            size="sm"
                            onClick={() => setPendiente({ tipo: 'seleccion' })}
                        >
                            <Send /> Enviar invitación
                        </Button>
                        <Button
                            size="sm"
                            variant="ghost"
                            className="ms-auto"
                            onClick={() => setSeleccion([])}
                        >
                            <X /> Quitar selección
                        </Button>
                    </div>
                ) : null}

                {usuarios.data.length === 0 ? (
                    <div className="flex flex-col items-center px-6 py-16 text-center">
                        <span className="mb-3 grid size-12 place-items-center rounded-full bg-sunken text-ink-3">
                            <Users className="size-6" aria-hidden />
                        </span>
                        <h3 className="t-h3">Sin resultados</h3>
                        <p className="text-ink-3">
                            No hay personas con estos filtros.
                        </p>
                    </div>
                ) : (
                    <>
                        <ul className="divide-y divide-line md:hidden">
                            {usuarios.data.map((u) => (
                                <li
                                    key={u.id}
                                    className={cn(
                                        'flex gap-3 px-4 py-3.5',
                                        seleccion.includes(u.id) &&
                                            'bg-brand-soft/40',
                                    )}
                                >
                                    <div className="w-4 shrink-0 pt-2">
                                        {casilla(u)}
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        {persona(u)}
                                        <div className="mt-2.5 flex flex-wrap items-center gap-1.5 ps-11">
                                            <Sello u={u} />
                                            {pastillas(u)}
                                        </div>
                                        <div className="ps-11">
                                            {enviada(u)}
                                        </div>
                                        <div className="mt-2.5 flex gap-2 ps-11">
                                            {acciones(u)}
                                        </div>
                                    </div>
                                </li>
                            ))}
                        </ul>
                        <table className="hidden w-full text-sm md:table">
                            <thead className="bg-sunken text-left">
                                <tr className="t-overline">
                                    <th className="w-10 py-2.5 ps-5">
                                        {seleccionables.length > 0 ? (
                                            <Checkbox
                                                aria-label="Seleccionar a todos los que se pueden invitar"
                                                checked={todosMarcados}
                                                onCheckedChange={(on) =>
                                                    setSeleccion(
                                                        on
                                                            ? seleccionables.map(
                                                                  (u) => u.id,
                                                              )
                                                            : [],
                                                    )
                                                }
                                            />
                                        ) : null}
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Persona
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Sistemas
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Estado
                                    </th>
                                    <th className="px-5 py-2.5 text-right font-medium">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {usuarios.data.map((u) => (
                                    <tr
                                        key={u.id}
                                        className={cn(
                                            'hover:bg-paper',
                                            seleccion.includes(u.id) &&
                                                'bg-brand-soft/40',
                                        )}
                                    >
                                        <td className="py-3 ps-5">
                                            {casilla(u)}
                                        </td>
                                        <td className="max-w-0 px-3 py-3 lg:max-w-none">
                                            {persona(u)}
                                        </td>
                                        <td className="px-3 py-3">
                                            {u.sistemas_nombres.length ? (
                                                <span className="flex flex-wrap gap-1">
                                                    {pastillas(u)}
                                                </span>
                                            ) : (
                                                <span className="text-ink-3">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-3 py-3">
                                            <Sello u={u} />
                                            {enviada(u)}
                                        </td>
                                        <td className="px-5 py-3">
                                            <div className="flex justify-end gap-2">
                                                {acciones(u)}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </>
                )}

                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-[13px] text-ink-3">
                    <span className="tabular-nums">
                        {usuarios.total ?? usuarios.data.length}{' '}
                        {(usuarios.total ?? usuarios.data.length) === 1
                            ? 'persona'
                            : 'personas'}
                    </span>
                    {sin_sistema > 0 ? (
                        <span>
                            {sin_sistema}{' '}
                            {sin_sistema === 1
                                ? 'persona no entra'
                                : 'personas no entran'}{' '}
                            a ningún sistema: asígnales uno para poder
                            invitarlas.
                        </span>
                    ) : null}
                </div>
                {usuarios.last_page > 1 ? (
                    <div className="border-t border-line px-5 pb-3">
                        <PaginationNav
                            links={usuarios.links}
                            currentPage={usuarios.current_page}
                            lastPage={usuarios.last_page}
                        />
                    </div>
                ) : null}
            </section>

            <ConfirmationDialog
                open={pendiente?.tipo === 'baja'}
                onOpenChange={(o) => !o && setPendiente(null)}
                title={
                    pendiente?.tipo === 'baja'
                        ? `¿Dar de baja a ${pendiente.u.nombre}?`
                        : ''
                }
                description="Deja de entrar a todos los sistemas y se cierran sus sesiones. No se borra nada: su historial se queda, marcado como dado de baja, y se puede reactivar."
                confirmLabel="Dar de baja"
                variant="destructive"
                processing={procesando}
                onConfirm={() =>
                    pendiente?.tipo === 'baja' && post(pendiente.u, 'baja')
                }
            />

            <ConfirmationDialog
                open={pendiente?.tipo === 'invitar'}
                onOpenChange={(o) => !o && setPendiente(null)}
                title={
                    pendiente?.tipo === 'invitar'
                        ? `${pendiente.u.invitado ? '¿Reenviar' : '¿Enviar'} la invitación a ${pendiente.u.nombre}?`
                        : ''
                }
                description={
                    pendiente?.tipo === 'invitar'
                        ? `Le llega a ${pendiente.u.correo} un enlace para crear su contraseña. Vence en 24 horas${pendiente.u.invitado ? ' y el enlace anterior deja de servir' : ''}.`
                        : undefined
                }
                confirmLabel={
                    pendiente?.tipo === 'invitar' && pendiente.u.invitado
                        ? 'Reenviar'
                        : 'Enviar invitación'
                }
                processing={procesando}
                onConfirm={() =>
                    pendiente?.tipo === 'invitar' &&
                    post(pendiente.u, 'invitacion')
                }
            />

            <ConfirmationDialog
                open={pendiente?.tipo === 'seleccion'}
                onOpenChange={(o) => !o && setPendiente(null)}
                title={`¿Enviar la invitación a ${seleccion.length} ${seleccion.length === 1 ? 'persona' : 'personas'}?`}
                description="A quien ya la había recibido se le manda un enlace nuevo. Cada enlace vence en 24 horas."
                confirmLabel="Enviar"
                processing={procesando}
                onConfirm={() => invitar({ ids: seleccion })}
            />

            <ConfirmationDialog
                open={pendiente?.tipo === 'detener'}
                onOpenChange={(o) => !o && setPendiente(null)}
                title="¿Detener el envío?"
                description={`${personas(cola.pendientes)} en cola no recibirán la invitación por ahora. Las que ya salieron siguen sirviendo.`}
                confirmLabel="Detener envío"
                processing={procesando}
                onConfirm={() =>
                    router.post('/usuarios/invitaciones/detener', {}, opts)
                }
            />

            <Dialog
                open={lote !== null}
                onOpenChange={(o) => !o && setLote(null)}
            >
                <DialogContent>
                    <DialogTitle>
                        Enviar {loteTotal}{' '}
                        {loteTotal === 1 ? 'invitación' : 'invitaciones'}
                        {loteSistema ? ` de ${loteSistema.nombre}` : ''}
                    </DialogTitle>
                    <DialogDescription>
                        Cada persona recibe un correo para crear su contraseña.
                        El enlace vence en 24 horas, así que conviene enviarlas
                        cuando ya se les haya avisado que les llegará.
                        {dias(cola, cola.pendientes + loteTotal) > 1
                            ? ` Salen hasta ${cola.por_dia} cada 24 horas: terminan en unos ${dias(cola, cola.pendientes + loteTotal)} días.`
                            : null}
                    </DialogDescription>
                    {opcionesLote.length > 1 && !sistema ? (
                        <div className="grid gap-2">
                            <p className="text-sm text-ink-2">¿A quiénes?</p>
                            {[
                                { id: ALL, nombre: 'A todos', sin_invitar },
                                ...opcionesLote,
                            ].map((s) => (
                                <button
                                    key={s.id}
                                    type="button"
                                    onClick={() => setLote(s.id)}
                                    aria-pressed={s.id === lote}
                                    className="flex items-center justify-between rounded-sm border border-line px-3 py-2 text-left text-sm hover:bg-sunken aria-pressed:border-brand aria-pressed:bg-brand-soft"
                                >
                                    <span className="font-medium">
                                        {s.id === ALL
                                            ? 'Todos los sistemas'
                                            : `Solo ${s.nombre}`}
                                    </span>
                                    <span className="text-ink-3 tabular-nums">
                                        {s.sin_invitar}
                                    </span>
                                </button>
                            ))}
                        </div>
                    ) : null}
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="outline">Cancelar</Button>
                        </DialogClose>
                        <Button
                            disabled={procesando || loteTotal === 0}
                            onClick={() =>
                                invitar({
                                    todos: true,
                                    sistema: lote === ALL ? '' : (lote ?? ''),
                                })
                            }
                        >
                            <Send />
                            {procesando ? 'Enviando…' : `Enviar ${loteTotal}`}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </CuentasLayout>
    );
}
