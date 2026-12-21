import { Form } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useRef, useState } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import SettingsLayout, { Hoja } from '@/layouts/settings/layout';
import { disable, enable } from '@/routes/two-factor';

type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
    /** Con cuentas: dónde se activa la verificación en dos pasos. */
    twoFactorUrl?: string;
};

export default function Security({
    canManageTwoFactor = false,
    requiresConfirmation = false,
    twoFactorEnabled = false,
    twoFactorUrl,
}: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    const {
        qrCodeSvg,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const [showSetupModal, setShowSetupModal] = useState<boolean>(false);

    return (
        <SettingsLayout
            title="Seguridad"
            description="Tu contraseña y la verificación en dos pasos."
        >
            <Form
                {...SecurityController.update.form()}
                options={{ preserveScroll: true }}
                resetOnError={[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]}
                resetOnSuccess
                onError={(errors) => {
                    if (errors.password) {
                        passwordInput.current?.focus();
                    }

                    if (errors.current_password) {
                        currentPasswordInput.current?.focus();
                    }
                }}
            >
                {({ errors, processing, recentlySuccessful }) => (
                    <Hoja
                        title="Contraseña"
                        footer={
                            <>
                                {recentlySuccessful ? (
                                    <span className="text-sm text-done-ink">
                                        Guardada
                                    </span>
                                ) : null}
                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                >
                                    Guardar contraseña
                                </Button>
                            </>
                        }
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2 sm:col-span-2">
                                <Label htmlFor="current_password">
                                    Contraseña actual
                                </Label>
                                <PasswordInput
                                    id="current_password"
                                    ref={currentPasswordInput}
                                    name="current_password"
                                    autoComplete="current-password"
                                />
                                <InputError message={errors.current_password} />
                            </div>
                            <div className="grid content-start gap-2">
                                <Label htmlFor="password">
                                    Nueva contraseña
                                </Label>
                                <PasswordInput
                                    id="password"
                                    ref={passwordInput}
                                    name="password"
                                    autoComplete="new-password"
                                />
                                <InputError message={errors.password} />
                            </div>
                            <div className="grid content-start gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirmar contraseña
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    autoComplete="new-password"
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>
                            <p className="text-xs text-ink-3 sm:col-span-2">
                                Larga y difícil de adivinar; no la repitas en
                                otros sitios.
                            </p>
                        </div>
                    </Hoja>
                )}
            </Form>

            {twoFactorUrl ? (
                <Hoja
                    title="Verificación en dos pasos"
                    footer={
                        <Button asChild variant="outline">
                            <a href={twoFactorUrl}>Configurar en Cuentas</a>
                        </Button>
                    }
                >
                    <p className="text-sm text-ink-2">
                        Tu contraseña y la verificación en dos pasos son las
                        mismas en todos los sistemas a los que entras.
                    </p>
                </Hoja>
            ) : null}

            {canManageTwoFactor ? (
                <Hoja
                    title="Verificación en dos pasos"
                    aside={
                        <span
                            className={
                                twoFactorEnabled
                                    ? 'rounded-xs bg-done-soft px-1.5 py-0.5 text-xs font-medium text-done-ink'
                                    : 'rounded-xs bg-sunken px-1.5 py-0.5 text-xs font-medium text-ink-3'
                            }
                        >
                            {twoFactorEnabled ? 'Activada' : 'Apagada'}
                        </span>
                    }
                    footer={
                        twoFactorEnabled ? (
                            <>
                                <span className="me-auto text-sm text-ink-3">
                                    Si la desactivas, entras solo con tu
                                    contraseña.
                                </span>
                                <Form {...disable.form()}>
                                    {({ processing }) => (
                                        <Button
                                            variant="outline"
                                            className="text-danger-ink"
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Desactivar
                                        </Button>
                                    )}
                                </Form>
                            </>
                        ) : hasSetupData ? (
                            <Button onClick={() => setShowSetupModal(true)}>
                                <ShieldCheck />
                                Continuar configuración
                            </Button>
                        ) : (
                            <Form
                                {...enable.form()}
                                onSuccess={() => setShowSetupModal(true)}
                            >
                                {({ processing }) => (
                                    <Button type="submit" disabled={processing}>
                                        Activar
                                    </Button>
                                )}
                            </Form>
                        )
                    }
                >
                    <p className="text-sm text-ink-2">
                        {twoFactorEnabled
                            ? 'Al iniciar sesión, además de tu contraseña te pedimos un código de 6 dígitos de la app autenticadora de tu teléfono.'
                            : 'Si la activas, al iniciar sesión te pediremos también un código de 6 dígitos de una app autenticadora en tu teléfono.'}
                    </p>
                    {twoFactorEnabled ? (
                        <TwoFactorRecoveryCodes
                            recoveryCodesList={recoveryCodesList}
                            fetchRecoveryCodes={fetchRecoveryCodes}
                            errors={errors}
                        />
                    ) : null}
                    <TwoFactorSetupModal
                        isOpen={showSetupModal}
                        onClose={() => setShowSetupModal(false)}
                        requiresConfirmation={requiresConfirmation}
                        twoFactorEnabled={twoFactorEnabled}
                        qrCodeSvg={qrCodeSvg}
                        manualSetupKey={manualSetupKey}
                        clearSetupData={clearSetupData}
                        fetchSetupData={fetchSetupData}
                        errors={errors}
                    />
                </Hoja>
            ) : null}
        </SettingsLayout>
    );
}
