<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class DatabaseSpreadsheetImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = match ($this->route('entity')) {
            'users' => 'manage_users_global',
            'branches' => 'manage_branches',
            default => null,
        };
        $user = $this->user();

        return $user !== null && (
            $user->checkPermissionTo('manage_global_settings', 'web')
            || ($permission !== null && $user->checkPermissionTo($permission, 'web'))
        );
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
        ];
    }
}
