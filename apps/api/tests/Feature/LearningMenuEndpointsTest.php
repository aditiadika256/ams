<?php

use App\Models\Program;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);
});

it('lists learning topics for the admin topic menu', function (): void {
    $this->getJson('/api/v1/learning/topics')
        ->assertOk()
        ->assertJsonPath('data', []);
});

it('lists forum links with summary counts for the admin forum menu', function (): void {
    $this->getJson('/api/v1/admin/component-forums')
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.summary.total', 0)
        ->assertJsonPath('meta.summary.pending_link', 0)
        ->assertJsonPath('meta.summary.active', 0);
});

it('creates, filters, updates, and deactivates learning topics', function (): void {
    $topicId = $this->postJson('/api/v1/learning/topics', [
        'name' => 'Penalaran Matematika',
        'group' => 'SNBT / UTBK',
        'description' => 'Topik penalaran numerik.',
    ])->assertCreated()
        ->assertJsonPath('data.code', 'penalaran-matematika')
        ->assertJsonPath('data.is_active', true)
        ->json('data.id');
    $this->postJson('/api/v1/learning/topics', [
        'name' => 'Penalaran Matematika',
    ])->assertCreated()
        ->assertJsonPath('data.code', 'penalaran-matematika-2');

    $this->getJson('/api/v1/learning/topics?search=penalaran&include_inactive=true')
        ->assertOk()
        ->assertJsonPath('data.0.id', $topicId);

    $this->putJson("/api/v1/learning/topics/{$topicId}", [
        'description' => 'Topik diperbarui.',
    ])->assertOk()
        ->assertJsonPath('data.description', 'Topik diperbarui.');

    $this->deleteJson("/api/v1/learning/topics/{$topicId}")
        ->assertOk();

    $this->getJson('/api/v1/learning/topics')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'penalaran-matematika-2');

    $this->getJson('/api/v1/learning/topics?include_inactive=true')
        ->assertOk()
        ->assertJsonPath('data.0.is_active', false);
});

it('creates, updates, filters, and deactivates forum links', function (): void {
    $program = Program::factory()->create(['name' => 'Kelas SNBT']);
    $student = User::factory()->create();
    $student->assignRole('student');

    $forumId = $this->postJson('/api/v1/admin/component-forums', [
        'program_id' => $program->id,
        'student_id' => $student->id,
        'title' => 'Grup SNBT Batch 1',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending_link')
        ->assertJsonPath('data.student.id', $student->id)
        ->assertJsonPath('data.program.id', $program->id)
        ->json('data.id');

    $this->getJson('/api/v1/admin/component-forums?search=SNBT&status=all')
        ->assertOk()
        ->assertJsonPath('data.0.id', $forumId)
        ->assertJsonPath('meta.summary.total', 1)
        ->assertJsonPath('meta.summary.pending_link', 1);

    $this->putJson("/api/v1/admin/component-forums/{$forumId}", [
        'whatsapp_group_link' => 'https://chat.whatsapp.com/example',
    ])->assertOk()
        ->assertJsonPath('data.status', 'active');

    $this->deleteJson("/api/v1/admin/component-forums/{$forumId}")
        ->assertOk();

    $this->assertDatabaseHas('program_forum_links', [
        'id' => $forumId,
        'row_status' => 0,
    ]);
});

it('provides only active student accounts as forum options', function (): void {
    $activeStudent = User::factory()->create(['status' => 'active']);
    $activeStudent->assignRole('student');
    $inactiveStudent = User::factory()->create(['status' => 'suspend']);
    $inactiveStudent->assignRole('student');
    $nonStudent = User::factory()->create(['status' => 'active']);

    $response = $this->getJson('/api/v1/admin/component-forum-options')
        ->assertOk();

    expect(collect($response->json('data.students'))->pluck('id')->all())
        ->toBe([$activeStudent->id]);
    $response->assertJsonPath('data.programs', []);
    expect($inactiveStudent->id)->not->toBe($nonStudent->id);
});

it('rejects forum links for accounts that are not active students', function (): void {
    $program = Program::factory()->create();
    $user = User::factory()->create(['status' => 'active']);

    $this->postJson('/api/v1/admin/component-forums', [
        'program_id' => $program->id,
        'student_id' => $user->id,
        'title' => 'Forum',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('student_id');
});

it('rejects non-HTTPS forum links', function (): void {
    $program = Program::factory()->create();
    $student = User::factory()->create(['status' => 'active']);
    $student->assignRole('student');

    $this->postJson('/api/v1/admin/component-forums', [
        'program_id' => $program->id,
        'student_id' => $student->id,
        'title' => 'Forum',
        'whatsapp_group_link' => 'http://chat.whatsapp.com/example',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('whatsapp_group_link');
});

it('requires menu permissions for learning topic and forum mutations', function (): void {
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('materials-topic.view', 'web'));
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/learning/topics', [
        'name' => 'Tidak Diizinkan',
    ])->assertForbidden();

    $this->getJson('/api/v1/admin/component-forums')->assertForbidden();
});

it('allows forum viewers to read entries without exposing create options', function (): void {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findOrCreate('component-definition.view', 'web'));
    Sanctum::actingAs($viewer);

    $this->getJson('/api/v1/admin/component-forums')->assertOk();
    $this->getJson('/api/v1/admin/component-forum-options')->assertForbidden();
    $this->postJson('/api/v1/admin/component-forums', [])->assertForbidden();
});
