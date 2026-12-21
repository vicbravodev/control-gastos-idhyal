// Un solo formato de fecha en toda la app: "17 dic 2026" y "17 dic 2026, 10:44".
const dateFormatter = new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

const dateTimeFormatter = new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

// "2026-12-07" sin hora se lee a mediodía local para que no salga el día anterior.
function parse(iso: string): Date {
    return new Date(/^\d{4}-\d{2}-\d{2}$/.test(iso) ? `${iso}T12:00:00` : iso);
}

function safe(
    formatter: Intl.DateTimeFormat,
    iso: string | null | undefined,
): string {
    if (!iso) {
        return '—';
    }

    const date = parse(iso);

    return Number.isNaN(date.getTime()) ? iso : formatter.format(date);
}

export function formatDate(iso: string | null | undefined): string {
    return safe(dateFormatter, iso);
}

export function formatDateTime(iso: string | null | undefined): string {
    return safe(dateTimeFormatter, iso);
}
