import { useState } from 'react';
import { formatDateTime } from '@/lib/dates';
import type { DocumentTimelineRow } from './types';

const SHOWN = 6;

/** Bitácora abierta: fecha a la izquierda, quién hizo qué a la derecha. */
export default function DocumentTimelineCard({
    timeline,
}: {
    timeline: DocumentTimelineRow[];
}) {
    const [all, setAll] = useState(false);

    if (timeline.length === 0) {
        return null;
    }

    const rows = all ? timeline : timeline.slice(0, SHOWN);

    return (
        <section className="overflow-hidden rounded-md border border-line bg-sheet">
            <header className="flex items-center justify-between border-b border-line px-5 py-3">
                <h2 className="t-h4">Bitácora</h2>
                <span className="text-[13px] text-ink-3">
                    {timeline.length === 1
                        ? '1 movimiento'
                        : `${timeline.length} movimientos`}
                </span>
            </header>
            <ol className="divide-y divide-line px-5">
                {rows.map((row) => (
                    <li
                        key={row.id}
                        className="grid grid-cols-[92px_minmax(0,1fr)] gap-3 py-2.5 text-sm"
                    >
                        <span className="text-[13px] text-ink-3 tabular-nums">
                            {formatDateTime(row.occurred_at)}
                        </span>
                        <span>
                            <span className="text-ink">{row.label}</span>
                            <span className="text-ink-3">
                                {' '}
                                · {row.actor_name}
                            </span>
                            {row.note ? (
                                <span className="mt-1 block rounded-sm bg-sunken px-2 py-1 text-[13px] whitespace-pre-wrap text-ink-2">
                                    {row.note}
                                </span>
                            ) : null}
                        </span>
                    </li>
                ))}
            </ol>
            {timeline.length > SHOWN ? (
                <button
                    type="button"
                    onClick={() => setAll((v) => !v)}
                    className="w-full border-t border-line px-5 py-2.5 text-left text-sm font-medium text-brand hover:bg-sunken"
                >
                    {all ? 'Ver menos' : `Ver los ${timeline.length}`}
                </button>
            ) : null}
        </section>
    );
}
