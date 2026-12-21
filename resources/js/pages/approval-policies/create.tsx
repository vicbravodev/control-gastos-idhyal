import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ApprovalPolicyController from '@/actions/App/Http/Controllers/ApprovalPolicies/ApprovalPolicyController';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import {
    NEW_STEP,
    PolicyFormBody,
    toPayload,
} from '@/pages/approval-policies/_form';
import type { Option, PolicyFormData } from '@/pages/approval-policies/_form';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Políticas de aprobación',
        href: ApprovalPolicyController.index.url(),
    },
    { title: 'Nueva', href: ApprovalPolicyController.create.url() },
];

export default function ApprovalPoliciesCreate({
    roles,
    departments,
    documentTypes,
    userSearchUrl,
}: {
    roles: Option[];
    departments: Option[];
    documentTypes: { value: string; label: string }[];
    userSearchUrl: string;
}) {
    const { data, setData, transform, post, processing, errors } =
        useForm<PolicyFormData>({
            document_type: documentTypes[0]?.value ?? '',
            name: '',
            version: 1,
            applies_to_kind: 'all',
            applies_to_id: '',
            applies_to_user_label: '',
            effective_from: '',
            effective_to: '',
            is_active: true,
            steps: [NEW_STEP],
        });
    transform(toPayload);

    function submit(e: FormEvent) {
        e.preventDefault();
        post(ApprovalPolicyController.store.url(), { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nueva política de aprobación" />
            <form onSubmit={submit} className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-col gap-1">
                    <span className="t-overline">Administración · Reglas</span>
                    <h1 className="t-h1">Nueva política de aprobación</h1>
                    <p className="text-ink-3">
                        Define a quién aplica y quién firma, paso a paso. A la
                        derecha ves cómo queda la cadena.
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
                            <Button variant="outline" asChild>
                                <Link
                                    href={ApprovalPolicyController.index.url()}
                                >
                                    Cancelar
                                </Link>
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Crear política
                            </Button>
                        </>
                    }
                />
            </form>
        </AppLayout>
    );
}
