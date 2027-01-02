<?php

namespace App\Policies;

use App\Models\ProgramAccess;
use App\Models\User;

class ProgramAccessPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->checkPermissionTo('program-access.view', 'web');
    }

    public function view(User $user, ProgramAccess $access): bool
    {
        return $access->user_id === $user->id
            || ($this->manageBranch($user, $access)
                && $user->checkPermissionTo('program-access.view', 'web'));
    }

    public function grant(User $user): bool
    {
        return $user->checkPermissionTo('program-access.grant', 'web');
    }

    public function activate(User $user, ProgramAccess $access): bool
    {
        return $this->manageBranch($user, $access) && $this->grant($user);
    }

    public function suspend(User $user, ProgramAccess $access): bool
    {
        return $this->manageBranch($user, $access)
            && $user->checkPermissionTo('program-access.suspend', 'web');
    }

    public function restore(User $user, ProgramAccess $access): bool
    {
        return $this->suspend($user, $access);
    }

    public function revoke(User $user, ProgramAccess $access): bool
    {
        return $this->manageBranch($user, $access)
            && $user->checkPermissionTo('program-access.revoke', 'web');
    }

    public function extend(User $user, ProgramAccess $access): bool
    {
        return $this->manageBranch($user, $access)
            && $user->checkPermissionTo('program-access.extend', 'web');
    }

    public function archive(User $user, ProgramAccess $access): bool
    {
        return $access->user_id === $user->id;
    }

    public function restoreArchive(User $user, ProgramAccess $access): bool
    {
        return $this->archive($user, $access);
    }

    public function manageBranch(User $user, ProgramAccess $access): bool
    {
        if ($user->hasRole(['superadmin', 'super_admin', 'direktur'])) {
            return true;
        }

        if ($user->branch_id === null || $access->program_batch_id === null) {
            return false;
        }

        return (int) $access->batch()->withoutGlobalScopes()->value('branch_id') === (int) $user->branch_id;
    }
}
