<?php

namespace App\Policies;

use App\Models\Program;
use App\Models\User;

class ProgramPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('program.view', 'web');
    }

    public function view(User $user, Program $program): bool
    {
        return $user->checkPermissionTo('program.view', 'web')
            && $this->branchAccess($user, $program);
    }

    public function branchAccess(User $user, Program $program): bool
    {
        if ($user->hasRole(['superadmin', 'super_admin', 'direktur'])) {
            return true;
        }

        return $user->branch_id !== null
            && $program->batches()
                ->withoutGlobalScopes()
                ->where('branch_id', $user->branch_id)
                ->exists();
    }

    public function create(User $user): bool
    {
        return $user->checkPermissionTo('program.create', 'web');
    }

    public function update(User $user, Program $program): bool
    {
        return $user->checkPermissionTo('program.update', 'web')
            && $this->branchAccess($user, $program);
    }

    public function publish(User $user, Program $program): bool
    {
        return $user->checkPermissionTo('program.publish', 'web')
            && $this->branchAccess($user, $program);
    }

    public function archive(User $user, Program $program): bool
    {
        return $user->checkPermissionTo('program.archive', 'web')
            && $this->branchAccess($user, $program);
    }

    public function clone(User $user, Program $program): bool
    {
        return $user->checkPermissionTo('program.clone', 'web')
            && $this->branchAccess($user, $program);
    }

    public function delete(User $user, Program $program): bool
    {
        return $this->archive($user, $program);
    }
}
