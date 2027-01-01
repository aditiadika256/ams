<?php

use App\Models\EnrollmentInstallmentTracker;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramCertificate;
use App\Models\ProgramInstallment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(LazilyRefreshDatabase::class);

it('requires every installment to be paid before manual certificate issue, approval, restore, or verification', function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $student = User::factory()->create();
    $program = Program::factory()->create();
    $access = ProgramAccess::factory()->active()->for($student)->for($program)->create();
    $term = ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'DP',
        'amount' => '30000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);
    EnrollmentInstallmentTracker::query()->create([
        'program_access_id' => $access->id,
        'program_installment_id' => $term->id,
        'status' => 'bypassed',
        'due_date' => now(),
        'amount_due' => '30000.00',
        'term_number_snapshot' => 1,
        'session_quota_unlock' => 0,
        'row_status' => 1,
    ]);
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('superadmin', 'web'));
    $admin->givePermissionTo(Permission::findOrCreate('certificate-validation.approve', 'web'));
    Sanctum::actingAs($admin);

    $this->postJson('/api/v1/admin/certificates/issue-manual', [
        'program_access_id' => $access->id,
    ])->assertUnprocessable();

    $certificate = ProgramCertificate::query()->create([
        'program_access_id' => $access->id,
        'certificate_number' => 'CERT-UNPAID-1',
        'snapshot' => [],
        'approval_status' => 'revoked',
        'issued_at' => now(),
        'revoked_at' => now(),
    ]);

    $this->postJson("/api/v1/admin/certificates/{$certificate->id}/approve")->assertUnprocessable();
    $this->postJson("/api/v1/admin/certificates/{$certificate->id}/restore")->assertUnprocessable();
    $certificate->update(['approval_status' => 'approved', 'revoked_at' => null]);

    $this->getJson('/api/v1/certificates/verify/CERT-UNPAID-1')
        ->assertOk()
        ->assertJsonPath('data.is_valid', false)
        ->assertJsonPath('data.status', 'PAYMENT_INCOMPLETE');
});
