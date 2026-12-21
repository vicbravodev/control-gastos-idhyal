import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import ApprovalPolicyController from '@/actions/App/Http/Controllers/ApprovalPolicies/ApprovalPolicyController';
import { centsToPesos } from '@/components/approval-policies/step-amount-field';
import ConfirmationDialog from '@/components/confirmation-dialog';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { PolicyFormBody, toPayload } from '@/pages/approval-policies/_form';
import type {
    AppliesToType,
    Option,
    PolicyFormData,
    StepData,
} from '@/pages/approval-policies/_form';
import type { BreadcrumbItem } from '@/types';

type PolicyData = {
    id: number;
    document_type: string;
    name: string;
    version: number;
    applies_to_type: string | null;
    applies_to_id: number | null;
    applies_to_label: string | null;
    effective_from: string | null;
    effective_to: string | null;
    is_active: boolean;
    steps: {
        approver_type: string;
        approver_id: number;
        approver_label: string;
        step_mode: string;
        min_amount_cents: number | null;
    }[];
};

export default function ApprovalPoliciesEdit({
    policy,
    roles,
    departments,
    documentTypes,
    userSearchUrl,
    can,
}: {
    policy: PolicyData;
    roles: Option[];
    departments: Option[];
    documentTypes: { value: string; label: string }[];
    userSearchUrl: string;
    can: { delete: boolean };
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Políticas de aprobación',
            href: ApprovalPolicyController.index.url(),
        },
        {
            title: policy.name,
            href: ApprovalPolicyController.edit.url(policy.id),
        },
    ];
    const { data, setData, transform, patch, processing, errors } =
        useForm<PolicyFormData>({
            document_type: policy.document_type,
            name: policy.name,
            version: policy.version,
            applies_to_kind: (policy.applies_to_type ?? 'all') as AppliesToType,
            applies_to_id:
                policy.applies_to_id !== null
                    ? String(policy.applies_to_id)
                    : '',
            applies_to_user_label: policy.applies_to_label ?? '',
            effective_from: policy.effective_from ?? '',
            effective_to: policy.effective_to ?? '',
            is_active: policy.is_active,
            steps: policy.steps.map((s) => ({
                approver_type: s.approver_type as StepData['approver_type'],
                approver_id: String(s.approver_id),
                approver_label: s.approver_label,
                step_mode: s.step_mode,
                min_amount: centsToPesos(s.min_amount_cents),
            })),
        });
    transform(toPayload);
    const [confirming, setConfirming] = useState(false);
    const [deleting, setDeleting] = useState(false);

    function submit(e: FormEvent) {
        e.preventDefault();
        patch(ApprovalPolicyController.update.url(policy.id), {
            preserveScroll: true,
        });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Editar política — ${policy.name}`} />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">
                        Administración · Reglas · POL-{policy.id}
                    </span>
                    <h1 className="t-h1">{policy.name}</h1>
                    <p className="text-ink-3">
                        Los cambios aplican a las solicitudes nuevas; las que ya
                        están en trámite conservan su cadena.
                    </p>
                </div>
                <PolicyFormBody
                    data={data}
                    setData={setData}
                    errors={errors}
                    roles={roles}
                    departments={departments}
                    documentTypes={documentTypes}
                    userSearchUrl={userSearchUrl}
                    actions={
                        <>
                            {can.delete ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="me-auto text-danger-ink"
                                    onClick={() => setConfirming(true)}
                                >
                                    Eliminar política
                                </Button>
                            ) : null}
                            <Button variant="outline" asChild>
                                <Link
                                    href={ApprovalPolicyController.index.url()}
                                >
                                    Cancelar
                                </Link>
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Guardar cambios
                            </Button>
                        </>
                    }
                />
            </form>
            <ConfirmationDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={`¿Eliminar la política ${policy.name}?`}
                description="Las solicitudes que ya la usaron conservan su cadena. Esta acción no se puede deshacer."
                confirmLabel="Eliminar política"
                variant="destructive"
                processing={deleting}
                onConfirm={() => {
                    setDeleting(true);
                    router.delete(
                        ApprovalPolicyController.destroy.url(policy.id),
                        {
                            onFinish: () => {
                                setDeleting(false);
                                setConfirming(false);
                            },
                        },
                    );
                }}
            />
        </AppLayout>
    );
}
