import { Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    X,
    ChevronDown,
    FileText,
    Inbox,
    LogOut,
    Menu,
    Plus,
    Settings,
    Sun,
    Bell,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import NotificationInboxController from '@/actions/App/Http/Controllers/NotificationInboxController';
import AppLogoIcon from '@/components/app-logo-icon';
import { activeLink, useNavigation } from '@/components/app-navigation';
import type { NavLink } from '@/components/app-navigation';
import { CommandSearch } from '@/components/command-search';
import { NotificationHeaderWidget } from '@/components/notification-header-widget';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Sheet, SheetContent, SheetTitle } from '@/components/ui/sheet';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { dashboard, logout } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import type { BreadcrumbItem } from '@/types';

const current = (on: boolean) => (on ? ('page' as const) : undefined);

/**
 * Marco de la app: barra superior oscura en escritorio (≥1024 px) y, en celular,
 * barra compacta arriba con cinco pestañas abajo. Sustituye al sidebar del starter.
 */
export function AppShell({
    children,
    breadcrumbs = [],
}: {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}) {
    const nav = useNavigation();
    const { active, path } = nav;
    const tabs = active?.tabs && active.tabs.length > 1 ? active.tabs : null;
    const groups = active?.groups;
    const title = active?.label ?? breadcrumbs.at(-1)?.title ?? '';
    // Página de un paso dentro de su sección (detalle, crear): migas en escritorio y regreso en celular.
    const deep = breadcrumbs.length >= 2 && !groups ? breadcrumbs : null;

    return (
        <div className="flex min-h-screen flex-col bg-paper text-ink">
            <a
                href="#contenido"
                className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-sm focus:bg-sheet focus:px-3 focus:py-2"
            >
                Saltar al contenido
            </a>
            <DesktopBar nav={nav} />
            <MobileTopBar title={title} deep={deep} />

            {tabs ? <Tabs links={tabs} path={path} /> : null}

            <main
                id="contenido"
                className="mx-auto w-full max-w-[1240px] flex-1 pb-24 lg:px-4 lg:pb-10"
            >
                {deep ? (
                    <nav
                        aria-label="Migas"
                        className="hidden px-6 pt-5 text-[13px] text-ink-3 lg:block"
                    >
                        {deep.map((c, i) => (
                            <span key={c.href.toString()}>
                                {i > 0 ? (
                                    <span className="px-1.5">›</span>
                                ) : null}
                                {i < deep.length - 1 ? (
                                    <Link
                                        href={c.href}
                                        className="hover:text-ink hover:underline"
                                    >
                                        {c.title}
                                    </Link>
                                ) : (
                                    <span className="text-ink-2">
                                        {c.title}
                                    </span>
                                )}
                            </span>
                        ))}
                    </nav>
                ) : null}
                {groups ? (
                    <div className="lg:grid lg:grid-cols-[220px_minmax(0,1fr)] lg:gap-6 lg:pt-6">
                        <LocalNav groups={groups} path={path} />
                        <div className="min-w-0">{children}</div>
                    </div>
                ) : (
                    children
                )}
            </main>

            <MobileTabBar nav={nav} />
        </div>
    );
}

