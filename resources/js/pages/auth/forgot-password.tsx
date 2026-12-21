// Components
import { Form, Head } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <AuthLayout
            title="Recupera tu contraseña"
            description="Escribe tu correo de trabajo y te mandamos un enlace para crear una nueva."
        >
            <Head title="Recuperar contraseña" />

            {status && (
                <div className="mb-5 rounded-sm bg-done-soft px-3 py-2 text-sm text-done-ink">
                    {status}
                </div>
            )}

            <div className="space-y-6">
                <Form {...email.form()}>
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    Correo electrónico
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    autoComplete="off"
                                    autoFocus
                                    placeholder="nombre@empresa.com"
                                    className="h-12"
                                />

                                <InputError message={errors.email} />
                            </div>

                            <div className="mt-5">
                                <Button
                                    className="h-12 w-full"
                                    disabled={processing}
                                    data-test="email-password-reset-link-button"
                                >
                                    {processing && (
                                        <LoaderCircle className="h-4 w-4 animate-spin" />
                                    )}
                                    Enviar enlace
                                </Button>
                            </div>
                        </>
                    )}
                </Form>

                <div className="space-x-1 text-center text-sm text-ink-3">
                    <TextLink href={login()}>Volver a iniciar sesión</TextLink>
                </div>
            </div>
        </AuthLayout>
    );
}
