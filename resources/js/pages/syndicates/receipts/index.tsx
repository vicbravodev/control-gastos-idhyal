import { Head, Link, router, useForm } from '@inertiajs/react';
import { FileDown } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import CompanyController from '@/actions/App/Http/Controllers/Syndicates/CompanyController';
import SyndicateReceiptController from '@/actions/App/Http/Controllers/Syndicates/SyndicateReceiptController';
import InputError from '@/components/input-error';
import { PaginationNav } from '@/components/pagination-nav';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDate, formatDateTime } from '@/lib/dates';
import { formatCentsMx } from '@/lib/money';

type ReceiptRow = {
    id: number;
    folio: number;
    syndicate: string;
    company: string;
    amount_cents: number;
    concept: string;
    issued_on: string;
    issued_by: string;
    cancelled_at: string | null;
    cancelled_by: string | null;
    cancellation_reason: string | null;
};

type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
};

function CancelDialog({
    receipt,
    onClose,
}: {
    receipt: ReceiptRow | null;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        reason: '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();

        if (!receipt) {
            return;
        }

        post(SyndicateReceiptController.cancel.url(receipt.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    }

    return (
        <Dialog open={receipt !== null} onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>
                            Cancelar el recibo {receipt?.syndicate}{' '}
                            {receipt?.folio}
                        </DialogTitle>
                        <DialogDescription>
                            No se borra: queda en la lista y en su PDF como
                            cancelado, con el motivo. Su folio no se reutiliza.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-2">
                        <Label htmlFor="reason">Motivo</Label>
                        <Textarea
                            id="reason"
                            rows={3}
                            value={data.reason}
                            onChange={(e) => setData('reason', e.target.value)}
                            required
                        />
                        <InputError message={errors.reason} />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Volver
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={processing}
                        >
                            Cancelar recibo
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function SyndicateReceipts({
    receipts,
    filters,
    canCancel,
    canIssue,
    hasSyndicates,
}: {
    receipts: Paginated<ReceiptRow>;
    filters: { search: string };
    canCancel: boolean;
    canIssue: boolean;
    hasSyndicates: boolean;
}) {
    const [search, setSearch] = useState(filters.search);
    const [toCancel, setToCancel] = useState<ReceiptRow | null>(null);

    function find(e: FormEvent) {
        e.preventDefault();
        router.get(
            SyndicateReceiptController.index.url(),
            search ? { search } : {},
            { preserveState: true },
        );
    }

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Recibos',
                    href: SyndicateReceiptController.index.url(),
                },
            ]}
        >
            <Head title="Recibos" />
            <div className="flex flex-col gap-6 p-4 sm:p-6">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <span className="t-overline">Recibos</span>
                        <h1 className="t-h1">Recibos sindicales</h1>
                        <p className="text-ink-3">
                            Dinero que cada sindicato ya recibió de una empresa
                            afiliada. Solo ves los de tus sindicatos.
                        </p>
                    </div>
                    {canIssue ? (
                        <div className="flex gap-2">
                            <Button variant="outline" asChild>
                                <Link href={CompanyController.index.url()}>
                                    Empresas
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link
                                    href={SyndicateReceiptController.create.url()}
                                >
                                    Nuevo recibo
                                </Link>
                            </Button>
                        </div>
                    ) : null}
                </div>

                {!hasSyndicates ? (
                    <p className="rounded-md border border-line bg-sheet p-5 text-ink-2">
                        Aún no tienes sindicatos asignados. Pídele al
                        administrador que te dé acceso a los tuyos.
                    </p>
                ) : (
                    <section className="overflow-x-auto rounded-md border border-line bg-sheet">
                        <form
                            onSubmit={find}
                            className="border-b border-line px-5 py-3"
                        >
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Buscar por empresa"
                                aria-label="Buscar por empresa"
                                className="max-w-xs"
                            />
                        </form>
                        <table className="w-full min-w-[760px] text-sm">
                            <thead className="bg-sunken text-left">
                                <tr className="t-overline">
                                    <th className="px-5 py-2.5 font-medium">
                                        Folio
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Empresa
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Fecha
                                    </th>
                                    <th className="px-3 py-2.5 text-right font-medium">
                                        Cantidad
                                    </th>
                                    <th className="px-5 py-2.5 text-right font-medium">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {receipts.data.map((r) => {
                                    const cancelled = r.cancelled_at !== null;

                                    return (
                                        <tr
                                            key={r.id}
                                            className="align-top hover:bg-paper"
                                        >
                                            <td className="px-5 py-3">
                                                <span className="block font-mono font-medium">
                                                    {r.folio}
                                                </span>
                                                <span className="block text-xs text-ink-3">
                                                    {r.syndicate}
                                                </span>
                                            </td>
                                            <td className="px-3 py-3">
                                                <span className="block font-medium">
                                                    {r.company}
                                                </span>
                                                <span className="line-clamp-1 block text-xs text-ink-3">
                                                    {r.concept}
                                                </span>
                                                {cancelled ? (
                                                    <span className="mt-1 block text-xs text-danger-ink">
                                                        Cancelado el{' '}
                                                        {formatDateTime(
                                                            r.cancelled_at,
                                                        )}{' '}
                                                        por {r.cancelled_by}:{' '}
                                                        {r.cancellation_reason}
                                                    </span>
                                                ) : null}
                                            </td>
                                            <td className="px-3 py-3 whitespace-nowrap">
                                                {formatDate(r.issued_on)}
                                            </td>
                                            <td
                                                className={`px-3 py-3 text-right tabular-nums ${cancelled ? 'text-ink-3 line-through' : ''}`}
                                            >
                                                {formatCentsMx(r.amount_cents)}
                                            </td>
                                            <td className="px-5 py-3">
                                                <span className="flex justify-end gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        asChild
                                                    >
                                                        <a
                                                            href={SyndicateReceiptController.pdf.url(
                                                                r.id,
                                                            )}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                        >
                                                            <FileDown /> PDF
                                                        </a>
                                                    </Button>
                                                    {canCancel && !cancelled ? (
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            className="text-danger-ink"
                                                            onClick={() =>
                                                                setToCancel(r)
                                                            }
                                                        >
                                                            Cancelar
                                                        </Button>
                                                    ) : null}
                                                </span>
                                            </td>
                                        </tr>
                                    );
                                })}
                                {receipts.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="px-5 py-10 text-center text-ink-3"
                                        >
                                            Sin recibos.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                        <div className="px-5 pb-4">
                            <PaginationNav
                                links={receipts.links}
                                currentPage={receipts.current_page}
                                lastPage={receipts.last_page}
                            />
                        </div>
                    </section>
                )}
            </div>
            <CancelDialog
                receipt={toCancel}
                onClose={() => setToCancel(null)}
            />
        </AppLayout>
    );
}
