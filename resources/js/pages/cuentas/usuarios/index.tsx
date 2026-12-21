import { router } from '@inertiajs/react';
import { Plus, Send } from 'lucide-react';
import { useState } from 'react';

import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import CuentasLayout from '@/layouts/cuentas-layout';

export type Usuario = {
    id: number;
    nombre: string;
    correo: string;
    is_admin: boolean;
    activo: boolean;
    tiene_contrasena: boolean;
    invitado: boolean;
    sistemas: string[];
    sistemas_nombres: string[];
};

type Page = {
    data: Usuario[];
    links: { url: string | null; label: string; active: boolean }[];
};

const ESTADOS = [
    ['', 'Todos'],
    ['sin_invitar', 'Sin invitar'],
    ['invitado', 'Invitado, sin contraseña'],
    ['activo', 'Activo'],
    ['baja', 'Dado de baja'],
];

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs';

export default function UsuariosIndex({
    usuarios,
    q,
    estado,
    sistema,
    sistemas,
    sin_invitar,
}: {
    usuarios: Page;
    q: string;
    estado: string;
    sistema: string;
    sistemas: { id: string; nombre: string }[];
    sin_invitar: number;
}) {
    const [seleccion, setSeleccion] = useState<number[]>([]);

    const post = (u: Usuario, accion: string) =>
        router.post(
            `/usuarios/${u.id}/${accion}`,
            {},
            { preserveScroll: true },
        );

    const invitar = (datos: {
        todos?: boolean;
        sistema?: string;
        ids?: number[];
    }) =>
        router.post('/usuarios/invitaciones', datos, {
            preserveScroll: true,
            onSuccess: () => setSeleccion([]),
        });

    const nombreSistema = sistemas.find((s) => s.id === sistema)?.nombre;

    return (
        <CuentasLayout title="Usuarios">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <Heading
                    title="Usuarios"
                    description="Quién existe y a qué sistema entra. El rol y la región se asignan en cada sistema."
                />
                <Button asChild>
                    <a href="/usuarios/nuevo">
                        <Plus /> Nueva persona
                    </a>
                </Button>
            </div>

            <form method="get" className="flex flex-wrap items-center gap-2">
                <Input
                    name="q"
                    defaultValue={q}
                    placeholder="Buscar por nombre o correo"
                    className="max-w-sm"
                />
                <select
                    name="estado"
                    defaultValue={estado}
                    aria-label="Estado"
                    className={selectClass}
                    onChange={(e) => e.currentTarget.form?.requestSubmit()}
                >
                    {ESTADOS.map(([valor, texto]) => (
                        <option key={valor} value={valor}>
                            {texto}
                        </option>
                    ))}
                </select>
                <select
                    name="sistema"
                    defaultValue={sistema}
                    aria-label="Sistema"
                    className={selectClass}
                    onChange={(e) => e.currentTarget.form?.requestSubmit()}
                >
                    <option value="">Todos los sistemas</option>
                    {sistemas.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.nombre}
                        </option>
                    ))}
                </select>
            </form>

            <div className="flex flex-wrap items-center gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    disabled={sin_invitar === 0}
                    onClick={() =>
                        confirm(
                            `¿Mandar la invitación a ${sin_invitar} ${sin_invitar === 1 ? 'persona' : 'personas'} que aún no la reciben${nombreSistema ? ` en ${nombreSistema}` : ''}? El enlace vence en 24 horas.`,
                        ) && invitar({ todos: true, sistema })
                    }
                >
                    <Send /> Invitar a los sin invitar ({sin_invitar})
                </Button>
                {seleccion.length > 0 && (
                    <Button
                        size="sm"
                        onClick={() =>
                            confirm(
                                `¿Mandar (o reenviar) la invitación a ${seleccion.length} ${seleccion.length === 1 ? 'persona' : 'personas'}?`,
                            ) && invitar({ ids: seleccion })
                        }
                    >
                        <Send /> Invitar seleccionados ({seleccion.length})
                    </Button>
                )}
            </div>

            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead className="w-8" />
                        <TableHead>Persona</TableHead>
                        <TableHead>Sistemas</TableHead>
                        <TableHead>Estado</TableHead>
                        <TableHead className="text-right">Acciones</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {usuarios.data.map((u) => (
                        <TableRow
                            key={u.id}
                            className={u.activo ? '' : 'opacity-60'}
                        >
                            <TableCell>
                                {u.activo &&
                                    !u.tiene_contrasena &&
                                    u.sistemas.length > 0 && (
                                        <Checkbox
                                            aria-label={`Seleccionar a ${u.nombre}`}
                                            checked={seleccion.includes(u.id)}
                                            onCheckedChange={(v) =>
                                                setSeleccion((s) =>
                                                    v
                                                        ? [...s, u.id]
                                                        : s.filter(
                                                              (id) =>
                                                                  id !== u.id,
                                                          ),
                                                )
                                            }
                                        />
                                    )}
                            </TableCell>
                            <TableCell>
                                <div className="font-medium">
                                    {u.nombre}{' '}
                                    {u.is_admin && (
                                        <Badge variant="secondary">Admin</Badge>
                                    )}
                                </div>
                                <div className="text-sm text-muted-foreground">
                                    {u.correo}
                                </div>
                            </TableCell>
                            <TableCell className="text-sm">
                                {u.sistemas_nombres.join(', ') || '—'}
                            </TableCell>
                            <TableCell className="text-sm">
                                {!u.activo
                                    ? 'Dado de baja'
                                    : u.tiene_contrasena
                                      ? 'Activo'
                                      : u.invitado
                                        ? 'Invitado, sin contraseña'
                                        : 'Sin invitar'}
                            </TableCell>
                            <TableCell className="space-x-2 text-right whitespace-nowrap">
                                <Button variant="outline" size="sm" asChild>
                                    <a href={`/usuarios/${u.id}`}>Editar</a>
                                </Button>
                                {u.activo &&
                                    !u.tiene_contrasena &&
                                    u.sistemas.length > 0 && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                post(u, 'invitacion')
                                            }
                                        >
                                            {u.invitado
                                                ? 'Reenviar invitación'
                                                : 'Invitar'}
                                        </Button>
                                    )}
                                {u.activo ? (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            confirm(
                                                `¿Dar de baja a ${u.nombre}? Sale de todos los sistemas; su historial se queda.`,
                                            ) && post(u, 'baja')
                                        }
                                    >
                                        Dar de baja
                                    </Button>
                                ) : (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => post(u, 'alta')}
                                    >
                                        Reactivar
                                    </Button>
                                )}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>

            {usuarios.links.length > 3 && (
                <nav className="flex flex-wrap gap-1 text-sm">
                    {usuarios.links.map((l, i) =>
                        l.url ? (
                            <a
                                key={i}
                                href={l.url}
                                className={`rounded px-3 py-1 ${l.active ? 'bg-muted font-medium' : 'hover:bg-muted'}`}
                                dangerouslySetInnerHTML={{ __html: l.label }}
                            />
                        ) : null,
                    )}
                </nav>
            )}
        </CuentasLayout>
    );
}
