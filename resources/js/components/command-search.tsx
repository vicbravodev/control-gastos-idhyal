import { router } from '@inertiajs/react';
import { ArrowRight, FileText, Search } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import { useNavigation } from '@/components/app-navigation';
import { Monto } from '@/components/monto';
import { StatusBadge } from '@/components/status-badge';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

type Hit = {
    id: number;
    folio: string | null;
    status: string;
    requested_amount_cents: number;
    concept_label: string;
    requester_name: string | null;
};

type Item =
    | { kind: 'page'; label: string; where: string; href: string }
    | { kind: 'request'; hit: Hit; href: string };

const norm = (s: string) =>
    s
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLowerCase();

/** Buscador de la barra: ⌘K o Ctrl+K abre; busca solicitudes por folio, persona o concepto, y páginas. */
export function CommandSearch({ variant }: { variant: 'bar' | 'icon' }) {
    const [open, setOpen] = useState(false);
    const [q, setQ] = useState('');
    const [hits, setHits] = useState<Hit[]>([]);
    const [active, setActive] = useState(0);
    const nav = useNavigation();

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                setOpen((o) => !o);
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, []);

    useEffect(() => {
        if (q.trim().length < 2) {
            return;
        }

        const ctrl = new AbortController();
        const t = setTimeout(() => {
            fetch(
                ExpenseRequestController.search.url({
                    query: { search: q.trim() },
                }),
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: ctrl.signal,
                },
            )
                .then((r) => r.json())
                .then((b: { data: Hit[] }) => setHits(b.data ?? []))
                .catch(() => {});
        }, 200);

        return () => {
            clearTimeout(t);
            ctrl.abort();
        };
    }, [q]);

    const pages = useMemo(
        () =>
            nav.sections.flatMap((s) => [
                { label: s.label, where: 'Sección', href: s.href },
                ...(s.tabs ?? []).map((l) => ({ ...l, where: s.label })),
                ...(s.groups ?? []).flatMap((g) =>
                    g.links.map((l) => ({ ...l, where: s.label })),
                ),
            ]),
        [nav.sections],
    );

    const query = norm(q.trim());
    const items: Item[] = [
        ...(query.length >= 2 ? hits : []).map((hit) => ({
            kind: 'request' as const,
            hit,
            href: ExpenseRequestController.show.url(hit.id),
        })),
        ...pages
            .filter((p) => query && norm(p.label).includes(query))
            .slice(0, 6)
            .map((p) => ({ kind: 'page' as const, ...p })),
    ];
    const go = (item: Item | undefined) => {
        if (!item) {
            return;
        }

        setOpen(false);
        setQ('');
        router.visit(item.href);
    };

    return (
        <>
            {variant === 'bar' ? (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="flex h-9 w-56 items-center gap-2 rounded-md border border-white/20 bg-white/10 px-2.5 text-sm text-white/70 hover:bg-white/15"
                >
                    <Search className="size-4" aria-hidden />
                    <span className="flex-1 text-left">
                        Buscar folio o persona
                    </span>
                    <kbd className="rounded-xs border border-white/25 px-1 text-[11px]">
                        ⌘K
                    </kbd>
                </button>
            ) : (
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    aria-label="Buscar"
                    className="grid size-10 place-items-center rounded-md text-white hover:bg-white/10"
                >
                    <Search className="size-5" aria-hidden />
                </button>
            )}
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="top-[12vh] translate-y-0 gap-0 overflow-hidden bg-sheet p-0 sm:max-w-xl [&>button:last-child]:hidden">
                    <DialogTitle className="sr-only">Buscar</DialogTitle>
                    <label className="flex items-center gap-2.5 border-b border-line px-4">
                        <Search className="size-5 text-ink-3" aria-hidden />
                        <input
                            autoFocus
                            value={q}
                            onChange={(e) => {
                                setQ(e.target.value);
                                setActive(0);
                            }}
                            onKeyDown={(e) => {
                                if (e.key === 'ArrowDown') {
                                    e.preventDefault();
                                    setActive((a) =>
                                        Math.min(a + 1, items.length - 1),
                                    );
                                } else if (e.key === 'ArrowUp') {
                                    e.preventDefault();
                                    setActive((a) => Math.max(a - 1, 0));
                                } else if (e.key === 'Enter') {
                                    e.preventDefault();
                                    go(items[active]);
                                }
                            }}
                            placeholder="Folio, persona, concepto o página"
                            aria-label="Buscar"
                            autoComplete="off"
                            spellCheck={false}
                            className="h-14 flex-1 bg-transparent text-base outline-none placeholder:text-ink-3"
                        />
                    </label>
                    <ul
                        className="max-h-[60vh] overflow-y-auto p-2"
                        role="listbox"
                    >
                        {items.map((item, i) => (
                            <li
                                key={item.href}
                                role="option"
                                aria-selected={i === active}
                            >
                                <button
                                    type="button"
                                    onMouseEnter={() => setActive(i)}
                                    onClick={() => go(item)}
                                    className={cn(
                                        'flex w-full items-center gap-3 rounded-sm px-3 py-2.5 text-left',
                                        i === active && 'bg-sunken',
                                    )}
                                >
                                    {item.kind === 'request' ? (
                                        <>
                                            <FileText
                                                className="size-4 shrink-0 text-ink-3"
                                                aria-hidden
                                            />
                                            <span className="min-w-0 flex-1">
                                                <span className="flex items-center gap-2">
                                                    <span className="t-folio">
                                                        {item.hit.folio ??
                                                            `#${item.hit.id}`}
                                                    </span>
                                                    <StatusBadge
                                                        status={item.hit.status}
                                                        size="sm"
                                                    />
                                                </span>
                                                <span className="block truncate text-[13px] text-ink-3">
                                                    {item.hit.requester_name} ·{' '}
                                                    {item.hit.concept_label}
                                                </span>
                                            </span>
                                            <Monto
                                                cents={
                                                    item.hit
                                                        .requested_amount_cents
                                                }
                                            />
                                        </>
                                    ) : (
                                        <>
                                            <ArrowRight
                                                className="size-4 shrink-0 text-ink-3"
                                                aria-hidden
                                            />
                                            <span className="flex-1">
                                                {item.label}
                                            </span>
                                            <span className="text-[13px] text-ink-3">
                                                {item.where}
                                            </span>
                                        </>
                                    )}
                                </button>
                            </li>
                        ))}
                        {items.length === 0 ? (
                            <li className="px-3 py-6 text-center text-sm text-ink-3">
                                {query.length < 2
                                    ? 'Escribe al menos dos letras o números.'
                                    : 'Sin resultados.'}
                            </li>
                        ) : null}
                    </ul>
                </DialogContent>
            </Dialog>
        </>
    );
}
