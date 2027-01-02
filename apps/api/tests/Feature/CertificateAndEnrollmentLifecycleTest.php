<?php

use App\Enums\AccessSource;
use App\Enums\AccessStatus;
use App\Models\Branch;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\ExamSession;
use App\Models\CertificateTemplate;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use App\Models\ProgramCertificate;
use App\Models\ProgramSession;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesSeeder::class);

    $this->pusat = Branch::firstOrCreate(
        ['code' => 'PUSAT'],
        ['name' => 'Kantor Pusat', 'is_active' => true]
    );

    $this->admin = User::factory()->create(['branch_id' => $this->pusat->id]);
    $this->admin->assignRole('superadmin');

    $this->student = User::factory()->create([
        'branch_id' => $this->pusat->id,
        'name' => 'Rani Wijaya',
        'email' => 'rani@arkanin.test',
    ]);
    $this->student->assignRole('student');

    $this->program = Program::create([
        'name' => 'UTBK Masterclass 2027',
        'slug' => 'utbk-masterclass-2027',
        'base_price' => '1500000.00',
        'currency' => 'IDR',
        'status' => 'PUBLISHED',
    ]);
});

it('blocks certificate approval restore manual issue and public verification until CBT attendance and payment pass', function () {
    $template = CertificateTemplate::create([
        'name' => 'Template Gate',
        'serial_prefix' => 'GATE',
        'signer_name' => 'Direktur',
        'signer_title' => 'Direktur Akademik',
        'program_id' => $this->program->id,
        'min_cbt_score' => 60,
        'min_attendance_percentage' => 80,
        'requires_manual_approval' => true,
        'is_active' => true,
        'row_status' => 1,
    ]);
    $batch = ProgramBatch::factory()->for($this->program)->create();
    $access = ProgramAccess::create([
        'user_id' => $this->student->id,
        'program_id' => $this->program->id,
        'program_batch_id' => $batch->id,
        'source_type' => AccessSource::AdminGrant,
        'grant_key' => 'test-certificate-gate-' . uniqid(),
        'status' => AccessStatus::Active,
    ]);
    ProgramSession::factory()->create([
        'program_batch_id' => $batch->id,
    ]);

    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/admin/certificates/issue-manual', [
        'program_access_id' => $access->id,
        'certificate_template_id' => $template->id,
    ])->assertUnprocessable();

    $certificate = ProgramCertificate::create([
        'program_access_id' => $access->id,
        'certificate_template_id' => $template->id,
        'certificate_number' => 'GATE-FAIL-1',
        'approval_status' => 'approved',
        'snapshot' => [],
        'issued_at' => now(),
        'approved_at' => now(),
    ]);

    $this->postJson("/api/v1/admin/certificates/{$certificate->id}/approve")
        ->assertUnprocessable();
    $this->postJson("/api/v1/admin/certificates/{$certificate->id}/restore")
        ->assertUnprocessable();

    $this->getJson('/api/v1/certificates/verify/GATE-FAIL-1')
        ->assertOk()
        ->assertJsonPath('data.is_valid', false)
        ->assertJsonPath('data.status', 'ELIGIBILITY_INCOMPLETE');
});

