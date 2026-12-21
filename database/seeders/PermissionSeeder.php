<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Support\Brand;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Master catalog of granular permissions, grouped by module.
     */
    public function run(): void
    {
        $position = 0;

        foreach (self::catalog() as $module => $items) {
            foreach ($items as $slug => $name) {
                Permission::query()->updateOrCreate(
                    ['slug' => $slug],
                    [
                        'name' => $name,
                        'module' => $module,
                        'position' => $position++,
                    ],
                );
            }
        }
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function catalog(): array
    {
        $catalog = [
            'expense_requests' => [
                'expense_request.view_any' => 'Ver bandeja completa de solicitudes de gasto',
                'expense_request.view_pending_balances' => 'Ver bandeja de balances pendientes',
                'expense_request.create' => 'Crear solicitudes de gasto',
                'expense_request.approve' => 'Aprobar pasos pendientes',
                'expense_request.reject' => 'Rechazar pasos pendientes',
                'expense_request.cancel_own' => 'Cancelar la propia solicitud',
                'expense_request.review_accounting' => 'Revisar comprobaciones contables',
                'expense_request.record_payment' => 'Registrar pago de solicitud aprobada',
                'expense_request.record_settlement' => 'Registrar liquidación / cierre de balance',
                'expense_request.close_settlement' => 'Cerrar liquidación',
                'expense_request.oversight' => 'Supervisión amplia de solicitudes de gasto',
            ],
            'expense_reports' => [
                'expense_report.view_any' => 'Ver bandeja de comprobaciones',
                'expense_report.review' => 'Revisar/Aprobar/Rechazar comprobaciones',
            ],
            'payments' => [
                'payment.view_any' => 'Ver bandeja de pagos',
                'payment.create' => 'Registrar pagos',
                'payment.update' => 'Editar pagos',
            ],
            'budgets' => [
                'budget.view_any' => 'Ver presupuestos',
                'budget.manage' => 'Crear/editar/eliminar presupuestos',
                'expense_concept.manage' => 'Gestionar conceptos de gasto',
            ],
            'approval_policies' => [
                'approval_policy.view_any' => 'Ver políticas de aprobación',
                'approval_policy.manage' => 'Crear/editar políticas de aprobación',
                'approval_policy.delete' => 'Eliminar políticas de aprobación',
                'approval.fallback' => 'Aprobar cualquier paso pendiente como respaldo',
            ],
            'admin' => [
                'admin.users.view' => 'Ver directorio de personal',
                'admin.users.manage' => 'Gestionar directorio de personal',
                'admin.roles.manage' => 'Gestionar roles y permisos',
                'admin.departments.manage' => 'Gestionar departamentos',
                'admin.regions.manage' => 'Gestionar regiones',
                'admin.states.manage' => 'Gestionar estados',
                'admin.reminders.manage' => 'Configurar los recordatorios de saldo pendiente',
            ],
            'reports' => [
                'report.expenses.view' => 'Ver y descargar reporte de gastos',
            ],
            'syndicates' => [
                'syndicate.manage' => 'Gestionar el catálogo de sindicatos',
                'syndicate.view_all' => 'Ver y usar todos los sindicatos, no solo los asignados',
                'syndicate_receipt.cancel' => 'Cancelar recibos sindicales',
            ],
            'sales' => [
                'sales.view' => 'Ver empresas cliente, servicios y facturas emitidas',
                'sales.manage' => 'Registrar empresas cliente, servicios, facturas emitidas y su evidencia',
            ],
            'system' => [
                'system.bypass_all' => 'Bypass total de autorización (acceso completo)',
            ],
        ];

        // Sindicatos solo existen en marcas con ese módulo (config/brand.php).
        if (! Brand::module('syndicates')) {
            unset($catalog['syndicates']);
        }

        // Ventas (facturas que emite la empresa) solo donde está el módulo.
        if (! Brand::module('sales')) {
            unset($catalog['sales']);
        }

        return $catalog;
    }
}
