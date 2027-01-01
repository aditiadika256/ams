<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;

class InstallmentDueDateUpdateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && (
            $user->checkPermissionTo('installment.manage', 'web')
            || $user->checkPermissionTo('enrollment.manage', 'web')
        );
    }

    public function rules(): array
    {
        return [
            'due_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }
}