it('handles certificate template creation, manual approval queue, public verification, and revocation', function () {
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/admin/certificates/templates', [])->assertStatus(403);
    $this->getJson('/api/v1/admin/certificates')->assertStatus(403);

    Sanctum::actingAs($this->admin);
    $tplRes = $this->postJson('/api/v1/admin/certificates/templates', [
        'program_id' => $this->program->id,
        'name' => 'Template Kelulusan UTBK',
        'serial_prefix' => 'ARK/UTBK',
        'signer_name' => 'Dr. Arkanin',
        'signer_title' => 'Direktur Akademik',
        'min_cbt_score' => 60,
        'min_attendance_percentage' => 80,
        'requires_manual_approval' => true,
        'is_active' => true,
    ]);
    $tplRes->assertStatus(201);

    $access = ProgramAccess::create([
        'user_id' => $this->student->id,
        'program_id' => $this->program->id,
        'source_type' => AccessSource::AdminGrant,
        'grant_key' => 'test-cert-' . uniqid(),
        'status' => AccessStatus::Active,
    ]);

    $package = ExamPackage::create([
        'name' => 'TryOut Kelulusan',
        'level' => 'sma',
        'duration_minutes' => 60,
        'row_status' => 1,
    ]);
    $examSession = ExamSession::create([
        'program_access_id' => $access->id,
        'user_id' => $this->student->id,
        'package_id' => $package->id,
        'status' => 'submitted',
        'branch_id' => $this->pusat->id,
    ]);
    ExamAttempt::create([
        'session_id' => $examSession->id,
        'started_at' => now()->subHour(),
        'submitted_at' => now(),
        'score_total' => 85,
        'row_status' => 1,
        'branch_id' => $this->pusat->id,
    ]);

    // Student claims -> enters pending queue
    Sanctum::actingAs($this->student);
    $claimRes = $this->getJson("/api/v1/workspace/certificates/{$access->id}");
    $claimRes->assertStatus(200)
        ->assertJsonPath('data.is_eligible', true)
        ->assertJsonPath('data.certificate.approval_status', 'pending')
        ->assertJsonPath('data.certificate.is_valid', false);

    $certId = $claimRes->json('data.certificate.id');
    $serial = $claimRes->json('data.certificate.certificate_number');
    expect($serial)->toStartWith('ARK-UTBK-');

    // Public verify before approval -> PENDING_APPROVAL & invalid
    $this->getJson("/api/v1/certificates/verify/{$serial}")
        ->assertStatus(200)
        ->assertJsonPath('data.is_valid', false)
        ->assertJsonPath('data.status', 'PENDING_APPROVAL');

    // Admin lists queue & approves
    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/admin/certificates?approval_status=pending')
        ->assertStatus(200)
        ->assertJsonPath('data.summary.pending', 1);

    $this->postJson("/api/v1/admin/certificates/{$certId}/approve")
        ->assertStatus(200)
        ->assertJsonPath('data.approval_status', 'approved');

    // Public verify now VALID
    $this->getJson("/api/v1/certificates/verify/" . urlencode($serial))
        ->assertStatus(200)
        ->assertJsonPath('data.is_valid', true)
        ->assertJsonPath('data.status', 'VALID');

    // Revoke and restore
    $this->postJson("/api/v1/admin/certificates/{$certId}/revoke", ['reason' => 'Kesalahan input data peserta'])
        ->assertStatus(200);
    $this->getJson("/api/v1/certificates/verify/" . urlencode($serial))
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'REVOKED');

    $this->postJson("/api/v1/admin/certificates/{$certId}/restore")
        ->assertStatus(200);
    $this->getJson("/api/v1/certificates/verify/" . urlencode($serial))
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'VALID');
});

it('lists enrollments with accurate program fields and enforces access permissions', function () {
    $access = ProgramAccess::create([
        'user_id' => $this->student->id,
        'program_id' => $this->program->id,
        'source_type' => AccessSource::AdminGrant,
        'grant_key' => 'test-enroll-' . uniqid(),
        'status' => AccessStatus::Active,
    ]);

    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/admin/enrollments/installments')->assertStatus(403);

    Sanctum::actingAs($this->admin);
    $res = $this->getJson('/api/v1/admin/enrollments/installments?search=Rani');
    $res->assertStatus(200)
        ->assertJsonPath('data.0.program_title', 'UTBK Masterclass 2027')
        ->assertJsonPath('data.0.program_price', 1500000)
        ->assertJsonPath('data.0.access_status', 'ACTIVE');

    // Suspend & restore via ProgramAccessController
    $this->postJson("/api/v1/admin/program-accesses/{$access->id}/suspend", [
        'reason' => 'Administrasi tertunda sementara',
    ])->assertStatus(200);

    $this->postJson("/api/v1/admin/program-accesses/{$access->id}/restore", [
        'reason' => 'Administrasi telah diselesaikan',
    ])->assertStatus(200);
});
