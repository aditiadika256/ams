<?php

use App\Models\Branch;
use App\Models\Mentor;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('submits a pending branch change request without changing the user branch', function (): void {
    $currentBranch = Branch::create([
        'name' => 'Cabang Asal',
        'code' => 'ASAL',
        'is_active' => true,
    ]);
    $targetBranch = Branch::create([
        'name' => 'Cabang Tujuan',
        'code' => 'TUJUAN',
        'is_active' => true,
    ]);
    $user = User::factory()->create(['branch_id' => $currentBranch->id]);
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/auth/branch-change-requests', [
        'to_branch_id' => $targetBranch->id,
        'reason' => 'Pindah domisili ke kota tujuan.',
    ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.from_branch_id', $currentBranch->id)
        ->assertJsonPath('data.to_branch_id', $targetBranch->id);

    expect($user->fresh()->branch_id)->toBe($currentBranch->id);
});

it('allows a mentor to request only an operational branch change', function (): void {
    $accountBranch = Branch::create(['name' => 'Cabang Akun', 'code' => 'AKUN']);
    $currentOperationalBranch = Branch::create(['name' => 'Cabang Operasional', 'code' => 'OPERASIONAL']);
    $targetOperationalBranch = Branch::create(['name' => 'Cabang Operasional Baru', 'code' => 'OPERASIONAL-BARU']);
    $user = User::factory()->create(['branch_id' => $accountBranch->id]);
    $mentor = Mentor::create([
        'user_id' => $user->id,
        'specialization' => 'Matematika',
        'branch_id' => $currentOperationalBranch->id,
    ]);
    Sanctum::actingAs($user);

    $requestId = $this->postJson('/api/v1/auth/branch-change-requests', [
        'to_mentor_branch_id' => $targetOperationalBranch->id,
        'reason' => 'Penempatan operasional berubah.',
    ])
        ->assertCreated()
        ->assertJsonPath('data.to_branch_id', null)
        ->assertJsonPath('data.from_mentor_branch_id', $currentOperationalBranch->id)
        ->assertJsonPath('data.to_mentor_branch_id', $targetOperationalBranch->id)
        ->json('data.id');

    $reviewer = User::factory()->create(['branch_id' => $targetOperationalBranch->id]);
    $reviewer->assignRole(Role::findByName('admin_cabang', 'web'));
    $reviewer->assignRole(Role::findByName('admin_cabang', 'sanctum'));
    Sanctum::actingAs($reviewer);

    $this->postJson("/api/v1/admin/branch-change-requests/{$requestId}/approve")
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'approved');

    expect($user->fresh()->branch_id)->toBe($accountBranch->id)
        ->and($mentor->fresh()->branch_id)->toBe($targetOperationalBranch->id);
});

it('allows only one pending branch change request per user', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $otherBranch = Branch::create(['name' => 'Cabang Lain', 'code' => 'LAIN']);
    $user = User::factory()->create(['branch_id' => $currentBranch->id]);
    Sanctum::actingAs($user);

    $payload = ['to_branch_id' => $targetBranch->id, 'reason' => 'Pindah domisili.'];
    $this->postJson('/api/v1/auth/branch-change-requests', $payload)->assertCreated();

    $this->postJson('/api/v1/auth/branch-change-requests', [
        'to_branch_id' => $otherBranch->id,
        'reason' => 'Perubahan rencana.',
    ])->assertConflict();
});

it('allows a related branch admin to approve and move the requester', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $user = User::factory()->create(['branch_id' => $currentBranch->id]);
    Sanctum::actingAs($user);

    $requestId = $this->postJson('/api/v1/auth/branch-change-requests', [
        'to_branch_id' => $targetBranch->id,
        'reason' => 'Pindah domisili.',
    ])->assertCreated()->json('data.id');

    $reviewer = User::factory()->create(['branch_id' => $targetBranch->id]);
    $reviewer->assignRole(Role::findByName('admin_cabang', 'web'));
    $reviewer->assignRole(Role::findByName('admin_cabang', 'sanctum'));
    Sanctum::actingAs($reviewer);

    $this->postJson("/api/v1/admin/branch-change-requests/{$requestId}/approve")
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'approved');

    expect($user->fresh()->branch_id)->toBe($targetBranch->id);
});

