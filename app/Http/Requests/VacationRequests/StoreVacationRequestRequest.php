<?php

namespace App\Http\Requests\VacationRequests;

use App\Models\VacationRequest;
use App\Models\VacationRule;
use App\Services\VacationRequests\VacationBusinessDayCounter;
use App\Services\VacationRequests\VacationEntitlementBalanceResolver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

class StoreVacationRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', VacationRequest::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $startsOn = $this->date('starts_on');
            $endsOn = $this->date('ends_on');
            if ($startsOn === null || $endsOn === null) {
                return;
            }

            $count = app(VacationBusinessDayCounter::class)->countInclusive($startsOn, $endsOn);
            if ($count < 1) {
                $validator->errors()->add(
                    'ends_on',
                    __('El periodo debe incluir al menos un día hábil.'),
                );

                return;
            }

            $user = $this->user();
            $balance = app(VacationEntitlementBalanceResolver::class)->resolveForUser(
                $user,
                CarbonImmutable::now(),
                (int) $startsOn->format('Y'),
            );

            if (! $balance['has_hire_date']) {
                $validator->errors()->add(
                    'hire_date',
                    __('Tu perfil no incluye fecha de ingreso. Pide a un administrador que la registre.'),
                );

                return;
            }

            if ($balance['pending_first_year']) {
                $validator->errors()->add(
                    'starts_on',
                    __('Aún no cumples el primer año de antigüedad requerido para solicitar vacaciones.'),
                );

                return;
            }

            if ($count > $balance['days_remaining']) {
                $validator->errors()->add(
                    'ends_on',
                    __('No tienes suficientes días de vacaciones disponibles para este periodo.'),
                );

                return;
            }

            $maxPerRequest = $balance['rule']['max_days_per_request'] ?? null;
            if ($maxPerRequest !== null && $count > $maxPerRequest) {
                $validator->errors()->add(
                    'ends_on',
                    __('El periodo supera el máximo de días hábiles permitidos por solicitud (:max).', [
                        'max' => $maxPerRequest,
                    ]),
                );

                return;
            }

            $start = CarbonImmutable::parse($startsOn)->startOfDay();
            $end = CarbonImmutable::parse($endsOn)->startOfDay();

            $live = VacationRequest::query()
                ->where('user_id', $user->id)
                ->whereIn('status', VacationEntitlementBalanceResolver::CONSUMING_STATUSES)
                ->get(['starts_on', 'ends_on']);

            if ($live->contains(fn (VacationRequest $r) => $r->starts_on->lte($end) && $r->ends_on->gte($start))) {
                $validator->errors()->add('starts_on', __('Ya tienes una solicitud de vacaciones en esas fechas.'));

                return;
            }

            $rule = isset($balance['rule']['id']) ? VacationRule::query()->find($balance['rule']['id']) : null;
            if ($rule === null) {
                return;
            }

            foreach ($rule->blackout_dates ?? [] as $blocked) {
                $day = CarbonImmutable::parse($blocked);
                if ($day->betweenIncluded($start, $end)) {
                    $validator->errors()->add('starts_on', __('El periodo incluye una fecha bloqueada (:date).', [
                        'date' => $day->format('d/m/Y'),
                    ]));

                    return;
                }
            }

            $this->checkPeriodCaps($validator, $rule, $live, $start, $end);
        });
    }

    /**
     * Días hábiles por mes, trimestre y año, sumando lo ya solicitado en cada periodo.
     *
     * @param  Collection<int, VacationRequest>  $live
     */
    private function checkPeriodCaps(Validator $validator, VacationRule $rule, Collection $live, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $counter = app(VacationBusinessDayCounter::class);
        $daysIn = function (CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $ws, CarbonImmutable $we) use ($counter): int {
            $a = $from->max($ws);
            $b = $to->min($we);

            return $a->gt($b) ? 0 : $counter->countInclusive($a, $b);
        };

        $periods = [
            ['max' => $rule->max_days_per_month, 'unit' => 'month', 'label' => __('mes')],
            ['max' => $rule->max_days_per_quarter, 'unit' => 'quarter', 'label' => __('trimestre')],
            ['max' => $rule->max_days_per_year, 'unit' => 'year', 'label' => __('año')],
        ];

        foreach ($periods as $period) {
            if ($period['max'] === null) {
                continue;
            }

            for ($ws = $start->startOf($period['unit']); $ws->lte($end); $ws = $ws->add(1, $period['unit'])->startOf($period['unit'])) {
                $we = $ws->endOf($period['unit'])->startOfDay();
                $used = $daysIn($start, $end, $ws, $we);
                foreach ($live as $r) {
                    $used += $daysIn(CarbonImmutable::parse($r->starts_on), CarbonImmutable::parse($r->ends_on), $ws, $we);
                }

                if ($used > $period['max']) {
                    $validator->errors()->add('ends_on', __('Superas el máximo de :max días hábiles por :period.', [
                        'max' => $period['max'],
                        'period' => $period['label'],
                    ]));

                    return;
                }
            }
        }
    }
}
