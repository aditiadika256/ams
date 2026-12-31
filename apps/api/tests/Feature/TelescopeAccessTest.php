<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('protects telescope dashboard in non-local environments', function () {
    app()->detectEnvironment(fn () => 'production');

    $member = User::factory()->create(['email' => 'member@example.com']);
    expect(Gate::forUser(null)->allows('viewTelescope'))->toBeFalse()
        ->and(Gate::forUser($member)->allows('viewTelescope'))->toBeFalse();

    $superadminRole = Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);
    $admin = User::factory()->create(['email' => 'superadmin@arkanin.com']);
    $admin->assignRole($superadminRole);

    expect(Gate::forUser($admin)->allows('viewTelescope'))->toBeTrue();
});
