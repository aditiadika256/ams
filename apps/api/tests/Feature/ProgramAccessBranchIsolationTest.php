<?php

use App\Models\Branch;
use App\Models\EnrollmentInstallmentTracker;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use App\Models\ProgramInstallment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    $branchA = Branch::create(['name' => 'Cabang Access A', 'code' => 'CAA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Access B', 'code' => 'CAB', 'is_active' => true]);
    $program = Program::factory()->create();
    $batchA = ProgramBatch::factory()->for($program)->create(['branch_id' => $branchA->id]);
    $batchB = ProgramBatch::factory()->for($program)->create(['branch_id' => $branchB->id]);
    $studentA = User::factory()->create(['branch_id' => $branchB->id]);
    $studentB = User::factory()->create(['branch_id' => $branchA->id]);

    $this->accessA = ProgramAccess::factory()->active()
        ->for($studentA)->for($program)->for($batchA, 'batch')->create();
    $accessB = ProgramAccess::factory()->active()
        ->for($studentB)->for($program)->for($batchB, 'batch')->create();
    $unbatchedAccess = ProgramAccess::factory()->active()
        ->for($studentA)->for($program)->create();
    $installment = ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'Termin 1',
        'amount' => 1000,
    ]);

    $this->foreignTracker = EnrollmentInstallmentTracker::query()->create([
        'program_access_id' => $accessB->id,
        'program_installment_id' => $installment->id,
        'status' => 'pending',
        'due_date' => now()->addDay(),
    ]);
    EnrollmentInstallmentTracker::query()->create([
        'program_access_id' => $unbatchedAccess->id,
        'program_installment_id' => $installment->id,
        'status' => 'pending',
        'due_date' => now()->addDay(),
    ]);
});

it('lists only enrollments assigned to the finance operator batch branch', function (): void {
    $operator = User::factory()->create(['branch_id' => $this->accessA->batch->branch_id]);
    $operator->givePermissionTo(Permission::findOrCreate('enrollment.view', 'web'));
    Sanctum::actingAs($operator);

    $this->getJson('/api/v1/admin/enrollments/installments')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.access_id', $this->accessA->id);
});

it('prevents branch operators from bypassing installments for another batch or unbatched access', function (): void {
    $operator = User::factory()->create(['branch_id' => $this->accessA->batch->branch_id]);
    $operator->givePermissionTo(Permission::findOrCreate('installment.bypass', 'web'));
    Sanctum::actingAs($operator);

    $this->postJson("/api/v1/admin/enrollments/installments/{$this->foreignTracker->id}/bypass", [
        'reason' => 'Validasi cabang tidak boleh dilewati',
    ])->assertForbidden();

    expect($this->foreignTracker->fresh()->status)->toBe('pending');
});

it('requires branch operators to grant access through one of their batches', function (): void {
    $operator = User::factory()->create(['branch_id' => $this->accessA->batch->branch_id]);
    $targetUser = User::factory()->create();
    $operator->givePermissionTo(Permission::findOrCreate('program-access.grant', 'web'));
    Sanctum::actingAs($operator);

    $this->postJson('/api/v1/admin/program-accesses/grant', [
        'user_id' => $targetUser->id,
        'program_id' => $this->accessA->program_id,
        'reason' => 'Manual grant without batch',
        'idempotency_key' => 'manual-no-batch-001',
    ])->assertForbidden();

    expect(ProgramAccess::query()
        ->where('grant_key', 'admin:manual-no-batch-001')
        ->exists())->toBeFalse();
});

it('rejects installment transitions from a resolved state', function (): void {
    $paidTracker = EnrollmentInstallmentTracker::query()->create([
        'program_access_id' => $this->accessA->id,
        'program_installment_id' => $this->foreignTracker->program_installment_id,
        'status' => 'paid',
        'due_date' => now()->addDay(),
        'paid_at' => now(),
    ]);
    $bypassedTracker = EnrollmentInstallmentTracker::query()->create([
        'program_access_id' => $this->accessA->id,
        'program_installment_id' => $this->foreignTracker->program_installment_id,
        'status' => 'bypassed',
        'due_date' => now()->addDay(),
    ]);
    $operator = User::factory()->create(['branch_id' => $this->accessA->batch->branch_id]);
    $operator->givePermissionTo(
        Permission::findOrCreate('installment.bypass', 'web'),
        Permission::findOrCreate('installment.manage', 'web'),
    );
    Sanctum::actingAs($operator);

    $this->postJson("/api/v1/admin/enrollments/installments/{$paidTracker->id}/bypass", [
        'reason' => 'Tidak boleh menimpa status paid',
    ])->assertConflict();
    $this->postJson("/api/v1/admin/enrollments/installments/{$bypassedTracker->id}/mark-paid")
        ->assertConflict();

    expect($paidTracker->fresh()->status)->toBe('paid')
        ->and($bypassedTracker->fresh()->status)->toBe('bypassed');
});

it('does not unlock an installment when the recorded payment is below the term amount', function (): void {
    $tracker = EnrollmentInstallmentTracker::query()->create([
        'program_access_id' => $this->accessA->id,
        'program_installment_id' => $this->foreignTracker->program_installment_id,
        'status' => 'pending',
        'due_date' => now()->addDay(),
    ]);
    $operator = User::factory()->create(['branch_id' => $this->accessA->batch->branch_id]);
    $operator->givePermissionTo(Permission::findOrCreate('installment.manage', 'web'));
    Sanctum::actingAs($operator);

    $this->postJson("/api/v1/admin/enrollments/installments/{$tracker->id}/mark-paid", [
        'amount_paid' => 500,
    ])->assertUnprocessable();

    expect($tracker->fresh()->status)->toBe('pending')
        ->and((float) $tracker->fresh()->amount_paid)->toBe(0.0);
});