function DesktopBar({ nav }: { nav: ReturnType<typeof useNavigation> }) {
    const { brand, inboxCount } = usePage().props;
    const inbox = Number(inboxCount ?? 0);

    return (
        <header className="sticky top-0 z-40 hidden min-h-14 items-stretch gap-6 bg-brand-deep px-6 text-white lg:flex">
            <Link
                href={dashboard()}
                className="flex items-center gap-2.5 py-2 text-white"
            >
                <span className="grid size-8 shrink-0 place-items-center overflow-hidden rounded-md bg-white">
                    <AppLogoIcon className="size-7" />
                </span>
                <span>
                    <b className="block text-sm leading-4 font-semibold">
                        {brand.name}
                    </b>
                    <span className="block text-[11px] leading-[14px] text-white/70">
                        Control de gastos
                    </span>
                </span>
            </Link>

            <nav
                aria-label="Principal"
                className="flex flex-1 items-stretch gap-0.5"
            >
                {nav.sections.map((s) => (
                    <Link
                        key={s.id}
                        href={s.href}
                        aria-current={current(nav.active?.id === s.id)}
                        className="flex min-h-14 items-center gap-2 border-y-[3px] border-transparent px-3 font-medium text-white/80 hover:bg-white/5 hover:text-white aria-[current=page]:border-b-brand-accent aria-[current=page]:text-white"
                    >
                        {s.label}
                        {s.id === 'pendientes' && inbox > 0 ? (
                            <span className="grid h-5 min-w-5 place-items-center rounded-full bg-brand-accent px-1.5 text-[11px] font-semibold text-brand-accent-ink tabular-nums">
                                {inbox}
                            </span>
                        ) : null}
                    </Link>
                ))}
            </nav>

            <div className="flex items-center gap-2">
                <CommandSearch variant="bar" />
                <NotificationHeaderWidget />
                <AccountMenu />
            </div>
        </header>
    );
}

