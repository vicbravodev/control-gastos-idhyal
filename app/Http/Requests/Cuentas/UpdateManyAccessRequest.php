<?php

namespace App\Http\Requests\Cuentas;

use App\Http\Requests\Admin\Users\GuardsPrivilegedRoles;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Un mismo cambio de acceso para varias personas. Solo asigna: dejar algo en blanco es no tocarlo. */
class UpdateManyAccessRequest extends FormRequest
{
    use GuardsPrivilegedRoles;

    public function authorize(): bool
    {
        return $this->user()?->can('manageStaffDirectory', User::class) ?? false;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        return [
            'personas' => ['required', 'array', 'max:1000'],
            'personas.*' => ['uuid', 'distinct'],
            'role_id' => ['sometimes', 'required', 'integer', Rule::exists('roles', 'id')],
            'region_id' => ['sometimes', 'required', 'integer', Rule::exists('regions', 'id')],
            'state_id' => ['sometimes', 'required', 'integer', Rule::exists('states', 'id')],
            'department_id' => ['sometimes', 'required', 'integer', Rule::exists('departments', 'id')],
            'syndicate_ids' => ['sometimes', 'required', 'array'],
            'syndicate_ids.*' => ['integer', Rule::exists('syndicates', 'id')],
            'reemplazar_sindicatos' => ['boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (! $this->hasAny([...UpdateAccessRequest::FIELDS, 'syndicate_ids'])) {
                $validator->errors()->add('role_id', __('Elige qué asignar.'));
            } elseif ($this->has('state_id') && ! State::query()->whereKey($this->integer('state_id'))->where('region_id', $this->input('region_id'))->exists()) {
                $validator->errors()->add('state_id', __('El estado no pertenece a la región indicada.'));
            }
        });
    }

    /** @return array{campos: array<string, int>, sindicatos: list<int>, reemplazar: bool} */
    public function changes(): array
    {
        return [
            'campos' => array_map(intval(...), $this->only(UpdateAccessRequest::FIELDS)),
            'sindicatos' => array_map(intval(...), $this->array('syndicate_ids')),
            'reemplazar' => $this->boolean('reemplazar_sindicatos'),
        ];
    }

    /** Las mismas reglas que al editar a una sola persona: ni tu propio rol, ni accesos totales sin tenerlo. */
    public function errorFor(User $target): ?string
    {
        if ($target->is($this->user()) && ! $this->has('role_id')) {
            return null;
        }

        $validator = ValidatorFactory::make([], []);
        $this->guardPrivilegedRoles($validator, $target);

        return $validator->errors()->first() ?: null;
    }
}