it('allows a source-branch admin to reject without moving the requester', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $user = User::factory()->create(['branch_id' => $currentBranch->id]);
    Sanctum::actingAs($user);

    $requestId = $this->postJson('/api/v1/auth/branch-change-requests', [
        'to_branch_id' => $targetBranch->id,
        'reason' => 'Pindah domisili.',
    ])->assertCreated()->json('data.id');

    $reviewer = User::factory()->create(['branch_id' => $currentBranch->id]);
    $reviewer->assignRole(Role::findByName('admin_cabang', 'web'));
    $reviewer->assignRole(Role::findByName('admin_cabang', 'sanctum'));
    Sanctum::actingAs($reviewer);

    $this->postJson("/api/v1/admin/branch-change-requests/{$requestId}/reject", [
        'decision_note' => 'Belum memenuhi ketentuan.',
    ])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.decision_note', 'Belum memenuhi ketentuan.');

    expect($user->fresh()->branch_id)->toBe($currentBranch->id);
});

it('hides requests from unrelated branch admins', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $unrelatedBranch = Branch::create(['name' => 'Cabang Lain', 'code' => 'LAIN']);
    $user = User::factory()->create(['branch_id' => $currentBranch->id]);
    Sanctum::actingAs($user);

    $requestId = $this->postJson('/api/v1/auth/branch-change-requests', [
        'to_branch_id' => $targetBranch->id,
        'reason' => 'Pindah domisili.',
    ])->assertCreated()->json('data.id');

    $reviewer = User::factory()->create(['branch_id' => $unrelatedBranch->id]);
    $reviewer->assignRole(Role::findByName('admin_cabang', 'web'));
    $reviewer->assignRole(Role::findByName('admin_cabang', 'sanctum'));
    Sanctum::actingAs($reviewer);

    $this->getJson('/api/v1/admin/branch-change-requests')
        ->assertSuccessful()
        ->assertJsonPath('meta.total', 0);
    $this->postJson("/api/v1/admin/branch-change-requests/{$requestId}/approve")
        ->assertNotFound();

    expect($user->fresh()->branch_id)->toBe($currentBranch->id);
});

it('prevents an applicant from reviewing their own branch request', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $user = User::factory()->create(['branch_id' => $currentBranch->id]);
    $user->assignRole(Role::findByName('admin_cabang', 'web'));
    $user->assignRole(Role::findByName('admin_cabang', 'sanctum'));
    Sanctum::actingAs($user);

    $requestId = $this->postJson('/api/v1/auth/branch-change-requests', [
        'to_branch_id' => $targetBranch->id,
        'reason' => 'Pindah domisili.',
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/admin/branch-change-requests/{$requestId}/approve")
        ->assertForbidden();

    expect($user->fresh()->branch_id)->toBe($currentBranch->id)
        ->and($user->branchChangeRequests()->first()->status)->toBe('pending');
});

it('allows a global branch reviewer to approve across branches', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $user = User::factory()->create(['branch_id' => $currentBranch->id]);
    Sanctum::actingAs($user);

    $requestId = $this->postJson('/api/v1/auth/branch-change-requests', [
        'to_branch_id' => $targetBranch->id,
        'reason' => 'Pindah domisili.',
    ])->assertCreated()->json('data.id');

    $reviewer = User::factory()->create(['branch_id' => null]);
    $reviewer->assignRole(Role::findByName('direktur', 'web'));
    $reviewer->assignRole(Role::findByName('direktur', 'sanctum'));
    Sanctum::actingAs($reviewer);

    $this->postJson("/api/v1/admin/branch-change-requests/{$requestId}/approve")
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'approved');

    expect($user->fresh()->branch_id)->toBe($targetBranch->id);
});

