import { Form, Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import StaffUserController from '@/actions/App/Http/Controllers/Admin/StaffUserController';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Hoja } from '@/layouts/settings/layout';
import { formatDate } from '@/lib/dates';
import { NONE, toPayload, UserFormBody } from '@/pages/admin/users/_form';
import type { UserData, UserOptions } from '@/pages/admin/users/_form';
import type { BreadcrumbItem } from '@/types';

type UserPayload = {
    id: number;
    name: string;
    email: string;
    username: string | null;
    phone: string | null;
    gender: string | null;
    role_id: number | null;
    region_id: number | null;
    state_id: number | null;
    department_id: number | null;
    hire_date: string | null;
    deactivated_at: string | null;
};

const str = (v: number | null) => (v != null ? String(v) : NONE);

export default function AdminUsersEdit({
    user,
    isSelf,
    syndicateIds,
    ...options
}: UserOptions & {
    user: UserPayload;
    isSelf: boolean;
    syndicateIds: number[];
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Usuarios', href: StaffUserController.index.url() },
        { title: user.name, href: StaffUserController.edit.url(user.id) },
    ];
    const { data, setData, patch, processing, errors, transform } =
        useForm<UserData>({
            name: user.name,
            email: user.email,
            username: user.username ?? '',
            phone: user.phone ?? '',
            gender: user.gender ?? NONE,
            hire_date: user.hire_date ?? '',
            role_id: str(user.role_id),
            region_id: str(user.region_id),
            state_id: str(user.state_id),
            department_id: str(user.department_id),
            ...(options.syndicates ? { syndicate_ids: syndicateIds } : {}),
        });

    function submit(e: FormEvent) {
        e.preventDefault();
        transform(toPayload);
        patch(StaffUserController.update.url(user.id), {
            preserveScroll: true,
        });
    }

    const cuentasUrl = usePage().props.cuentas?.url;

    // Con cuentas, el acceso a este sistema se da y se quita allá.
    const baja = cuentasUrl ? (
        <Hoja title="Acceso">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-ink-2">
                    {user.deactivated_at
                        ? `Sin acceso desde el ${formatDate(user.deactivated_at)}. Sus solicitudes, firmas y recibos se conservan.`
                        : 'Nombre, correo, contraseña y acceso a este sistema se manejan en cuentas.'}
                </p>
                <Button variant="outline" asChild>
                    <a
                        href={`${cuentasUrl}usuarios?q=${encodeURIComponent(user.email)}`}
                    >
                        Administrar accesos
                    </a>
                </Button>
            </div>
        </Hoja>
    ) : user.deactivated_at ? (
        <Hoja title="Dado de baja">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-ink-2">
                    Desde el {formatDate(user.deactivated_at)} no puede entrar.
                    Sus solicitudes, firmas y recibos se conservan.
                </p>
                <Form
                    {...StaffUserController.reactivate.form(user.id)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing: p }) => (
                        <Button type="submit" variant="outline" disabled={p}>
                            Reactivar
                        </Button>
                    )}
                </Form>
            </div>
        </Hoja>
    ) : isSelf ? null : (
        <Hoja title="Dar de baja">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-ink-2">
                    Deja de poder entrar. No se borra nada: sus solicitudes,
                    firmas y recibos se conservan, y se puede reactivar.
                </p>
                <Form
                    {...StaffUserController.deactivate.form(user.id)}
                    options={{ preserveScroll: true }}
                    onBefore={() =>
                        confirm(
                            `¿Dar de baja a ${user.name}? Ya no podrá entrar.`,
                        )
                    }
                >
                    {({ processing: p }) => (
                        <Button
                            type="submit"
                            variant="outline"
                            className="text-danger-ink"
                            disabled={p}
                        >
                            Dar de baja
                        </Button>
                    )}
                </Form>
            </div>
        </Hoja>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Editar a ${user.name}`} />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">
                        Administración · Personas
                    </span>
                    <h1 className="t-h1">{user.name}</h1>
                    <p className="text-ink-3">{user.email}</p>
                </div>
                <form onSubmit={submit}>
                    <UserFormBody
                        data={data}
                        setData={setData}
                        errors={errors}
                        options={options}
                        withPassword={false}
                        actions={
                            <>
                                <Button variant="outline" asChild>
                                    <Link
                                        href={StaffUserController.index.url()}
                                    >
                                        Volver
                                    </Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    Guardar cambios
                                </Button>
                            </>
                        }
                    />
                </form>
                {/* Fuera del formulario de datos: un form no puede ir dentro de otro. */}
                <div className="lg:w-[calc(100%-324px)]">{baja}</div>
            </div>
        </AppLayout>
    );
}
