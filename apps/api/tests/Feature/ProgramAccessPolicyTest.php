<?php

use App\Enums\AccessStatus;
use App\Models\Branch;
use App\Models\ComponentDefinition;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use App\Models\ProgramComponent;
use App\Models\User;
use App\Policies\ProgramAccessPolicy;
use App\Support\Access\ComponentAccessGate;
use Database\Seeders\ComponentDefinitionSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    $this->seed(ComponentDefinitionSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('allows only the owner or a permitted administrator to view an access', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('program-access.view', 'web'));
    $admin->assignRole('superadmin');
    $access = ProgramAccess::factory()->for($owner)->create();
    $policy = app(ProgramAccessPolicy::class);

    expect($policy->view($owner, $access))->toBeTrue()
        ->and($policy->view($other, $access))->toBeFalse()
        ->and($policy->view($admin, $access))->toBeTrue();
});

it('maps sensitive lifecycle abilities to granular permissions', function () {
    $branch = Branch::create(['name' => 'Cabang Policy', 'code' => 'CPY', 'is_active' => true]);
    $program = Program::factory()->create();
    $batch = ProgramBatch::factory()->for($program)->create(['branch_id' => $branch->id]);
    $admin = User::factory()->create(['branch_id' => $branch->id]);
    $access = ProgramAccess::factory()->for($program)->for($batch, 'batch')->create();
    $policy = app(ProgramAccessPolicy::class);

    foreach ([
        'program-access.suspend' => 'suspend',
        'program-access.revoke' => 'revoke',
        'program-access.extend' => 'extend',
    ] as $permission => $ability) {
        expect($policy->{$ability}($admin, $access))->toBeFalse();
        $admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        expect($policy->{$ability}($admin, $access))->toBeTrue();
    }
});

it('limits enrollment administration to the batch branch while preserving owner access', function (): void {
    $branchA = Branch::create(['name' => 'Cabang Enrollment A', 'code' => 'CEA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Enrollment B', 'code' => 'CEB', 'is_active' => true]);
    $program = Program::factory()->create();
    $batchA = ProgramBatch::factory()->for($program)->create(['branch_id' => $branchA->id]);
    $batchB = ProgramBatch::factory()->for($program)->create(['branch_id' => $branchB->id]);
    $owner = User::factory()->create(['branch_id' => $branchB->id]);
    $operator = User::factory()->create(['branch_id' => $branchA->id]);
    $operator->givePermissionTo(
        Permission::findOrCreate('program-access.view', 'web'),
        Permission::findOrCreate('program-access.suspend', 'web'),
    );
    $accessA = ProgramAccess::factory()->for($owner)->for($program)->for($batchA, 'batch')->create();
    $accessB = ProgramAccess::factory()->for($owner)->for($program)->for($batchB, 'batch')->create();
    $unbatchedAccess = ProgramAccess::factory()->for($owner)->for($program)->create();
    $policy = app(ProgramAccessPolicy::class);

    expect($policy->view($operator, $accessA))->toBeTrue()
        ->and($policy->view($operator, $accessB))->toBeFalse()
        ->and($policy->view($operator, $unbatchedAccess))->toBeFalse()
        ->and($policy->suspend($operator, $accessA))->toBeTrue()
        ->and($policy->suspend($operator, $accessB))->toBeFalse()
        ->and($policy->suspend($operator, $unbatchedAccess))->toBeFalse()
        ->and($policy->view($owner, $accessB))->toBeTrue();
});

it('requires ownership active period enabled component and valid parent access', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $program = Program::factory()->create();
    $material = ComponentDefinition::query()->where('code', 'material')->firstOrFail();
    ProgramComponent::query()->create([
        'program_id' => $program->id,
        'component_definition_id' => $material->id,
        'is_enabled' => true,
    ]);
    $parent = ProgramAccess::factory()->active()->for($owner)->create();
    $access = ProgramAccess::factory()->active()->for($owner)->for($program)->create([
        'parent_program_access_id' => $parent->id,
        'ends_at' => now()->addDay(),
    ]);
    $gate = app(ComponentAccessGate::class);

    expect($gate->allows($owner, $access, 'material'))->toBeTrue()
        ->and($gate->allows($other, $access, 'material'))->toBeFalse();

    $access->update(['ends_at' => now()->subMinute()]);
    expect($gate->allows($owner, $access->fresh(), 'material'))->toBeFalse();

    $access->update(['ends_at' => now()->addDay(), 'status' => AccessStatus::Suspended]);
    expect($gate->allows($owner, $access->fresh(), 'material'))->toBeFalse();

    $access->update(['status' => AccessStatus::Active]);
    $parent->update(['status' => AccessStatus::Revoked, 'revoked_at' => now()]);
    expect($gate->allows($owner, $access->fresh(), 'material'))->toBeFalse();

    $parent->update(['status' => AccessStatus::Active, 'revoked_at' => null]);
    ProgramComponent::query()->where('program_id', $program->id)->update(['is_enabled' => false]);
    expect($gate->allows($owner, $access->fresh(), 'material'))->toBeFalse();
});

it('denies completed derived reads when the parent entitlement is no longer effective', function () {
    $owner = User::factory()->create();
    $program = Program::factory()->create();
    $material = ComponentDefinition::query()->where('code', 'material')->firstOrFail();
    ProgramComponent::query()->create([
        'program_id' => $program->id,
        'component_definition_id' => $material->id,
        'is_enabled' => true,
    ]);
    $parent = ProgramAccess::factory()->active()->for($owner)->create();
    $derived = ProgramAccess::factory()->for($owner)->for($program)->create([
        'status' => AccessStatus::Completed,
        'completed_at' => now(),
        'parent_program_access_id' => $parent->id,
    ]);
    $gate = app(ComponentAccessGate::class);

    expect($gate->allowsRead($owner, $derived, 'material'))->toBeTrue();

    $parent->update(['status' => AccessStatus::Revoked, 'revoked_at' => now()]);
    expect($gate->allowsRead($owner, $derived->fresh(), 'material'))->toBeFalse();

    $parent->update(['status' => AccessStatus::Active, 'revoked_at' => null, 'ends_at' => now()->subSecond()]);
    expect($gate->allowsRead($owner, $derived->fresh(), 'material'))->toBeFalse();
});
