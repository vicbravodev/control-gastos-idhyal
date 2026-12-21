import { usePage } from '@inertiajs/react';
import DepartmentController from '@/actions/App/Http/Controllers/Admin/DepartmentController';
import HolidayController from '@/actions/App/Http/Controllers/Admin/HolidayController';
import RegionController from '@/actions/App/Http/Controllers/Admin/RegionController';
import RoleController from '@/actions/App/Http/Controllers/Admin/RoleController';
import StaffUserController from '@/actions/App/Http/Controllers/Admin/StaffUserController';
import StateController from '@/actions/App/Http/Controllers/Admin/StateController';
import VacationReportController from '@/actions/App/Http/Controllers/Admin/VacationReportController';
import ApprovalPolicyController from '@/actions/App/Http/Controllers/ApprovalPolicies/ApprovalPolicyController';
import BudgetController from '@/actions/App/Http/Controllers/Budgets/BudgetController';
import ExpenseConceptController from '@/actions/App/Http/Controllers/ExpenseConcepts/ExpenseConceptController';
import ExpenseReportController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseReportController';
import ExpenseRequestApprovalController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestApprovalController';
import ExpenseRequestController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestController';
import ExpenseRequestPaymentController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestPaymentController';
import ExpenseRequestSettlementController from '@/actions/App/Http/Controllers/ExpenseRequests/ExpenseRequestSettlementController';
import ExpenseAnalyticsController from '@/actions/App/Http/Controllers/Reports/ExpenseAnalyticsController';
import VacationRequestApprovalController from '@/actions/App/Http/Controllers/VacationRequests/VacationRequestApprovalController';
import VacationRequestController from '@/actions/App/Http/Controllers/VacationRequests/VacationRequestController';
import VacationRuleController from '@/actions/App/Http/Controllers/VacationRules/VacationRuleController';
import { dashboard } from '@/routes';

export type NavLink = { label: string; href: string };
export type NavLinkGroup = { label: string; links: NavLink[] };

export type Section = {
    id: 'pendientes' | 'solicitudes' | 'presupuestos' | 'reportes' | 'admin';
    label: string;
    href: string;
    /** Pestañas bajo la barra (Pendientes, Reportes) o columna lateral (Administración). */
    tabs?: NavLink[];
    groups?: NavLinkGroup[];
};

/** Prefijos de URL que pertenecen a cada sección; el primero que coincide gana. */
const OWNED: [Section['id'], string[]][] = [
    [
        'pendientes',
        [
            '/dashboard',
            '/expense-requests/approvals',
            '/expense-requests/payments',
            '/expense-requests/expense-reports/pending-review',
            '/expense-requests/settlements',
        ],
    ],
    ['solicitudes', ['/expense-requests']],
    ['presupuestos', ['/budgets']],
    ['reportes', ['/reports', '/admin/reports']],
    [
        'admin',
        [
            '/admin',
            '/expense-concepts',
            '/approval-policies',
            '/vacation-rules',
        ],
    ],
];

const nonEmpty = <T extends { links: unknown[] }>(groups: T[]) =>
    groups.filter((g) => g.links.length > 0);

/**
 * Secciones de la barra superior según los permisos de la persona.
 * Las cuatro bandejas viven como pestañas de Pendientes hasta que llegue la bandeja única.
 */
export function useNavigation() {
    const page = usePage();
    const path = new URL(page.url, 'http://x').pathname;
    const permissions = page.props.auth.user?.permissions ?? [];
    const has = (...slugs: string[]) =>
        slugs.some((s) => permissions.includes(s));

    const pendientesTabs: NavLink[] = [
        { label: 'Inicio', href: dashboard().url },
    ];

    if (has('expense_request.approve', 'expense_request.reject')) {
        pendientesTabs.push({
            label: 'Por aprobar',
            href: ExpenseRequestApprovalController.pending.url(),
        });
    }

    if (has('expense_request.record_payment', 'payment.create')) {
        pendientesTabs.push({
            label: 'Por pagar',
            href: ExpenseRequestPaymentController.pending.url(),
        });
    }

    if (has('expense_report.review')) {
        pendientesTabs.push({
            label: 'Por revisar',
            href: ExpenseReportController.pendingReview.url(),
        });
    }

    if (has('expense_request.view_pending_balances')) {
        pendientesTabs.push({
            label: 'Por cuadrar',
            href: ExpenseRequestSettlementController.pendingBalances.url(),
        });
    }

    const reportesTabs: NavLink[] = [];

    if (has('report.expenses.view')) {
        reportesTabs.push({
            label: 'Gastos',
            href: ExpenseAnalyticsController.index.url(),
        });
    }

    if (has('report.vacations.view')) {
        reportesTabs.push({
            label: 'Vacaciones',
            href: VacationReportController.index.url(),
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
            ].filter(Boolean) as NavLink[],
        },
        {
            // ponytail: vacaciones sale de la app; estas ligas se van cuando se quite el módulo.
            label: 'Vacaciones',
            links: [
                has('vacation_rule.manage') && {
                    label: 'Reglas de vacaciones',
                    href: VacationRuleController.index.url(),
                },
                has('admin.holidays.manage') && {
                    label: 'Días festivos',
                    href: HolidayController.index.url(),
                },
            ].filter(Boolean) as NavLink[],
        },
    ]);

    const sections: Section[] = [
        {
            id: 'pendientes',
            label: 'Pendientes',
            href: dashboard().url,
            tabs: pendientesTabs,
        },
        {
            id: 'solicitudes',
            label: 'Solicitudes',
            href: ExpenseRequestController.index.url(),
        },
    ];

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

    const vacaciones: NavLink[] = [
        {
            label: 'Mis vacaciones',
            href: VacationRequestController.index.url(),
        },
    ];

    if (has('vacation_request.approve', 'vacation_request.reject')) {
        vacaciones.push({
            label: 'Vacaciones por aprobar',
            href: VacationRequestApprovalController.pending.url(),
        });
    }

    return {
        path,
        sections,
        active: sections.find((s) => s.id === activeId),
        vacaciones,
        newRequestHref: ExpenseRequestController.create.url(),
    };
}

/** La liga activa es la más larga que coincide con la ruta (así "/admin/users/3" marca Usuarios). */
export function activeLink(links: NavLink[], path: string): string | undefined {
    return links
        .filter((l) => path === l.href || path.startsWith(`${l.href}/`))
        .sort((a, b) => b.href.length - a.href.length)[0]?.href;
}
