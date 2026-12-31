<?php

namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::check()) {
            return;
        }

        $user = Auth::user();

        if ($user->hasRole(['superadmin', 'super_admin', 'direktur'])) {
            return;
        }

        if (! $user->branch_id) {
            $builder->whereNull($model->qualifyColumn('branch_id'));

            return;
        }

        $builder->where($model->qualifyColumn('branch_id'), $user->branch_id);
    }
}
