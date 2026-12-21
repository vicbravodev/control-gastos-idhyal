import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';

import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
    sistemas: string[];
    sistemas_nombres: string[];
};

type Page = {
    data: Usuario[];
    links: { url: string | null; label: string; active: boolean }[];
};

export default function UsuariosIndex({
    usuarios,
    q,
}: {
    usuarios: Page;
    q: string;
}) {
    const post = (u: Usuario, accion: string) =>
        router.post(
            `/usuarios/${u.id}/${accion}`,
            {},
            { preserveScroll: true },
        );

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

            <form method="get" className="max-w-sm">
                <Input
                    name="q"
                    defaultValue={q}
                    placeholder="Buscar por nombre o correo"
                />
            </form>

            <Table>
                <TableHeader>
                    <TableRow>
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
                                      : 'Invitado, sin contraseña'}
                            </TableCell>
                            <TableCell className="space-x-2 text-right whitespace-nowrap">
                                <Button variant="outline" size="sm" asChild>
                                    <a href={`/usuarios/${u.id}`}>Editar</a>
                                </Button>
                                {u.activo && !u.tiene_contrasena && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => post(u, 'invitacion')}
                                    >
                                        Reenviar invitación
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
