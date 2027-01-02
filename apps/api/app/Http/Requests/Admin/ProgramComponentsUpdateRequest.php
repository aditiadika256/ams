<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;
use App\Models\ComponentDefinition;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $program = $this->route('program');
                $maxTermNumber = $program->installments()->active()->max('term_number') ?? 0;

                foreach ($this->input('components', []) as $index => $component) {
                    $requiredTerm = $component['configuration']['installment_term'] ?? null;
                    $termNumber = $requiredTerm === null
                        ? null
                        : filter_var($requiredTerm, FILTER_VALIDATE_INT);
                    if ($requiredTerm !== null
                        && ($termNumber === false
                            || $termNumber < 1
                            || $termNumber > 20
                            || ($maxTermNumber > 0 && $termNumber > $maxTermNumber))) {
                        $validator->errors()->add(
                            "components.{$index}.configuration.installment_term",
                            'Termin akses komponen tidak boleh melebihi rencana cicilan aktif.',
                        );
                    }
                }
            },
        ];
    }
}
