<?php

namespace App\Http\Requests\ApprovalPolicies;

class UpdateApprovalPolicyRequest extends StoreApprovalPolicyRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('approval_policy'));
    }
}
