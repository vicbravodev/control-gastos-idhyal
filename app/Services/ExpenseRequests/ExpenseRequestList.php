<?php

namespace App\Services\ExpenseRequests;

use App\Enums\ExpenseRequestStatus as S;
use App\Models\ExpenseRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros de la lista de solicitudes, compartidos por la página y la exportación a Excel.
 * Quien tiene supervisión ve todas; los demás, solo las suyas.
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
     * @return array{search: string, group: string, region: string, from: string, to: string}
     */
    public static function filters(Request $request): array
    {
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? (string) $request->query($key) : '';
        $group = (string) $request->query('group', '');

        return [
            'search' => trim((string) $request->query('search', '')),
            'group' => array_key_exists($group, self::GROUPS) ? $group : '',
            'region' => ctype_digit((string) $request->query('region')) ? (string) $request->query('region') : '',
            'from' => $date('from'),
            'to' => $date('to'),
        ];
    }

    /**
     * Todo menos la ficha de estado, para poder contar cada ficha.
     *
     * @param  array{search: string, group: string, region: string, from: string, to: string}  $f
     * @return Builder<ExpenseRequest>
     */
    public static function base(User $user, array $f): Builder
    {
        return ExpenseRequest::query()
            ->unless($user->hasExpenseRequestOversight(), fn ($q) => $q->where('user_id', $user->id))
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

    public static function region(ExpenseRequest $r): string
    {
        $state = $r->state ?? $r->user?->state;

        return collect([$state?->region?->name, $state?->name])->filter()->implode(' · ');
    }
}