it('returns only the authenticated users branch request history', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $requester = User::factory()->create(['branch_id' => $currentBranch->id]);
    Sanctum::actingAs($requester);

    $this->postJson('/api/v1/auth/branch-change-requests', [
        'to_branch_id' => $targetBranch->id,
        'reason' => 'Pindah domisili.',
    ])->assertCreated();

    $this->getJson('/api/v1/auth/branch-change-requests')
        ->assertSuccessful()
        ->assertJsonPath('meta.total', 1);

    $otherUser = User::factory()->create(['branch_id' => $currentBranch->id]);
    Sanctum::actingAs($otherUser);

    $this->getJson('/api/v1/auth/branch-change-requests')
        ->assertSuccessful()
        ->assertJsonPath('meta.total', 0);
});

it('rejects unauthenticated submissions and unprivileged review requests', function (): void {
    $this->postJson('/api/v1/auth/branch-change-requests', [])->assertUnauthorized();
    $this->getJson('/api/v1/admin/branch-change-requests')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/admin/branch-change-requests')->assertForbidden();
});

it('rejects direct account branch changes through the profile endpoint', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $user = User::factory()->create(['branch_id' => $currentBranch->id]);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/auth/profile', ['branch_id' => $targetBranch->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('branch_id');

    expect($user->fresh()->branch_id)->toBe($currentBranch->id);
});

it('rejects direct user branch edits but permits initial branch assignment', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $user = User::factory()->create(['branch_id' => $currentBranch->id]);
    $reviewer = User::factory()->create(['branch_id' => null]);
    $reviewer->assignRole(Role::findByName('direktur', 'web'));
    $reviewer->assignRole(Role::findByName('direktur', 'sanctum'));
    Sanctum::actingAs($reviewer);

    $this->putJson("/api/v1/admin/users/{$user->id}", ['branch_id' => $targetBranch->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('branch_id');

    expect($user->fresh()->branch_id)->toBe($currentBranch->id);

    $this->postJson('/api/v1/admin/users', [
        'name' => 'User Baru',
        'email' => 'user-baru@example.test',
        'password' => 'password123',
        'role' => 'member',
        'branch_id' => $targetBranch->id,
    ])
        ->assertCreated()
        ->assertJsonPath('data.branch_id', $targetBranch->id);
});

it('rejects direct mentor branch edits but permits initial operational assignment', function (): void {
    $currentBranch = Branch::create(['name' => 'Cabang Asal', 'code' => 'ASAL']);
    $targetBranch = Branch::create(['name' => 'Cabang Tujuan', 'code' => 'TUJUAN']);
    $mentorUser = User::factory()->create(['branch_id' => $currentBranch->id]);
    $mentor = Mentor::create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
        'branch_id' => $currentBranch->id,
    ]);
    $reviewer = User::factory()->create(['branch_id' => null]);
    $reviewer->assignRole(Role::findByName('direktur', 'web'));
    $reviewer->assignRole(Role::findByName('direktur', 'sanctum'));
    Sanctum::actingAs($reviewer);

    $this->putJson("/api/v1/learning/mentors/{$mentor->id}", [
        'branch_id' => $targetBranch->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('branch_id');

    expect($mentor->fresh()->branch_id)->toBe($currentBranch->id);

    $newMentorUser = User::factory()->create(['branch_id' => $currentBranch->id]);
    $this->postJson('/api/v1/learning/mentors', [
        'user_id' => $newMentorUser->id,
        'specialization' => 'Fisika',
        'branch_id' => $targetBranch->id,
    ])
        ->assertCreated()
        ->assertJsonPath('branch_id', $targetBranch->id);

    Sanctum::actingAs($newMentorUser);
    $this->getJson('/api/v1/auth/me')
        ->assertSuccessful()
        ->assertJsonPath('data.mentor.branch_id', $targetBranch->id);
});
