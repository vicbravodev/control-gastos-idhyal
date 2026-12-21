<?php

namespace App\Http\Requests\ExpenseRequests;

use App\Enums\DeliveryMethod;
use App\Models\ExpenseRequest;
use App\Models\Syndicate;
use App\Models\User;
use App\Services\Materiality\TripDetails;
use App\Support\Brand;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreExpenseRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ExpenseRequest::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $mimes = config('expense_requests.submission_attachments_mime_extensions');
        $maxKb = (int) config('expense_requests.submission_attachments_max_kb');

        /** @var User $user */
        $user = $this->user();
        $requiresStatePick = self::requiresStatePick($user);
        $stateRule = $requiresStatePick
            ? ['required', 'integer', Rule::exists('states', 'id')->where(fn ($q) => $q->where('region_id', $user->region_id))]
            : ['nullable', 'integer', Rule::exists('states', 'id')];

        return [
            'requested_amount_cents' => ['required', 'integer', 'min:1'],
            'state_id' => $stateRule,
            'expense_concept_id' => [
                'required',
                'integer',
                Rule::exists('expense_concepts', 'id')->where(fn ($q) => $q->where('is_active', true)),
            ],
            // Solo en marcas con sindicatos, y solo uno de los que la persona tiene asignados.
            'syndicate_id' => Brand::module('syndicates')
                ? ['nullable', 'integer', Rule::in(Syndicate::query()->usableBy($user)->pluck('id'))]
                : ['prohibited'],
            'concept_description' => ['nullable', 'string', 'max:2000'],
            'delivery_method' => ['required', 'string', Rule::enum(DeliveryMethod::class)],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file', 'mimes:'.$mimes, 'max:'.$maxKb],
        ] + TripDetails::rules($this->input('expense_concept_id'));
    }

    /**
     * A user must pick which state's budget the expense affects when they manage
     * multiple states (region assigned, no fixed state).
     */
    public static function requiresStatePick(User $user): bool
    {
        return $user->region_id !== null && $user->state_id === null;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $files = $this->file('attachments', []);
            if (! is_array($files)) {
                return;
            }
            $max = (int) config('expense_requests.submission_attachments_max_count');
            if (count($files) > $max) {
                $validator->errors()->add(
                    'attachments',
                    __('Máximo :max archivos por solicitud.', ['max' => $max]),
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return TripDetails::messages() + [
            'syndicate_id.in' => __('Ese sindicato no lo tienes asignado.'),
            'state_id.required' => __('Debes elegir el estado al que se cargará el gasto.'),
            'state_id.exists' => __('El estado seleccionado no está disponible para tu región.'),
            'attachments.*.mimes' => __('Cada archivo debe ser PDF o imagen (JPG, PNG, WEBP).'),
            'attachments.*.max' => __('Cada archivo no debe superar :max kilobytes.', ['max' => (int) config('expense_requests.submission_attachments_max_kb')]),
        ];
    }
}
