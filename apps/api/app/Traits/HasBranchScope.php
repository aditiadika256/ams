<?php

namespace App\Traits;

use App\Models\Branch;
use App\Scopes\BranchScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait HasBranchScope
{
    public static function bootHasBranchScope(): void
    {
        static::addGlobalScope(new BranchScope);

        static::saving(function ($model) {
            if (! Auth::check()) {
                return;
            }

            $user = Auth::user();
            if ($user->hasRole(['superadmin', 'super_admin', 'direktur'])) {
                return;
            }

            if (! $model->exists && $model->branch_id === null && $user->branch_id) {
                $model->branch_id = $user->branch_id;
            }

            if ((int) $model->branch_id !== (int) $user->branch_id) {
                throw new AuthorizationException('You may only assign records to your own branch.');
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
