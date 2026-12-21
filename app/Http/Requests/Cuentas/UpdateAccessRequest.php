<?php

namespace App\Http\Requests\Cuentas;

use App\Http\Requests\Admin\Users\UpdateStaffUserRequest;
use Illuminate\Support\Arr;

/** Lo mismo que el panel de usuarios valida para rol, región, estado, área y sindicatos; nada más. */
class UpdateAccessRequest extends UpdateStaffUserRequest
{
    public const FIELDS = ['role_id', 'region_id', 'state_id', 'department_id'];

    public function rules(): array
    {
        return Arr::only(parent::rules(), [...self::FIELDS, 'syndicate_ids', 'syndicate_ids.*']);
    }
}
