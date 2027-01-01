<?php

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

it('denies mentor roles access to applicant records and hiring actions', function (string $mentorRole): void {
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

it('allows users with mentor application permission to access the hiring pipeline', function (): void {
    $recruiter = User::factory()->create();
    $recruiter->givePermissionTo(Permission::findByName('manage_mentor_applications', 'web'));
    Sanctum::actingAs($recruiter);

    $this->getJson('/api/v1/admin/mentor-applications')->assertOk();
});
