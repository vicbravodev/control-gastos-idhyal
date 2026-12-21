import { format, parse } from 'date-fns';
import { es } from 'date-fns/locale';
import { X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { formatDate } from '@/lib/dates';

/** Guarda las fechas como JSON ["AAAA-MM-DD", ...]; el usuario solo ve el calendario y la lista. */
export function BlackoutDatesField({
    value,
    onChange,
}: {
    value: string;
    onChange: (json: string) => void;
}) {
    let isoDates: string[] = [];

    try {
        const parsed: unknown = JSON.parse(value || '[]');
        isoDates = Array.isArray(parsed)
            ? parsed.filter((d): d is string => typeof d === 'string')
            : [];
    } catch {
        isoDates = [];
    }

    const dates = isoDates
        .map((iso) => parse(iso, 'yyyy-MM-dd', new Date()))
        .filter((d) => !isNaN(d.getTime()))
        .sort((a, b) => a.getTime() - b.getTime());

    const save = (next: Date[]) =>
        onChange(
            next.length === 0
                ? ''
                : JSON.stringify(
                      next
                          .sort((a, b) => a.getTime() - b.getTime())
                          .map((d) => format(d, 'yyyy-MM-dd')),
                  ),
        );

    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
            <Calendar
                mode="multiple"
                locale={es}
                selected={dates}
                onSelect={(next) => save(next ?? [])}
                className="rounded-md border"
            />
            <ul className="flex flex-1 flex-wrap content-start gap-2">
                {dates.length === 0 && (
                    <li className="text-sm text-muted-foreground">
                        Sin fechas bloqueadas. Elige días en el calendario.
                    </li>
                )}
                {dates.map((d) => (
                    <li
                        key={d.getTime()}
                        className="flex items-center gap-1 rounded-md border px-2 py-1 text-sm"
                    >
                        {formatDate(format(d, 'yyyy-MM-dd'))}
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-5"
                            aria-label={`Quitar ${formatDate(format(d, 'yyyy-MM-dd'))}`}
                            onClick={() =>
                                save(
                                    dates.filter(
                                        (x) => x.getTime() !== d.getTime(),
                                    ),
                                )
                            }
                        >
                            <X className="size-3" />
                        </Button>
                    </li>
                ))}
            </ul>
        </div>
    );
}
