<?php

use App\Models\Branch;
use App\Models\Mentor;
use App\Models\MentorApplication;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('preserves existing user roles and grants the selected mentor role when hired', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    $user = User::factory()->create();
    $user->assignRole(['member', 'student']);
    $application = MentorApplication::query()->create([
        'user_id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
        'phone' => '08123456789',
        'specialization' => 'Matematika',
        'assigned_role' => 'mentor_utama',
        'status' => 'interview',
    ]);

    Sanctum::actingAs($admin);

    $this->patchJson("/api/v1/admin/mentor-applications/{$application->id}/status", [
        'status' => 'hired',
        'assigned_role' => 'mentor_utama',
    ])->assertOk();

    expect($user->fresh()->getRoleNames()->all())
        ->toContain('member', 'student', 'mentor_utama')
        ->not->toContain('mentor');
});

it('denies mentor application management to members without the required permission', function (): void {
    $member = User::factory()->create();
    $member->assignRole('member');
    $application = MentorApplication::query()->create([
        'user_id' => $member->id,
        'name' => $member->name,
        'email' => $member->email,
        'phone' => '08123456789',
        'specialization' => 'Matematika',
        'assigned_role' => 'mentor_harian',
        'status' => 'applied',
    ]);

    Sanctum::actingAs($member);

    $this->getJson('/api/v1/admin/mentor-applications')->assertForbidden();
    $this->patchJson("/api/v1/admin/mentor-applications/{$application->id}/status", [
        'status' => 'hired',
        'assigned_role' => 'mentor_harian',
    ])->assertForbidden();

    expect($application->fresh()->status)->toBe('applied')
        ->and(Mentor::query()->where('user_id', $member->id)->exists())->toBeFalse();
});

it('denies learning-content mentors access to recruitment applications', function (string $mentorRole): void {
    $mentor = User::factory()->create();
    $mentor->assignRole($mentorRole);
    $applicant = User::factory()->create();
    $application = MentorApplication::query()->create([
        'user_id' => $applicant->id,
        'name' => $applicant->name,
        'email' => $applicant->email,
        'phone' => '08123456789',
        'specialization' => 'Matematika',
        'assigned_role' => 'mentor_harian',
        'status' => 'applied',
    ]);
    expect($mentor->can('manage_learning_content'))->toBeTrue();
    Sanctum::actingAs($mentor);

    $this->getJson('/api/v1/admin/mentor-applications')->assertForbidden();
    $this->getJson("/api/v1/admin/mentor-applications/{$application->id}")->assertForbidden();
    $this->patchJson("/api/v1/admin/mentor-applications/{$application->id}/status", [
        'status' => 'hired',
        'assigned_role' => 'mentor_harian',
    ])->assertForbidden();

    expect($application->fresh()->status)->toBe('applied')
        ->and(Mentor::query()->where('user_id', $applicant->id)->exists())->toBeFalse();
})->with(['mentor_utama', 'mentor_harian']);

it('scopes recruitment application reads and updates to the recruiter branch', function (): void {
    $branchA = Branch::create(['name' => 'Recruitment A', 'code' => 'RA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Recruitment B', 'code' => 'RB', 'is_active' => true]);
    $applicationA = MentorApplication::query()->create([
        'branch_id' => $branchA->id,
        'name' => 'Applicant A',
        'email' => 'applicant-a@example.test',
        'phone' => '08123456789',
        'specialization' => 'Matematika',
        'status' => 'applied',
    ]);
    $applicationB = MentorApplication::query()->create([
        'branch_id' => $branchB->id,
        'name' => 'Applicant B',
        'email' => 'applicant-b@example.test',
        'phone' => '08123456789',
        'specialization' => 'Matematika',
        'status' => 'applied',
    ]);
    $recruiter = User::factory()->create(['branch_id' => $branchA->id]);
    $recruiter->givePermissionTo(Permission::findByName('manage_mentor_applications', 'web'));
    Sanctum::actingAs($recruiter);

    $this->getJson('/api/v1/admin/mentor-applications')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.id', $applicationA->id)
        ->assertJsonMissing(['email' => $applicationB->email]);
    $this->getJson("/api/v1/admin/mentor-applications/{$applicationB->id}")->assertNotFound();
    $this->patchJson("/api/v1/admin/mentor-applications/{$applicationB->id}/status", [
        'status' => 'hired',
    ])->assertNotFound();

    expect($applicationB->fresh()->status)->toBe('applied');
});

it('allows users with mentor application permission to access the hiring pipeline', function (): void {
    $recruiter = User::factory()->create();
    $recruiter->givePermissionTo(Permission::findByName('manage_mentor_applications', 'web'));
    Sanctum::actingAs($recruiter);

    $this->getJson('/api/v1/admin/mentor-applications')->assertOk();
});
