<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;
use App\Models\Program;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ProgramInstallmentPlanUpdateRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        $program = $this->route('program');

        return $program instanceof Program && ($this->user()?->can('update', $program) ?? false);
    }

    public function rules(): array
    {
        return [
            'installments' => ['required', 'array', 'max:20'],
            'installments.*.term_number' => ['required', 'integer', 'min:1', 'distinct'],
            'installments.*.title' => ['nullable', 'string', 'max:150'],
            'installments.*.amount_mode' => ['required', Rule::in(['fixed', 'percentage'])],
            'installments.*.amount' => ['nullable', 'numeric', 'min:0.01', 'decimal:0,2'],
            'installments.*.amount_percentage' => ['nullable', 'numeric', 'gt:0', 'lte:100', 'decimal:0,4'],
            'installments.*.due_days_offset' => ['required', 'integer', 'min:0', 'max:3650'],
            'installments.*.session_quota_unlock' => ['sometimes', 'integer', 'min:0'],
            'reason' => ['sometimes', 'nullable', 'string', 'min:5', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach ($this->input('installments', []) as $index => $term) {
                    if (($term['term_number'] ?? null) !== $index + 1) {
                        $validator->errors()->add("installments.{$index}.term_number", 'Termin harus berurutan mulai dari 1.');
                    }

                    if (($term['amount_mode'] ?? null) === 'fixed' && empty($term['amount'])) {
                        $validator->errors()->add("installments.{$index}.amount", 'Nominal tetap wajib diisi.');
                    }

                    if (($term['amount_mode'] ?? null) === 'percentage' && empty($term['amount_percentage'])) {
                        $validator->errors()->add("installments.{$index}.amount_percentage", 'Persentase termin wajib diisi.');
                    }

                    if ($index === 0 && ($term['due_days_offset'] ?? null) !== 0) {
                        $validator->errors()->add("installments.{$index}.due_days_offset", 'Termin pertama jatuh tempo saat checkout.');
                    }
                }
            },
        ];
    }
}
