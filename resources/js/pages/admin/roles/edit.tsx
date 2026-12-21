import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import ConfirmationDialog from '@/components/confirmation-dialog';
import type { PermissionGroup } from '@/components/permission-matrix';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { RoleFormSheet } from '@/pages/admin/roles/_form';
import type { RoleData } from '@/pages/admin/roles/_form';
import type { BreadcrumbItem } from '@/types';

type RolePayload = {
    id: number;
    slug: string;
    name: string;
    description: string | null;
    permission_ids: number[];
    users_count: number;
};

const usuarios = (n: number) => `${n} ${n === 1 ? 'usuario' : 'usuarios'}`;

export default function AdminRolesEdit({
    role,
    permissions,
    can,
}: {
    role: RolePayload;
    permissions: PermissionGroup;
    can: { delete: boolean };
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Roles', href: RoleController.index.url() },
        { title: role.name, href: RoleController.edit.url(role.id) },
    ];
    const { data, setData, patch, processing, errors } = useForm<RoleData>({
        slug: role.slug,
        name: role.name,
        description: role.description ?? '',
        permission_ids: role.permission_ids,
    });
    const [confirming, setConfirming] = useState(false);
    const [deleting, setDeleting] = useState(false);

    function submit(e: FormEvent) {
        e.preventDefault();
        patch(RoleController.update.url(role.id), { preserveScroll: true });
    }

    const blocked =
        role.users_count > 0
            ? `Tiene ${usuarios(role.users_count)}: reasígnalos antes de eliminar.`
            : 'Lo usa una política de aprobación: quítalo de ahí antes de eliminar.';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Editar rol — ${role.name}`} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">
                        Administración · Personas
                    </span>
                    <h1 className="t-h1">{role.name}</h1>
                    <p className="text-ink-3">
                        Lo que cambies aquí aplica en el acto a todas las
                        personas con este rol.
                    </p>
                </div>
                <RoleFormSheet
                    overline="Editar rol"
                    title={role.name}
                    aside={`${usuarios(role.users_count)} con este rol`}
                    data={data}
                    setData={setData}
                    errors={errors}
                    permissions={permissions}
                    slugLocked
                    footer={
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                className="text-danger-ink"
                                disabled={!can.delete}
                                onClick={() => setConfirming(true)}
                            >
                                Eliminar rol
                            </Button>
                            {!can.delete ? (
                                <span className="text-[13px] text-ink-3">
                                    {blocked}
                                </span>
                            ) : null}
                            <span className="ms-auto flex gap-2">
                                <Button variant="outline" asChild>
                                    <Link href={RoleController.index.url()}>
                                        Cancelar
                                    </Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    Guardar cambios
                                </Button>
                            </span>
                        </>
                    }
                />
            </form>
            <ConfirmationDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={`¿Eliminar el rol ${role.name}?`}
                description="Nadie lo tiene asignado. Esta acción no se puede deshacer."
                confirmLabel="Eliminar rol"
                variant="destructive"
                processing={deleting}
                onConfirm={() => {
                    setDeleting(true);
                    router.delete(RoleController.destroy.url(role.id), {
                        onFinish: () => {
                            setDeleting(false);
                            setConfirming(false);
                        },
                    });
                }}
            />
        </AppLayout>
    );
}
