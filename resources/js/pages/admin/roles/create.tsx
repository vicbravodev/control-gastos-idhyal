import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import type { PermissionGroup } from '@/components/permission-matrix';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { RoleFormSheet } from '@/pages/admin/roles/_form';
import type { RoleData } from '@/pages/admin/roles/_form';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Roles', href: RoleController.index.url() },
    { title: 'Nuevo', href: RoleController.create.url() },
];

export default function AdminRolesCreate({
    permissions,
}: {
    permissions: PermissionGroup;
}) {
    const { data, setData, post, processing, errors } = useForm<RoleData>({
        slug: '',
        name: '',
        description: '',
        permission_ids: [],
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(RoleController.store.url(), { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nuevo rol" />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">
                        Administración · Personas
                    </span>
                    <h1 className="t-h1">Nuevo rol</h1>
                    <p className="text-ink-3">
                        Un rol es un paquete de permisos. Después lo asignas en
                        Usuarios.
                    </p>
                </div>
                <RoleFormSheet
                    overline="Nuevo rol"
                    title={data.name || 'Sin nombre'}
                    data={data}
                    setData={setData}
                    errors={errors}
                    permissions={permissions}
                    slugLocked={false}
                    footer={
                        <span className="ms-auto flex gap-2">
                            <Button variant="outline" asChild>
                                <Link href={RoleController.index.url()}>
                                    Cancelar
                                </Link>
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Crear rol
                            </Button>
                        </span>
                    }
                />
            </form>
        </AppLayout>
    );
}
