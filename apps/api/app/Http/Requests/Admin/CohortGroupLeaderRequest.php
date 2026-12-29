<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class CohortGroupLeaderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['program_access_id' => ['present', 'nullable', 'integer', 'exists:program_accesses,id']];
    }
}
