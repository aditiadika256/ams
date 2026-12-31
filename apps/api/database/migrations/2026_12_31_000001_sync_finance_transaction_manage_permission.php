<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const PERMISSION = 'finance-transaction.manage';

    private const ROLES = ['superadmin', 'direktur', 'admin_keuangan'];

    public function up(): void
    {
        foreach (['web', 'sanctum'] as $guard) {
            $permissionId = DB::table('permissions')->where([
                'name' => self::PERMISSION,
                'guard_name' => $guard,
            ])->value('id');

            if (! $permissionId) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => self::PERMISSION,
                    'guard_name' => $guard,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $roleIds = DB::table('roles')
                ->where('guard_name', $guard)
                ->whereIn('name', self::ROLES)
                ->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('role_has_permissions')->insertOrIgnore([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['web', 'sanctum'] as $guard) {
            $permissionId = DB::table('permissions')->where([
                'name' => self::PERMISSION,
                'guard_name' => $guard,
            ])->value('id');

            if (! $permissionId) {
                continue;
            }

            $roleIds = DB::table('roles')
                ->where('guard_name', $guard)
                ->whereIn('name', self::ROLES)
                ->pluck('id');

            DB::table('role_has_permissions')
                ->where('permission_id', $permissionId)
                ->whereIn('role_id', $roleIds)
                ->delete();

            $isAssignedToRole = DB::table('role_has_permissions')
                ->where('permission_id', $permissionId)
                ->exists();
            $isAssignedDirectly = DB::table('model_has_permissions')
                ->where('permission_id', $permissionId)
                ->exists();

            if (! $isAssignedToRole && ! $isAssignedDirectly) {
                DB::table('permissions')->where('id', $permissionId)->delete();
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
