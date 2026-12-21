import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import StaffUserController from '@/actions/App/Http/Controllers/Admin/StaffUserController';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { NONE, toPayload, UserFormBody } from '@/pages/admin/users/_form';
import type { UserData, UserOptions } from '@/pages/admin/users/_form';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Usuarios', href: StaffUserController.index.url() },
    { title: 'Nuevo', href: StaffUserController.create.url() },
];

export default function AdminUsersCreate(options: UserOptions) {
    const { data, setData, post, processing, errors, transform } =
        useForm<UserData>({
            name: '',
            email: '',
            username: '',
            phone: '',
            gender: NONE,
            hire_date: '',
            role_id: NONE,
            region_id: NONE,
            state_id: NONE,
            department_id: NONE,
            password: '',
            password_confirmation: '',
        });

    function submit(e: FormEvent) {
        e.preventDefault();
        transform(toPayload);
        post(StaffUserController.store.url(), { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nuevo usuario" />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">
                        Administración · Personas
                    </span>
                    <h1 className="t-h1">Nuevo usuario</h1>
                    <p className="text-ink-3">
                        La persona entra con su correo y la contraseña inicial
                        que definas aquí.
                    </p>
                </div>
                <UserFormBody
                    data={data}
                    setData={setData}
                    errors={errors}
                    options={options}
                    withPassword
                    actions={
                        <>
                            <Button variant="outline" asChild>
                                <Link href={StaffUserController.index.url()}>
                                    Cancelar
                                </Link>
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Crear usuario
                            </Button>
                        </>
                    }
                />
            </form>
        </AppLayout>
    );
}
