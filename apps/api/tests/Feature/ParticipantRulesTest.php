<?php

use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

function authenticateParticipantAdmin(string $permission): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    Sanctum::actingAs($user);

    return $user;
}

it('manages a manual batch roster using only active program accesses', function () {
    $program = Program::factory()->create();
    $batch = ProgramBatch::factory()->for($program)->create(['capacity' => 3]);
    $otherBatch = ProgramBatch::factory()->for($program)->create();
    authenticateParticipantAdmin('component-participant.manage');

    $base = "/api/v1/admin/programs/{$program->id}/batches/{$batch->id}/participants";

    $this->putJson("{$base}/rule", ['max_group_size' => 1])
        ->assertOk()
        ->assertJsonPath('data.max_group_size', 1);
    $this->putJson("{$base}/rule", ['max_group_size' => 4])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('max_group_size');

    $groupId = $this->postJson("{$base}/groups", ['name' => 'Kelompok A'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Kelompok A')
        ->json('data.id');

    $eligible = ProgramAccess::factory()
        ->for($program)
        ->for($batch, 'batch')
        ->active()
        ->create();
    $anotherEligible = ProgramAccess::factory()
        ->for($program)
        ->for($batch, 'batch')
        ->active()
        ->create();
    $waiting = ProgramAccess::factory()
        ->for($program)
        ->for($batch, 'batch')
        ->create();
    $wrongBatch = ProgramAccess::factory()
        ->for($program)
        ->for($otherBatch, 'batch')
        ->active()
        ->create();

    $members = "{$base}/groups/{$groupId}/members";
    $this->postJson($members, ['program_access_id' => $waiting->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('program_access_id');
    $this->postJson($members, ['program_access_id' => $wrongBatch->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('program_access_id');

    $this->postJson($members, ['program_access_id' => $eligible->id])->assertCreated();
    $this->postJson($members, ['program_access_id' => $anotherEligible->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('program_access_id');

    $otherGroupId = $this->postJson("{$base}/groups", ['name' => 'Kelompok B'])
        ->assertCreated()
        ->json('data.id');
    $this->postJson("{$base}/groups/{$otherGroupId}/members", [
        'program_access_id' => $eligible->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('program_access_id');

    $this->putJson("{$base}/groups/{$groupId}/leader", [
        'program_access_id' => $anotherEligible->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('program_access_id');

    $this->putJson("{$base}/groups/{$groupId}/leader", [
        'program_access_id' => $eligible->id,
    ])->assertOk();

    $this->getJson($base)
        ->assertOk()
        ->assertJsonPath('data.groups.0.member_count', 1)
        ->assertJsonPath('data.groups.0.members.0.program_access_id', $eligible->id)
        ->assertJsonPath('data.groups.0.members.0.is_leader', true)
        ->assertJsonPath('data.available_accesses.0.id', $anotherEligible->id);

    $this->deleteJson("{$members}/{$eligible->id}")->assertNoContent();
    $this->getJson($base)->assertJsonPath('data.groups.0.leader_program_access_id', null);
});

it('does not reduce group limits below an existing roster', function () {
    $program = Program::factory()->create();
    $batch = ProgramBatch::factory()->for($program)->create(['capacity' => 4]);
    authenticateParticipantAdmin('component-participant.manage');
    $base = "/api/v1/admin/programs/{$program->id}/batches/{$batch->id}/participants";

    $this->putJson("{$base}/rule", ['max_group_size' => 2])->assertOk();
    $groupId = $this->postJson("{$base}/groups", ['name' => 'Kelompok Pagi'])
        ->assertCreated()
        ->json('data.id');

    foreach (range(1, 2) as $index) {
        $access = ProgramAccess::factory()
            ->for($program)
            ->for($batch, 'batch')
            ->active()
            ->create();
        $this->postJson("{$base}/groups/{$groupId}/members", [
            'program_access_id' => $access->id,
        ])->assertCreated();
    }

    $this->putJson("{$base}/rule", ['max_group_size' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('max_group_size');
});

it('allows read permission to view participant rules but not change them', function () {
    $program = Program::factory()->create();
    $batch = ProgramBatch::factory()->for($program)->create();
    authenticateParticipantAdmin('component-definition.view');

    $base = "/api/v1/admin/programs/{$program->id}/batches/{$batch->id}/participants";

    $this->getJson($base)->assertOk();
    $this->putJson("{$base}/rule", ['max_group_size' => 10])->assertForbidden();
});

it('rejects participants endpoints without a read permission', function () {
    $program = Program::factory()->create();
    $batch = ProgramBatch::factory()->for($program)->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/admin/programs/{$program->id}/batches/{$batch->id}/participants")
        ->assertForbidden();
});
