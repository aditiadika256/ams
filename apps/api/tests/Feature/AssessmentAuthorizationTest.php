<?php

use App\Models\Branch;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\ExamRoomSession;
use App\Models\ExamSession;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('does not allow context viewers to create, update, or delete assessment contexts', function (): void {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findByName('assessment-context.view', 'web'));
    Sanctum::actingAs($viewer);

    $this->getJson('/api/v1/assessment/contexts')->assertOk();
    $this->postJson('/api/v1/assessment/contexts', [])->assertForbidden();
    $this->putJson('/api/v1/assessment/contexts/999999', [])->assertForbidden();
    $this->deleteJson('/api/v1/assessment/contexts/999999')->assertForbidden();

    $creator = User::factory()->create();
    $creator->givePermissionTo(Permission::findByName('assessment-context.create', 'web'));
    Sanctum::actingAs($creator);

    $this->postJson('/api/v1/assessment/contexts', [])->assertUnprocessable();
    $this->putJson('/api/v1/assessment/contexts/999999', [])->assertForbidden();
    $this->deleteJson('/api/v1/assessment/contexts/999999')->assertForbidden();
});

it('requires monitor session permissions for assessment administration endpoints', function (): void {
    $member = User::factory()->create();
    $member->assignRole(Role::findByName('student', 'sanctum'));
    Sanctum::actingAs($member);

    $this->getJson('/api/v1/assessment/contexts')->assertForbidden();
    $this->getJson('/api/v1/assessment/question-banks')->assertForbidden();
    $this->getJson('/api/v1/assessment/questions')->assertForbidden();
    $this->getJson('/api/v1/assessment/blueprints')->assertForbidden();
    $this->getJson('/api/v1/assessment/sessions')->assertForbidden();
    $this->postJson('/api/v1/assessment/sessions', [])->assertForbidden();
    $this->getJson('/api/v1/assessment/sessions/999999/roster')->assertForbidden();
    $this->postJson('/api/v1/assessment/sessions/999999/token/generate')->assertForbidden();
    $this->postJson('/api/v1/assessment/sessions/999999/proctors', [])->assertForbidden();
    $this->postJson('/api/v1/assessment/sessions/999999/roster/bulk-assign', [])->assertForbidden();

    $proctor = User::factory()->create();
    $proctor->givePermissionTo(Permission::findByName('monitor-session.view', 'web'));
    Sanctum::actingAs($proctor);

    $this->getJson('/api/v1/assessment/sessions')->assertOk();
    $this->postJson('/api/v1/assessment/sessions/999999/token/generate')->assertForbidden();

    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('monitor-session.manage', 'web'));
    Sanctum::actingAs($operator);

    $this->getJson('/api/v1/assessment/sessions')->assertOk();
    $this->postJson('/api/v1/assessment/sessions/999999/token/generate')->assertNotFound();
    $this->postJson('/api/v1/assessment/sessions', [])->assertUnprocessable();
});

it('applies seeded role permissions to assessment session, roster, and token routes', function (): void {
    $this->getJson('/api/v1/assessment/sessions')->assertUnauthorized();

    foreach (['student', 'mentor_harian', 'mentor_utama', 'admin_akademik'] as $role) {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName($role, 'web'));
        $user->assignRole(Role::findByName($role, 'sanctum'));
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/assessment/sessions')->assertForbidden();
        $this->getJson('/api/v1/assessment/sessions/999999/roster')->assertForbidden();
        $this->postJson('/api/v1/assessment/sessions/999999/token/generate')->assertForbidden();
    }

    $operator = User::factory()->create();
    $operatorRole = Role::findByName('admin_operasional', 'sanctum');
    expect($operatorRole->hasPermissionTo('monitor-session.view'))->toBeTrue();
    $operator->assignRole(Role::findByName('admin_operasional', 'web'));
    $operator->assignRole($operatorRole);
    Sanctum::actingAs($operator);

    $this->getJson('/api/v1/assessment/sessions')->assertOk();
    $this->getJson('/api/v1/assessment/sessions/999999/roster')->assertNotFound();
    $this->postJson('/api/v1/assessment/sessions/999999/token/generate')->assertNotFound();

    $proctor = User::factory()->create();
    $proctorRole = Role::findByName('proctor', 'sanctum');
    expect($proctorRole->hasPermissionTo('monitor-proctoring.view'))->toBeTrue();
    $proctor->assignRole(Role::findByName('proctor', 'web'));
    $proctor->assignRole($proctorRole);
    Sanctum::actingAs($proctor);

    $this->getJson('/api/v1/assessment/sessions')->assertOk();
    $this->getJson('/api/v1/assessment/sessions/999999/roster')->assertNotFound();
    $this->postJson('/api/v1/assessment/sessions/999999/token/generate')->assertForbidden();
});

it('separates proctor view and control permissions across live assessment routes', function (): void {
    $member = User::factory()->create();
    $member->assignRole(Role::findByName('student', 'sanctum'));
    Sanctum::actingAs($member);

    $this->getJson('/api/v1/assessment/proctor/live')->assertForbidden();
    $this->getJson('/api/v1/assessment/proctor/tokens/active')->assertForbidden();
    $this->postJson('/api/v1/assessment/proctor/tokens/generate', [])->assertForbidden();
    $this->postJson('/api/v1/assessment/proctor/attempts/999999/action', [])->assertForbidden();

    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findByName('monitor-proctoring.view', 'web'));
    Sanctum::actingAs($viewer);

    $this->getJson('/api/v1/assessment/proctor/live')->assertOk();
    $this->getJson('/api/v1/assessment/proctor/tokens/active')->assertOk();
    $this->postJson('/api/v1/assessment/proctor/tokens/generate', [])->assertForbidden();
    $this->postJson('/api/v1/assessment/proctor/attempts/999999/action', [])->assertForbidden();

    $controller = User::factory()->create();
    $controller->givePermissionTo(Permission::findByName('monitor-proctoring.control', 'web'));
    Sanctum::actingAs($controller);

    $this->postJson('/api/v1/assessment/proctor/tokens/generate', [])
        ->assertUnprocessable();
    $this->postJson('/api/v1/assessment/proctor/attempts/999999/action', [
        'action' => 'warn',
    ])->assertNotFound();
});

