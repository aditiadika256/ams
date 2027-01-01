<?php

use App\Models\AssessmentContext;
use App\Models\Branch;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\ExamRoomParticipant;
use App\Models\ExamRoomSession;
use App\Models\ExamSection;
use App\Models\ExamSession;
use App\Models\ExamSessionToken;
use App\Models\ProctorLog;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\SessionProctorAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function assessmentBranch(string $suffix): Branch
{
    return Branch::query()->create([
        'name' => "Assessment {$suffix}",
        'code' => "ASMT-{$suffix}",
        'is_active' => true,
    ]);
}

function assessmentUserWithPermissions(Branch $branch, string ...$permissions): User
{
    $user = User::factory()->create(['branch_id' => $branch->id]);
    $user->givePermissionTo(
        collect($permissions)->map(fn (string $name) => Permission::findOrCreate($name, 'web'))
    );

    return $user;
}

it('limits assessment contexts, banks, questions, and blueprints to the owner branch', function (): void {
    $branchA = assessmentBranch('A');
    $branchB = assessmentBranch('B');
    $owner = assessmentUserWithPermissions($branchB, 'assessment-question.create');

    Sanctum::actingAs($owner);
    $bank = QuestionBank::query()->create([
        'name' => 'Bank cabang B',
        'level' => 'umum',
        'subject' => 'Matematika',
    ]);
    $context = AssessmentContext::query()->create([
        'title' => 'Konteks cabang B',
        'body_content' => 'Materi cabang B',
    ]);
    Question::query()->create([
        'bank_id' => $bank->id,
        'context_id' => $context->id,
        'type' => 'single_choice',
        'stem' => 'Soal cabang B',
        'options' => ['A' => 'Jawaban'],
        'answer_key' => ['A'],
        'difficulty' => 'medium',
    ]);
    $package = ExamPackage::query()->create([
        'name' => 'Blueprint cabang B',
        'level' => 'umum',
        'duration_minutes' => 60,
        'row_status' => 1,
    ]);

    $operator = assessmentUserWithPermissions(
        $branchA,
        'assessment-question.view',
        'assessment-blueprint.view',
        'assessment-context.view',
    );
    Sanctum::actingAs($operator);

    $this->getJson('/api/v1/assessment/question-banks')
        ->assertOk()
        ->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/assessment/questions?bank_id={$bank->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/assessment/contexts/{$context->id}")->assertNotFound();
    $this->getJson("/api/v1/assessment/blueprints/{$package->id}")
        ->assertNotFound();

});

it('does not expose answer keys in question list or detail responses', function (): void {
    $branch = assessmentBranch('C');
    $author = assessmentUserWithPermissions($branch, 'assessment-question.view');

    Sanctum::actingAs($author);
    $bank = QuestionBank::query()->create([
        'name' => 'Bank privat',
        'level' => 'umum',
        'subject' => 'Bahasa',
    ]);
    $question = Question::query()->create([
        'bank_id' => $bank->id,
        'type' => 'single_choice',
        'stem' => 'Soal privat',
        'options' => ['A' => 'Pilihan'],
        'answer_key' => ['A'],
        'difficulty' => 'medium',
    ]);

    $list = $this->getJson('/api/v1/assessment/questions')->assertOk();
    $detail = $this->getJson("/api/v1/assessment/questions/{$question->id}")->assertOk();

    expect($list->json('data.0'))->not->toHaveKey('answer_key')
        ->and($detail->json('data'))->not->toHaveKey('answer_key');
});

it('rejects linking a question to a context owned by another branch', function (): void {
    $branchA = assessmentBranch('J');
    $branchB = assessmentBranch('K');
    $authorA = assessmentUserWithPermissions($branchA, 'assessment-question.create');
    Sanctum::actingAs($authorA);
    $bank = QuestionBank::query()->create([
        'name' => 'Bank cabang J',
        'level' => 'umum',
        'subject' => 'Sains',
    ]);

    $authorB = User::factory()->create(['branch_id' => $branchB->id]);
    Sanctum::actingAs($authorB);
    $context = AssessmentContext::query()->create([
        'title' => 'Konteks cabang K',
        'body_content' => 'Konten privat',
    ]);

    Sanctum::actingAs($authorA);
    $this->postJson('/api/v1/assessment/questions', [
        'bank_id' => $bank->id,
        'context_id' => $context->id,
        'stem' => 'Soal lintas cabang',
        'type' => 'single_choice',
        'options' => ['A' => 'Pilihan'],
        'answer_key' => ['A'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('context_id');
});

it('rejects adding a participant from another branch to an assessment roster', function (): void {
    $branchA = assessmentBranch('D');
    $branchB = assessmentBranch('E');
    $package = ExamPackage::query()->create([
        'name' => 'Sesi roster',
        'level' => 'umum',
        'duration_minutes' => 60,
    ]);
    $foreignParticipant = User::factory()->create(['branch_id' => $branchB->id]);
    $session = ExamRoomSession::query()->create([
        'exam_package_id' => $package->id,
        'branch_id' => $branchA->id,
        'title' => 'Sesi Cabang D',
        'delivery_type' => 'online',
        'session_date' => today(),
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'duration_minutes' => 60,
        'max_capacity' => 20,
        'status' => 'scheduled',
        'row_status' => 1,
    ]);
    $operator = assessmentUserWithPermissions($branchA, 'monitor-session.manage');
    Sanctum::actingAs($operator);

    $this->postJson("/api/v1/assessment/sessions/{$session->id}/roster/bulk-assign", [
        'user_ids' => [$foreignParticipant->id],
    ])->assertUnprocessable();

    expect(ExamRoomParticipant::query()
        ->where('exam_room_session_id', $session->id)
        ->where('user_id', $foreignParticipant->id)
        ->exists())->toBeFalse();
});

it('does not expose foreign participants through rosters or printable reports', function (): void {
    $branchA = assessmentBranch('L');
    $branchB = assessmentBranch('M');
    $operator = assessmentUserWithPermissions($branchA, 'monitor-session.view');
    $foreignParticipant = User::factory()->create([
        'name' => 'Peserta Cabang M',
        'email' => 'peserta-m@example.test',
        'branch_id' => $branchB->id,
    ]);
    $foreignProctor = User::factory()->create([
        'name' => 'Pengawas Cabang M',
        'branch_id' => $branchB->id,
    ]);
    $localProctor = User::factory()->create([
        'name' => 'Pengawas Cabang L',
        'branch_id' => $branchA->id,
    ]);
    $localParticipant = User::factory()->create([
        'name' => 'Peserta Cabang L',
        'branch_id' => $branchA->id,
    ]);
    $package = ExamPackage::query()->create([
        'name' => 'Paket dokumen',
        'level' => 'umum',
        'duration_minutes' => 60,
    ]);
    $session = ExamRoomSession::query()->create([
        'exam_package_id' => $package->id,
        'branch_id' => $branchA->id,
        'title' => 'Sesi dokumen cabang L',
        'delivery_type' => 'online',
        'session_date' => today(),
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
        'duration_minutes' => 60,
        'max_capacity' => 20,
        'status' => 'scheduled',
        'row_status' => 1,
    ]);
    ExamRoomParticipant::query()->create([
        'exam_room_session_id' => $session->id,
        'user_id' => $foreignParticipant->id,
        'attendance_status' => 'registered',
        'row_status' => 1,
    ]);
    ExamRoomParticipant::query()->create([
        'exam_room_session_id' => $session->id,
        'user_id' => $localParticipant->id,
        'attendance_status' => 'registered',
        'row_status' => 1,
    ]);
    SessionProctorAssignment::query()->create([
        'exam_room_session_id' => $session->id,
        'user_id' => $foreignProctor->id,
        'role' => 'chief_proctor',
        'row_status' => 1,
    ]);
    SessionProctorAssignment::query()->create([
        'exam_room_session_id' => $session->id,
        'user_id' => $localProctor->id,
        'role' => 'chief_proctor',
        'row_status' => 1,
    ]);
    Sanctum::actingAs($operator);

    $this->getJson("/api/v1/assessment/sessions/{$session->id}/roster")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user.name', $localParticipant->name)
        ->assertDontSee($foreignParticipant->name);
    $this->getJson("/api/v1/assessment/sessions/{$session->id}")
        ->assertOk()
        ->assertJsonPath('data.participants_count', 1)
        ->assertSee($localProctor->name)
        ->assertDontSee($foreignProctor->name);
    $this->get("/api/v1/assessment/sessions/{$session->id}/berita-acara")
        ->assertOk()
        ->assertSee($localProctor->name)
        ->assertDontSee($foreignParticipant->name)
        ->assertDontSee($foreignParticipant->email)
        ->assertDontSee($foreignProctor->name);
    $this->get("/api/v1/assessment/sessions/{$session->id}/kartu-peserta/{$foreignParticipant->id}")
        ->assertNotFound();

});

it('limits live proctor actions and result reports to the operator branch', function (): void {
    $branchA = assessmentBranch('F');
    $branchB = assessmentBranch('G');
    $owner = User::factory()->create(['branch_id' => $branchB->id]);
    $program = Program::factory()->published()->create();
    $access = ProgramAccess::factory()->active()->for($owner)->for($program)->create();
    Sanctum::actingAs($owner);
    $bank = QuestionBank::query()->create([
        'name' => 'Bank hasil cabang G',
        'level' => 'umum',
        'subject' => 'Matematika',
    ]);
    $question = Question::query()->create([
        'bank_id' => $bank->id,
        'type' => 'single_choice',
        'stem' => 'Soal hasil cabang G',
        'answer_key' => ['A'],
        'difficulty' => 'medium',
    ]);
    $package = ExamPackage::query()->create([
        'name' => 'Paket hasil cabang G',
        'level' => 'umum',
        'duration_minutes' => 60,
        'row_status' => 1,
    ]);
    ExamSection::query()->create([
        'package_id' => $package->id,
        'subject' => 'Matematika',
        'num_questions' => 1,
        'bank_id' => $bank->id,
        'row_status' => 1,
    ])->questions()->attach($question->id);
    $session = ExamSession::query()->create([
        'package_id' => $package->id,
        'user_id' => $owner->id,
        'program_access_id' => $access->id,
        'status' => 'ongoing',
    ]);
    $attempt = ExamAttempt::query()->create([
        'session_id' => $session->id,
        'started_at' => now(),
        'score_total' => 80,
        'proctor_status' => 'active',
        'row_status' => 1,
    ]);
    ExamSessionToken::query()->create([
        'session_id' => $session->id,
        'package_id' => $package->id,
        'token_code' => 'BRANCH',
        'is_active' => true,
        'expires_at' => now()->addHour(),
        'row_status' => 1,
    ]);
    ProctorLog::query()->create([
        'exam_attempt_id' => $attempt->id,
        'user_id' => $owner->id,
        'event_type' => 'proctor_warn',
        'severity' => 'warning',
        'row_status' => 1,
    ]);
    $operator = assessmentUserWithPermissions(
        $branchA,
        'monitor-proctoring.view',
        'monitor-proctoring.control',
        'monitor-result.view',
        'monitor-result.manage',
    );
    Sanctum::actingAs($operator);

    $this->getJson('/api/v1/assessment/proctor/live')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/assessment/proctor/tokens/active')
        ->assertOk()
        ->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/assessment/proctor/incidents')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
    $this->postJson("/api/v1/assessment/proctor/attempts/{$attempt->id}/action", [
        'action' => 'disqualify',
        'reason' => 'Cross-branch probe',
    ])->assertNotFound();
    $this->getJson("/api/v1/assessment/results/{$package->id}")->assertNotFound();
    $this->getJson("/api/v1/assessment/results/{$package->id}/export-csv")->assertNotFound();
    $this->getJson("/api/v1/assessment/analysis/{$package->id}")->assertNotFound();
    $this->postJson("/api/v1/assessment/analysis/{$package->id}/drop-question", [
        'question_id' => $question->id,
    ])->assertNotFound();
});

it('backfills legacy assessment records from their creator or owning parent branch', function (): void {
    $branchA = assessmentBranch('H');
    $branchB = assessmentBranch('I');
    $creatorA = User::factory()->create(['branch_id' => $branchA->id]);
    $ownerB = User::factory()->create(['branch_id' => $branchB->id]);
    $program = Program::factory()->published()->create();
    $batch = \App\Models\ProgramBatch::factory()->create([
        'branch_id' => $branchB->id,
        'program_id' => $program->id,
    ]);
    $access = ProgramAccess::factory()->active()->for($ownerB)->for($program)->create([
        'program_batch_id' => $batch->id,
    ]);

    Sanctum::actingAs($ownerB);
    $bank = QuestionBank::query()->create([
        'name' => 'Bank historis',
        'level' => 'umum',
        'subject' => 'Sejarah',
    ]);
    $package = ExamPackage::query()->create([
        'name' => 'Paket historis',
        'level' => 'umum',
        'duration_minutes' => 60,
    ]);
    $session = ExamSession::query()->create([
        'package_id' => $package->id,
        'user_id' => $ownerB->id,
        'program_access_id' => $access->id,
        'status' => 'ongoing',
    ]);
    $attempt = ExamAttempt::query()->create([
        'session_id' => $session->id,
        'started_at' => now(),
    ]);
    $token = \App\Models\ExamSessionToken::query()->create([
        'session_id' => $session->id,
        'package_id' => $package->id,
        'token_code' => 'LEGACY',
        'is_active' => true,
        'expires_at' => now()->addHour(),
    ]);
    $context = AssessmentContext::query()->create([
        'title' => 'Konteks historis',
        'body_content' => 'Wacana lama',
    ]);
    $question = Question::query()->create([
        'bank_id' => $bank->id,
        'type' => 'single_choice',
        'stem' => 'Soal historis',
        'answer_key' => ['A'],
    ]);

    DB::table('assessment_contexts')->where('id', $context->id)->update([
        'branch_id' => null,
        'created_by' => $creatorA->id,
    ]);
    DB::table('questions')->where('id', $question->id)->update([
        'branch_id' => null,
        'created_by' => $creatorA->id,
    ]);
    DB::table('exam_sessions')->where('id', $session->id)->update([
        'branch_id' => null,
        'created_by' => $creatorA->id,
    ]);
    DB::table('exam_attempts')->where('id', $attempt->id)->update(['branch_id' => null]);
    DB::table('exam_session_tokens')->where('id', $token->id)->update(['branch_id' => null]);

    $migration = require database_path('migrations/2027_01_01_000002_backfill_assessment_branch_ownership.php');
    $migration->up();

    expect(DB::table('assessment_contexts')->where('id', $context->id)->value('branch_id'))->toBe($branchA->id)
        ->and(DB::table('question_banks')->where('id', $bank->id)->value('branch_id'))->toBe($branchB->id)
        ->and(DB::table('questions')->where('id', $question->id)->value('branch_id'))->toBe($branchB->id)
        ->and(DB::table('exam_packages')->where('id', $package->id)->value('branch_id'))->toBe($branchB->id)
        ->and(DB::table('exam_sessions')->where('id', $session->id)->value('branch_id'))->toBe($branchB->id)
        ->and(DB::table('exam_attempts')->where('id', $attempt->id)->value('branch_id'))->toBe($branchB->id)
        ->and(DB::table('exam_session_tokens')->where('id', $token->id)->value('branch_id'))->toBe($branchB->id);
});
