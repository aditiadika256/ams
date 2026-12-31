<?php

use App\Actions\Access\GrantProgramAccess;
use App\Actions\Access\TransitionProgramAccess;
use App\Data\AccessGrantData;
use App\Enums\AccessSource;
use App\Enums\AccessStatus;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);
});

it('updates a user account status through the admin endpoint', function () {
    $user = User::factory()->create();

    $this->postJson("/api/v1/admin/users/{$user->id}/status", [
        'status' => 'non_active',
    ])->assertSuccessful()
        ->assertJsonPath('data.status', 'non_active');

    expect($user->fresh()->status)->toBe('non_active');
});

it('persists status values submitted by the user management form', function () {
    $user = User::factory()->create();

    $this->putJson("/api/v1/admin/users/{$user->id}", [
        'name' => 'Updated User',
        'status' => 'suspend',
    ])->assertSuccessful()
        ->assertJsonPath('data.status', 'suspend');

    expect($user->fresh()->status)->toBe('suspend');
});

it('creates users with the status selected in the user management form', function () {
    $response = $this->postJson('/api/v1/admin/users', [
        'name' => 'Non Active User',
        'email' => 'non-active-user@example.com',
        'password' => 'password123',
        'role' => 'student',
        'status' => 'non_active',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'non_active');

    expect(User::findOrFail($response->json('data.id'))->status)->toBe('non_active');
});

it('rejects unsupported account statuses', function () {
    $user = User::factory()->create();

    $this->postJson("/api/v1/admin/users/{$user->id}/status", [
        'status' => 'deleted',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('status');
});

it('requires user management permission to change status', function () {
    Sanctum::actingAs(User::factory()->create());

    $user = User::factory()->create();

    $this->postJson("/api/v1/admin/users/{$user->id}/status", [
        'status' => 'suspend',
    ])->assertForbidden();
});

it('suspends active learning access and sessions, then restores only access it suspended', function () {
    $user = User::factory()->create();
    $program = Program::factory()->create();
    $otherProgram = Program::factory()->create();
    $grant = app(GrantProgramAccess::class);
    $access = $grant->handle(new AccessGrantData(
        userId: $user->id,
        programId: $program->id,
        source: AccessSource::AdminGrant,
        sourceId: 'user-status-active',
        grantKey: 'admin:user-status-active',
    ), $this->app['auth']->user(), 'Akses untuk uji status.');
    $manuallySuspended = $grant->handle(new AccessGrantData(
        userId: $user->id,
        programId: $otherProgram->id,
        source: AccessSource::AdminGrant,
        sourceId: 'user-status-manual',
        grantKey: 'admin:user-status-manual',
    ), $this->app['auth']->user(), 'Akses suspend manual.');
    app(TransitionProgramAccess::class)->transition(
        $manuallySuspended,
        AccessStatus::Suspended,
        $this->app['auth']->user(),
        'Suspend manual.',
    );

    $user->createToken('active-session');
    DB::table('sessions')->insert([
        'id' => 'user-status-session',
        'user_id' => $user->id,
        'payload' => 'session payload',
        'last_activity' => now()->timestamp,
    ]);

    $this->postJson("/api/v1/admin/users/{$user->id}/status", [
        'status' => 'suspend',
    ])->assertSuccessful();

    expect($access->fresh()->status)->toBe(AccessStatus::Suspended)
        ->and($access->fresh()->suspended_by_user_status)->toBeTrue()
        ->and($manuallySuspended->fresh()->suspended_by_user_status)->toBeFalse();
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
    $this->assertDatabaseMissing('sessions', ['id' => 'user-status-session']);

    $this->postJson("/api/v1/admin/users/{$user->id}/status", [
        'status' => 'active',
    ])->assertSuccessful();

    expect($access->fresh()->status)->toBe(AccessStatus::Active)
        ->and($access->fresh()->suspended_by_user_status)->toBeFalse()
        ->and($manuallySuspended->fresh()->status)->toBe(AccessStatus::Suspended);
});
