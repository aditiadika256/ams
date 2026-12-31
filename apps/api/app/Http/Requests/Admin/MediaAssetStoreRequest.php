<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rules\File;

class MediaAssetStoreRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole(['superadmin', 'super_admin', 'direktur'])
            || $user->hasRole('superadmin', 'web')
            || $user->hasRole('superadmin', 'sanctum')) {
            return true;
        }

        return $user->hasPermissionTo('media-asset.upload', 'web')
            || $user->hasPermissionTo('program-component.manage', 'web')
            || $user->hasPermissionTo('component-definition.update', 'web')
            || $user->hasPermissionTo('component-definition.view', 'web')
            || $user->hasPermissionTo('program.update', 'web')
            || $user->hasPermissionTo('program.create', 'web');
    }

    public function rules(): array
    {
        $extensions = config('components.media.allowed_extensions', []);

        return [
            'file' => [
                'required',
                File::types($extensions)->max((int) config('components.media.max_kilobytes', 102400)),
                'extensions:'.implode(',', $extensions),
            ],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'folder' => ['nullable', 'string', 'max:100'],
        ];
    }
}