function AccountMenu() {
    const user = usePage().props.auth.user;
    const initials = useInitials();

    if (!user) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger className="flex items-center gap-2 rounded-sm py-1 pr-2 pl-1 text-left text-white hover:bg-white/10">
                <span className="grid size-7 place-items-center rounded-full bg-white/15 text-[11px] font-semibold">
                    {initials(user.name)}
                </span>
                <span className="leading-4">
                    <span className="block text-[13px] font-medium">
                        {user.name}
                    </span>
                    <small className="block text-[11px] leading-[14px] text-white/70">
                        {user.role?.name}
                    </small>
                </span>
                <ChevronDown className="size-4 text-white/70" aria-hidden />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
                <DropdownMenuLabel className="font-normal">
                    <span className="block text-sm font-medium">
                        {user.name}
                    </span>
                    <span className="block truncate text-xs text-ink-3">
                        {user.email}
                    </span>
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                <AccountLinks asMenu />
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/** Mi cuenta, Apariencia y Salir: en el menú de cuenta y en "Más". */
function AccountLinks({
    asMenu = false,
    onNavigate,
}: {
    asMenu?: boolean;
    onNavigate?: () => void;
}) {
    const links: [string, string, typeof Settings][] = [
        ['Mi cuenta', editProfile().url, Settings],
        ['Apariencia', editAppearance().url, Sun],
    ];
    const logoutLink = (
        <Link
            href={logout()}
            as="button"
            onClick={() => {
                onNavigate?.();
                router.flushAll();
            }}
            data-test="logout-button"
            className="flex w-full items-center gap-2"
        >
            <LogOut className="size-4" aria-hidden />
            Cerrar sesión
        </Link>
    );

    if (asMenu) {
        return (
            <>
                {links.map(([label, href, Icon]) => (
                    <DropdownMenuItem key={href} asChild>
                        <Link
                            href={href}
                            className="flex w-full items-center gap-2"
                        >
                            <Icon className="size-4" aria-hidden />
                            {label}
                        </Link>
                    </DropdownMenuItem>
                ))}
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>{logoutLink}</DropdownMenuItem>
            </>
        );
    }

    return (
        <>
            {links.map(([label, href, Icon]) => (
                <Link
                    key={href}
                    href={href}
                    onClick={onNavigate}
                    className="flex min-h-11 items-center gap-3 rounded-sm px-3 font-medium text-ink-2 hover:bg-sunken"
                >
                    <Icon className="size-5" aria-hidden />
                    {label}
                </Link>
            ))}
            <div className="flex min-h-11 items-center rounded-sm px-3 font-medium text-danger-ink hover:bg-sunken [&_svg]:size-5">
                {logoutLink}
            </div>
        </>
    );
}

function MobileTopBar({
    title,
    deep,
}: {
    title: string;
    deep: BreadcrumbItem[] | null;
}) {
    const { brand } = usePage().props;

    if (deep) {
        const last = deep[deep.length - 1];
        const creating = /\/create$/.test(last.href.toString());

        return (
            <header className="sticky top-0 z-40 flex h-[52px] items-center gap-1 bg-brand-deep pr-2 pl-1 text-white lg:hidden">
                <Link
                    href={deep[deep.length - 2].href}
                    aria-label={
                        creating
                            ? 'Cerrar'
                            : `Regresar a ${deep[deep.length - 2].title}`
                    }
                    className="grid size-10 place-items-center rounded-md hover:bg-white/10"
                >
                    {creating ? (
                        <X className="size-5" />
                    ) : (
                        <ArrowLeft className="size-5" />
                    )}
                </Link>
                <span
                    className={cn(
                        'flex-1 truncate text-[15px] font-semibold',
                        !creating && 'font-mono',
                    )}
                >
                    {last.title}
                </span>
                <CommandSearch variant="icon" />
            </header>
        );
    }

    return (
        <header className="sticky top-0 z-40 flex h-[52px] items-center gap-2.5 bg-brand-deep pr-2 pl-3 text-white lg:hidden">
            <span className="grid size-7 shrink-0 place-items-center overflow-hidden rounded-md bg-white">
                <AppLogoIcon className="size-6" />
            </span>
            <span className="flex-1 truncate text-[15px] font-semibold">
                {title || brand.name}
            </span>
            <CommandSearch variant="icon" />
        </header>
    );
}

function Tabs({ links, path }: { links: NavLink[]; path: string }) {
    const on = activeLink(links, path);

    return (
        <nav aria-label="Sección" className="border-b border-line bg-sheet">
            <div className="mx-auto -mb-px flex max-w-[1240px] gap-1 overflow-x-auto px-4 lg:px-7">
                {links.map((l) => (
                    <Link
                        key={l.href}
                        href={l.href}
                        aria-current={current(on === l.href)}
                        className="flex min-h-11 items-center border-b-2 border-transparent px-3 font-medium whitespace-nowrap text-ink-3 hover:text-ink aria-[current=page]:border-brand aria-[current=page]:text-ink"
                    >
                        {l.label}
                    </Link>
                ))}
            </div>
        </nav>
    );
}

function LocalNav({
    groups,
    path,
}: {
    groups: { label: string; links: NavLink[] }[];
    path: string;
}) {
    const on = activeLink(
        groups.flatMap((g) => g.links),
        path,
    );
    const linkClass =
        'flex items-center rounded-sm px-2.5 py-[7px] font-medium whitespace-nowrap text-ink-2 hover:bg-sunken aria-[current=page]:bg-brand-soft aria-[current=page]:text-brand-text';

    return (
        <>
            <nav
                aria-label="Administración"
                className="sticky top-20 hidden flex-col gap-0.5 self-start lg:flex"
            >
                {groups.map((g) => (
                    <div key={g.label} className="flex flex-col gap-0.5">
                        <span className="t-overline px-2.5 pt-3 pb-1">
                            {g.label}
                        </span>
                        {g.links.map((l) => (
                            <Link
                                key={l.href}
                                href={l.href}
                                aria-current={current(on === l.href)}
                                className={linkClass}
                            >
                                {l.label}
                            </Link>
                        ))}
                    </div>
                ))}
            </nav>
            <nav
                aria-label="Administración"
                className="flex gap-1 overflow-x-auto border-b border-line bg-sheet px-3 py-2 lg:hidden"
            >
                {groups
                    .flatMap((g) => g.links)
                    .map((l) => (
                        <Link
                            key={l.href}
                            href={l.href}
                            aria-current={current(on === l.href)}
                            className={cn(linkClass, 'min-h-11')}
                        >
                            {l.label}
                        </Link>
                    ))}
            </nav>
        </>
    );
}

function MobileTabBar({ nav }: { nav: ReturnType<typeof useNavigation> }) {
    const [more, setMore] = useState(false);
    const { auth, inboxCount } = usePage().props;
    const unread = auth.user?.unread_notifications_count ?? 0;
    const inbox = Number(inboxCount ?? 0);
    const avisosHref = NotificationInboxController.index.url();
    const tab =
        'relative flex flex-col items-center justify-center gap-0.5 text-[11px] font-medium text-ink-3 aria-[current=page]:text-brand-text aria-[current=page]:before:absolute aria-[current=page]:before:inset-x-[30%] aria-[current=page]:before:top-0 aria-[current=page]:before:h-[3px] aria-[current=page]:before:rounded-b-[3px] aria-[current=page]:before:bg-brand';
    const rest = nav.sections.filter(
        (s) => s.id !== 'pendientes' && s.id !== 'solicitudes',
    );
    const inMore = rest.some((s) => s.id === nav.active?.id);

    return (
        <>
            <nav
                aria-label="Principal"
                className="fixed inset-x-0 bottom-0 z-40 grid h-16 grid-cols-5 border-t border-line bg-sheet pb-1 lg:hidden"
            >
                <Link
                    href={dashboard()}
                    aria-current={current(nav.active?.id === 'pendientes')}
                    className={tab}
                >
                    <Inbox className="size-5" aria-hidden />
                    {inbox > 0 ? (
                        <span className="absolute top-1.5 left-[calc(50%+4px)] grid h-[18px] min-w-[18px] place-items-center rounded-full bg-brand-accent px-[5px] text-[10px] font-semibold text-brand-accent-ink tabular-nums">
                            {inbox}
                        </span>
                    ) : null}
                    Pendientes
                </Link>
                <Link
                    href={nav.sections[1].href}
                    aria-current={current(nav.active?.id === 'solicitudes')}
                    className={tab}
                >
                    <FileText className="size-5" aria-hidden />
                    Solicitudes
                </Link>
                <Link
                    href={nav.newRequestHref}
                    aria-label="Nueva solicitud"
                    className={tab}
                >
                    <span className="-mt-1.5 grid size-11 place-items-center rounded-full bg-brand text-brand-ink">
                        <Plus className="size-5" aria-hidden />
                    </span>
                </Link>
                <Link
                    href={avisosHref}
                    aria-current={current(nav.path === avisosHref)}
                    aria-label={
                        unread > 0 ? `Avisos, ${unread} sin leer` : 'Avisos'
                    }
                    className={tab}
                >
                    <Bell className="size-5" aria-hidden />
                    {unread > 0 ? (
                        <span className="absolute top-1.5 left-[calc(50%+4px)] grid h-[18px] min-w-[18px] place-items-center rounded-full bg-brand-accent px-[5px] text-[10px] font-semibold text-brand-accent-ink tabular-nums">
                            {unread > 99 ? '99+' : unread}
                        </span>
                    ) : null}
                    Avisos
                </Link>
                <button
                    type="button"
                    onClick={() => setMore(true)}
                    aria-current={current(inMore)}
                    className={tab}
                >
                    <Menu className="size-5" aria-hidden />
                    Más
                </button>
            </nav>

            <Sheet open={more} onOpenChange={setMore}>
                <SheetContent
                    side="bottom"
                    className="gap-1 rounded-t-lg p-3 pb-6"
                >
                    <SheetTitle className="t-overline px-3 pt-1 pb-2">
                        Más
                    </SheetTitle>
                    {rest.map((s) => (
                        <Link
                            key={s.id}
                            href={s.href}
                            onClick={() => setMore(false)}
                            className="flex min-h-11 items-center rounded-sm px-3 font-medium text-ink hover:bg-sunken"
                        >
                            {s.label}
                        </Link>
                    ))}
                    {rest.length > 0 ? (
                        <hr className="my-1 border-line" />
                    ) : null}
                    <AccountLinks onNavigate={() => setMore(false)} />
                </SheetContent>
            </Sheet>
        </>
    );
}
