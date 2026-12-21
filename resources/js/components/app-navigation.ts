import { usePage } from '@inertiajs/react';
import DepartmentController from '@/actions/App/Http/Controllers/Admin/DepartmentController';
import RegionController from '@/actions/App/Http/Controllers/Admin/RegionController';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import StaffUserController from '@/actions/App/Http/Controllers/Admin/StaffUserController';
import StateController from '@/actions/App/Http/Controllers/Admin/StateController';
import SyndicateController from '@/actions/App/Http/Controllers/Admin/SyndicateController';
import ApprovalPolicyController from '@/actions/App/Http/Controllers/ApprovalPolicies/ApprovalPolicyController';
import BudgetController from '@/actions/App/Http/Controllers/Budgets/BudgetController';
import ExpenseConceptController from '@/actions/App/Http/Controllers/ExpenseConcepts/ExpenseConceptController';
import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import ExpenseAnalyticsController from '@/actions/App/Http/Controllers/Reports/ExpenseAnalyticsController';
import ClientController from '@/actions/App/Http/Controllers/Sales/ClientController';
import CompanyController from '@/actions/App/Http/Controllers/Syndicates/CompanyController';
import SyndicateReceiptController from '@/actions/App/Http/Controllers/Syndicates/SyndicateReceiptController';
import { dashboard } from '@/routes';

export type NavLink = { label: string; href: string };
export type NavLinkGroup = { label: string; links: NavLink[] };

export type Section = {
    id:
        | 'pendientes'
        | 'solicitudes'
        | 'recibos'
        | 'ventas'
        | 'presupuestos'
        | 'reportes'
        | 'admin';
    label: string;
    href: string;
    /** Pestañas bajo la barra (Pendientes, Reportes) o columna lateral (Administración). */
    tabs?: NavLink[];
    groups?: NavLinkGroup[];
};

/** Prefijos de URL que pertenecen a cada sección; el primero que coincide gana. */
const OWNED: [Section['id'], string[]][] = [
    ['pendientes', ['/dashboard']],
    ['admin', ['/expense-requests/expense-reports/tolerance']],
    ['solicitudes', ['/expense-requests']],
    ['recibos', ['/syndicate-receipts', '/companies']],
    ['ventas', ['/ventas']],
    ['presupuestos', ['/budgets']],
    ['reportes', ['/reports', '/admin/reports']],
    ['admin', ['/admin', '/expense-concepts', '/approval-policies']],
];

const nonEmpty = <T extends { links: unknown[] }>(groups: T[]) =>
    groups.filter((g) => g.links.length > 0);

/**
 * Secciones de la barra superior según los permisos de la persona.
 */
export function useNavigation() {
    const page = usePage();
    const path = new URL(page.url, 'http://x').pathname;
    const permissions = page.props.auth.user?.permissions ?? [];
    const has = (...slugs: string[]) =>
        slugs.some((s) => permissions.includes(s));

    const syndicatesOn = page.props.brand.modules.syndicates;
    const reportesTabs: NavLink[] = [];

    if (has('report.expenses.view')) {
        reportesTabs.push({
            label: 'Gastos',
            href: ExpenseAnalyticsController.index.url(),
        });
    }

    const adminGroups = nonEmpty([
        {
            label: 'Personas',
            links: [
                has('admin.users.manage', 'admin.users.view') && {
                    label: 'Usuarios',
                    href: StaffUserController.index.url(),
                },
                has('admin.roles.manage') && {
                    label: 'Roles',
                    href: RoleController.index.url(),
                },
            ].filter(Boolean) as NavLink[],
        },
        {
            label: 'Organización',
            links: [
                has('admin.departments.manage') && {
                    label: 'Departamentos',
                    href: DepartmentController.index.url(),
                },
                has('admin.regions.manage') && {
                    label: 'Regiones',
                    href: RegionController.index.url(),
                },
                has('admin.states.manage') && {
                    label: 'Estados',
                    href: StateController.index.url(),
                },
                syndicatesOn &&
                    has('syndicate.manage') && {
                        label: 'Sindicatos',
                        href: SyndicateController.index.url(),
                    },
            ].filter(Boolean) as NavLink[],
        },
        {
            label: 'Reglas',
            links: [
                has('expense_concept.manage') && {
                    label: 'Conceptos de gasto',
                    href: ExpenseConceptController.index.url(),
                },
                has('approval_policy.view_any', 'approval_policy.manage') && {
                    label: 'Políticas de aprobación',
                    href: ApprovalPolicyController.index.url(),
                },
                has(
                    'expense_request.review_accounting',
                    'admin.reminders.manage',
                ) && {
                    label: 'Tolerancia y recordatorios',
                    href: ExpenseReportController.tolerance.url(),
                },
            ].filter(Boolean) as NavLink[],
        },
    ]);

    const sections: Section[] = [
        {
            id: 'pendientes',
            label: 'Pendientes',
            href: dashboard().url,
        },
        {
            id: 'solicitudes',
            label: 'Solicitudes',
            href: ExpenseRequestController.index.url(),
        },
    ];

    if (
        page.props.brand.modules.receipts &&
        page.props.auth.user?.has_syndicates
    ) {
        sections.push({
            id: 'recibos',
            label: 'Recibos',
            href: SyndicateReceiptController.index.url(),
            tabs: [
                {
                    label: 'Recibos',
                    href: SyndicateReceiptController.index.url(),
                },
                { label: 'Empresas', href: CompanyController.index.url() },
            ],
        });
    }

    if (page.props.brand.modules.sales && has('sales.view')) {
        sections.push({
            id: 'ventas',
            label: 'Ventas',
            href: ClientController.index.url(),
        });
    }

    if (has('budget.manage', 'budget.view_any')) {
        sections.push({
            id: 'presupuestos',
            label: 'Presupuestos',
            href: BudgetController.index.url(),
        });
    }

    if (reportesTabs.length > 0) {
        sections.push({
            id: 'reportes',
            label: 'Reportes',
            href: reportesTabs[0].href,
            tabs: reportesTabs,
        });
    }

    if (adminGroups.length > 0) {
        sections.push({
            id: 'admin',
            label: 'Administración',
            href: adminGroups[0].links[0].href,
            groups: adminGroups,
        });
    }

    const activeId = OWNED.find(([, prefixes]) =>
        prefixes.some((p) => path === p || path.startsWith(`${p}/`)),
    )?.[0];

    return {
        path,
        sections,
        active: sections.find((s) => s.id === activeId),
        newRequestHref: ExpenseRequestController.create.url(),
    };
}

/** La liga activa es la más larga que coincide con la ruta (así "/admin/users/3" marca Usuarios). */
export function activeLink(links: NavLink[], path: string): string | undefined {
    return links
        .filter((l) => path === l.href || path.startsWith(`${l.href}/`))
        .sort((a, b) => b.href.length - a.href.length)[0]?.href;
}