it('limits live proctor routes to seeded proctor roles', function (): void {
    $this->getJson('/api/v1/assessment/proctor/live')->assertUnauthorized();

    foreach (['student', 'mentor_harian', 'mentor_utama', 'admin_operasional', 'admin_akademik'] as $role) {
        $user = User::factory()->create();
        $user->assignRole(Role::findByName($role, 'web'));
        $user->assignRole(Role::findByName($role, 'sanctum'));
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/assessment/proctor/live')->assertForbidden();
        $this->postJson('/api/v1/assessment/proctor/tokens/generate', [])->assertForbidden();
    }

    $proctor = User::factory()->create();
    $proctorRole = Role::findByName('proctor', 'sanctum');
    expect($proctorRole->hasPermissionTo('monitor-proctoring.view'))->toBeTrue();
    $proctor->assignRole(Role::findByName('proctor', 'web'));
    $proctor->assignRole($proctorRole);
    Sanctum::actingAs($proctor);

    $this->getJson('/api/v1/assessment/proctor/live')->assertOk();
    $this->postJson('/api/v1/assessment/proctor/tokens/generate', [])->assertUnprocessable();
});

it('denies cross-user access to exam attempts before answering or submitting', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole(Role::findByName('student', 'web'));
    $owner->assignRole(Role::findByName('student', 'sanctum'));
    $otherStudent = User::factory()->create();
    $otherStudent->assignRole(Role::findByName('student', 'web'));
    $otherStudent->assignRole(Role::findByName('student', 'sanctum'));

    $program = Program::factory()->published()->create();
    $access = ProgramAccess::factory()->active()->create([
        'user_id' => $owner->id,
        'program_id' => $program->id,
    ]);
    $package = ExamPackage::query()->create([
        'name' => 'Paket Kepemilikan Ujian',
        'level' => 'umum',
        'duration_minutes' => 60,
        'row_status' => 1,
    ]);
    $session = ExamSession::query()->create([
        'package_id' => $package->id,
        'user_id' => $owner->id,
        'program_access_id' => $access->id,
        'status' => 'ongoing',
        'start_at' => now(),
    ]);
    $attempt = ExamAttempt::query()->create([
        'session_id' => $session->id,
        'started_at' => now(),
        'score_total' => 0,
    ]);

    Sanctum::actingAs($otherStudent);

    $this->getJson("/api/v1/exams/{$attempt->id}/questions")->assertUnauthorized();
    $this->postJson("/api/v1/exams/{$attempt->id}/answers", [
        'question_id' => 999999,
        'answer' => ['A'],
        'expected_revision' => 0,
        'idempotency_key' => '123e4567-e89b-12d3-a456-426614174000',
    ])->assertUnauthorized();
    $this->postJson("/api/v1/exams/{$attempt->id}/submit")->assertUnauthorized();
    $this->getJson("/api/v1/exams/{$attempt->id}/result")->assertUnauthorized();
});

it('isolates assessment room sessions by branch and prevents cross-branch assignment', function (): void {
    $branchA = Branch::create(['name' => 'Cabang Assessment A', 'code' => 'CAA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Assessment B', 'code' => 'CAB', 'is_active' => true]);
    $package = ExamPackage::query()->create([
        'name' => 'Paket Branch Isolation',
        'level' => 'umum',
        'duration_minutes' => 60,
        'branch_id' => $branchA->id,
        'row_status' => 1,
    ]);

    $foreignSession = ExamRoomSession::withoutGlobalScopes()->create([
        'exam_package_id' => $package->id,
        'branch_id' => $branchB->id,
        'title' => 'Sesi Cabang B',
        'delivery_type' => 'online',
        'session_date' => today(),
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'duration_minutes' => 60,
        'max_capacity' => 20,
        'status' => 'scheduled',
        'row_status' => 1,
    ]);

    $operator = User::factory()->create(['branch_id' => $branchA->id]);
    $operator->givePermissionTo(Permission::findByName('monitor-session.view', 'web'));
    $operator->givePermissionTo(Permission::findByName('monitor-session.manage', 'web'));
    Sanctum::actingAs($operator);

    $this->getJson('/api/v1/assessment/sessions')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);

    $this->getJson("/api/v1/assessment/sessions/{$foreignSession->id}")->assertNotFound();
    $this->putJson("/api/v1/assessment/sessions/{$foreignSession->id}", [
        'title' => 'Ubah Sesi Cabang Lain',
    ])->assertNotFound();
    $this->deleteJson("/api/v1/assessment/sessions/{$foreignSession->id}")->assertNotFound();
    $this->getJson("/api/v1/assessment/sessions/{$foreignSession->id}/roster")->assertNotFound();
    $this->postJson("/api/v1/assessment/sessions/{$foreignSession->id}/token/generate")->assertNotFound();

    $this->postJson('/api/v1/assessment/sessions', [
        'exam_package_id' => $package->id,
        'branch_id' => $branchB->id,
        'title' => 'Sesi Spoof Cabang',
        'session_date' => today()->toDateString(),
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'duration_minutes' => 60,
    ])->assertForbidden();
});
