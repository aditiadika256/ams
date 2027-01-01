<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;
use App\Models\ComponentDefinition;
use Illuminate\Validation\Rule;

class ProgramComponentsUpdateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->checkPermissionTo('program-component.manage', 'web') ?? false)
            && ($this->user()?->can('branchAccess', $this->route('program')) ?? false);
    }

    public function rules(): array
    {
        return [
            'components' => ['present', 'array', 'max:50'],
            'components.*.id' => ['sometimes', 'nullable', 'integer'],
            'components.*.component_definition_id' => [
                'required', 'integer',
                Rule::exists(ComponentDefinition::class, 'id'),
            ],
            'components.*.is_enabled' => ['sometimes', 'boolean'],
            'components.*.label' => ['nullable', 'string', 'max:120'],
            'components.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'components.*.configuration' => ['nullable', 'array'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}
