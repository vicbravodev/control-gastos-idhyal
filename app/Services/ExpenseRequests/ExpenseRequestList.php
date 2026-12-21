<?php

namespace App\Services\ExpenseRequests;

use App\Enums\ExpenseRequestStatus as S;
use App\Models\ExpenseRequest;
use App\Models\User;
use App\Services\Approvals\ApprovalTerritory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros de la lista de solicitudes, compartidos por la página y la exportación a Excel.
 * Misma regla que ExpenseRequestPolicy::view: las suyas, más las de su territorio si tiene
 * supervisión (sin territorio, todas). Las que solo le tocan por aprobar están en Pendientes.
 */
final class ExpenseRequestList
{
    /** Fichas de estado: id => [etiqueta, estados]. */
    public const GROUPS = [
        'aprob' => ['En aprobación', [S::Submitted, S::ApprovalInProgress]],
        'pagar' => ['Por pagar', [S::Approved, S::PendingPayment]],
        'comprobar' => ['Por comprobar', [S::Paid, S::AwaitingExpenseReport]],
        'revision' => ['En revisión', [S::ExpenseReportInReview]],
        'cuadrar' => ['Por cuadrar', [S::SettlementPending]],
        'cerradas' => ['Cerradas', [S::ExpenseReportApproved, S::Closed]],
        'no' => ['Rechazadas y canceladas', [S::Rejected, S::Cancelled, S::ExpenseReportRejected]],
    ];

    /** Las mismas etiquetas que los sellos de la pantalla (status-badge.tsx), para el Excel. */
    public const LABELS = [
        'submitted' => 'Enviada',
        'approval_in_progress' => 'En aprobación',
        'rejected' => 'Rechazada',
        'cancelled' => 'Cancelada',
        'approved' => 'Aprobada',
        'pending_payment' => 'Por pagar',
        'paid' => 'Pagada',
        'awaiting_expense_report' => 'Por comprobar',
        'expense_report_in_review' => 'En revisión',
        'expense_report_rejected' => 'Comprobación rechazada',
        'expense_report_approved' => 'Comprobada',
        'settlement_pending' => 'Por cuadrar',
        'closed' => 'Cerrada',
    ];

    /**
     * @return array{search: string, group: string, region: string, state: string, from: string, to: string}
     */
    public static function filters(Request $request): array
    {
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : '';
        $group = (string) $request->query('group', '');

        return [
            'search' => trim((string) $request->query('search', '')),
            'group' => array_key_exists($group, self::GROUPS) ? $group : '',
            'region' => ctype_digit((string) $request->query('region')) ? (string) $request->query('region') : '',
            'state' => ctype_digit((string) $request->query('state')) ? (string) $request->query('state') : '',
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    /**
     * Todo menos la ficha de estado, para poder contar cada ficha.
     *
     * @param  array{search: string, group: string, region: string, state: string, from: string, to: string}  $f
     * @return Builder<ExpenseRequest>
     */
    public static function base(User $user, array $f): Builder
    {
        return ExpenseRequest::query()
            ->where(function ($q) use ($user): void {
                if (! $user->hasExpenseRequestOversight()) {
                    $q->where('user_id', $user->id);
                } elseif (self::hasTerritory($user)) {
                    $q->where('user_id', $user->id)
                        ->orWhere(fn ($q) => ApprovalTerritory::scopeExpenseRequests($q, $user));
                }
            })
            ->when($f['search'] !== '', function ($q) use ($f): void {
                $like = '%'.mb_strtolower($f['search']).'%';
                $q->where(fn ($q) => $q->whereRaw('lower(folio) like ?', [$like])
                    ->orWhereHas('user', fn ($u) => $u->whereRaw('lower(name) like ?', [$like]))
                    ->orWhereHas('expenseConcept', fn ($c) => $c->whereRaw('lower(name) like ?', [$like])));
            })
            ->when($f['region'] !== '', function ($q) use ($f): void {
                // Sin estado en la solicitud cuenta el de quien la pide, igual que en la columna Región.
                $q->where(fn ($q) => $q->whereHas('state', fn ($s) => $s->where('region_id', $f['region']))
                    ->orWhere(fn ($q) => $q->whereNull('state_id')
                        ->whereHas('user.state', fn ($s) => $s->where('region_id', $f['region']))));
            })
            ->when($f['state'] !== '', fn ($q) => $q->where(fn ($q) => $q->where('state_id', $f['state'])
                ->orWhere(fn ($q) => $q->whereNull('state_id')
                    ->whereHas('user', fn ($u) => $u->where('state_id', $f['state'])))))
            ->when($f['from'] !== '', fn ($q) => $q->whereDate('created_at', '>=', $f['from']))
            ->when($f['to'] !== '', fn ($q) => $q->whereDate('created_at', '<=', $f['to']));
    }

    /**
     * @param  Builder<ExpenseRequest>  $query
     * @return Builder<ExpenseRequest>
     */
    public static function inGroup(Builder $query, string $group): Builder
    {
        return $group === '' ? $query : $query->whereIn('status', self::GROUPS[$group][1]);
    }

    /** Sin estado ni región ve todo el país (oficina central). */
    public static function hasTerritory(User $user): bool
    {
        return $user->state_id !== null || $user->region_id !== null;
    }

    public static function region(ExpenseRequest $r): string
    {
        $state = $r->state ?? $r->user?->state;

        return collect([$state?->region?->name, $state?->name])->filter()->implode(' · ');
    }
}
