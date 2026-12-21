import { useForm } from '@inertiajs/react';

import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import CuentasLayout from '@/layouts/cuentas-layout';

import type { Usuario } from './index';

export default function UsuarioForm({
    usuario,
    sistemas,
}: {
    usuario: Usuario | null;
    sistemas: { id: string; nombre: string }[];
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
        </CuentasLayout>
    );
}
