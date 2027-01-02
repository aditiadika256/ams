<?php

use App\Enums\QuestionType;
use App\Models\ComponentDefinition;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\ExamSection;
use App\Models\ExamSession;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function createAssessmentBank(string $name): QuestionBank
{
    return QuestionBank::query()->create([
        'name' => $name,
        'level' => 'umum',
        'subject' => $name,
    ]);
}

function createAssessmentQuestion(QuestionBank $bank, string $stem, string $status = 'approved'): Question
{
    return Question::query()->create([
        'bank_id' => $bank->id,
        'type' => QuestionType::SingleChoice,
        'stem' => $stem,
        'options' => ['A' => 'Opsi A', 'B' => 'Opsi B'],
        'answer_key' => ['A'],
        'difficulty' => 'medium',
        'status' => $status,
    ]);
}

function grantAssessmentPermissions(User $user, string ...$permissions): void
{
    $permissionModels = collect($permissions)
        ->map(fn (string $permission): Permission => Permission::findOrCreate($permission, 'web'));

    $user->givePermissionTo($permissionModels);
}

test('question bank can be created by an authorized question author', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-question.create');
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/assessment/question-banks', [
        'name' => 'Bank Literasi',
        'level' => 'sma',
        'subject' => 'Bahasa Indonesia',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Bank Literasi')
        ->assertJsonPath('data.level', 'sma')
        ->assertJsonPath('data.subject', 'Bahasa Indonesia');

    $bank = QuestionBank::query()->where('name', 'Bank Literasi')->firstOrFail();

    $this->getJson('/api/v1/assessment/question-banks')
        ->assertOk()
        ->assertJsonPath('data.0.id', $bank->id);

    expect(QuestionBank::query()->where('name', 'Bank Literasi')->count())->toBe(1);
});

test('question bank creation validates its required fields and permission', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/assessment/question-banks', [])
        ->assertForbidden();

    $questionAuthor = User::factory()->create();
    grantAssessmentPermissions($questionAuthor, 'assessment-question.create');
    Sanctum::actingAs($questionAuthor);

    $this->postJson('/api/v1/assessment/question-banks', [
        'name' => '',
        'level' => 'unsupported',
        'subject' => '',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'level', 'subject']);
});

test('question banks can be edited by an authorized question editor', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-question.update');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Bank Lama');

    $this->putJson("/api/v1/assessment/question-banks/{$bank->id}", [
        'name' => 'Bank Baru',
        'level' => 'sma',
        'subject' => 'Bahasa Indonesia',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Bank Baru')
        ->assertJsonPath('data.subject', 'Bahasa Indonesia');
});

test('question banks can be archived without deleting questions and restored later', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-question.view', 'assessment-question.delete', 'assessment-question.update');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Bank Arsip');
    $question = createAssessmentQuestion($bank, 'Soal tetap dipertahankan');

    $this->deleteJson("/api/v1/assessment/question-banks/{$bank->id}")
        ->assertOk();

    expect(Question::query()->find($question->id))->not->toBeNull();
    $this->getJson('/api/v1/assessment/question-banks')
        ->assertOk()
        ->assertJsonMissing(['id' => $bank->id]);
    $this->getJson('/api/v1/assessment/question-banks?include_archived=1')
        ->assertOk()
        ->assertJsonPath('data.0.row_status', 0);

    $this->postJson("/api/v1/assessment/question-banks/{$bank->id}/restore")
        ->assertOk();
    $this->getJson('/api/v1/assessment/question-banks')
        ->assertOk()
        ->assertJsonPath('data.0.id', $bank->id);
});

test('question banks used by active blueprint sections cannot be archived', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-question.delete');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Bank Terpakai');
    $package = ExamPackage::query()->create([
        'name' => 'Blueprint aktif',
        'level' => 'umum',
        'duration_minutes' => 60,
    ]);
    ExamSection::query()->create([
        'package_id' => $package->id,
        'subject' => 'Bahasa',
        'sort_order' => 1,
        'num_questions' => 1,
        'bank_id' => $bank->id,
    ]);

    $this->deleteJson("/api/v1/assessment/question-banks/{$bank->id}")
        ->assertStatus(409);

    expect($bank->fresh()->row_status)->toBe(1);
});

test('question banks referenced only by inactive blueprints can be archived', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-question.delete');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Bank Blueprint Nonaktif');
    $package = ExamPackage::query()->create([
        'name' => 'Blueprint nonaktif',
        'level' => 'umum',
        'duration_minutes' => 60,
        'row_status' => 0,
    ]);
    ExamSection::query()->create([
        'package_id' => $package->id,
        'subject' => 'Bahasa',
        'sort_order' => 1,
        'num_questions' => 1,
        'bank_id' => $bank->id,
    ]);

    $this->deleteJson("/api/v1/assessment/question-banks/{$bank->id}")
        ->assertOk();

    expect($bank->fresh()->row_status)->toBe(0);
});

test('archived banks cannot be assigned to new questions or blueprint sections', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-question.create', 'assessment-blueprint.manage');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Bank Arsip');
    $approvedQuestion = createAssessmentQuestion($bank, 'Soal historis');
    $bank->update(['row_status' => 0]);

    $this->postJson('/api/v1/assessment/questions', [
        'bank_id' => $bank->id,
        'stem' => 'Soal baru pada bank arsip',
        'type' => QuestionType::SingleChoice->value,
        'options' => ['A' => 'Pilihan'],
        'answer_key' => ['A'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('bank_id');

    $this->postJson('/api/v1/assessment/blueprints', [
        'name' => 'Blueprint bank arsip',
        'duration_minutes' => 60,
        'sections' => [[
            'subject' => 'Bahasa',
            'bank_id' => $bank->id,
            'question_ids' => [$approvedQuestion->id],
        ]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('sections.0.bank_id');
});

test('question creation rechecks bank status after request validation', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-question.create');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Bank berubah saat request');
    $bankChangedAfterValidation = false;

    DB::listen(function (QueryExecuted $query) use ($bank, &$bankChangedAfterValidation): void {
        if (
            ! $bankChangedAfterValidation
            && str_starts_with(strtolower($query->sql), 'select')
            && str_contains($query->sql, 'question_banks')
            && str_contains($query->sql, 'row_status')
        ) {
            $bankChangedAfterValidation = true;
            DB::table('question_banks')->where('id', $bank->id)->update(['row_status' => 0]);
        }
    });

    $this->postJson('/api/v1/assessment/questions', [
        'bank_id' => $bank->id,
        'stem' => 'Soal yang tidak boleh masuk',
        'type' => QuestionType::SingleChoice->value,
        'options' => ['A' => 'Pilihan'],
        'answer_key' => ['A'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('bank_id');

    expect($bankChangedAfterValidation)->toBeTrue()
        ->and(Question::query()->where('stem', 'Soal yang tidak boleh masuk')->exists())->toBeFalse();
});

test('blueprint creation rechecks bank status inside its transaction', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-blueprint.manage');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Bank berubah saat blueprint dibuat');
    $question = createAssessmentQuestion($bank, 'Soal blueprint');
    $bankChangedAfterValidation = false;

    DB::listen(function (QueryExecuted $query) use ($bank, &$bankChangedAfterValidation): void {
        if (
            ! $bankChangedAfterValidation
            && str_starts_with(strtolower($query->sql), 'select')
            && str_contains($query->sql, 'question_banks')
            && str_contains($query->sql, 'row_status')
        ) {
            $bankChangedAfterValidation = true;
            DB::table('question_banks')->where('id', $bank->id)->update(['row_status' => 0]);
        }
    });

    $this->postJson('/api/v1/assessment/blueprints', [
        'name' => 'Blueprint dengan bank yang baru diarsipkan',
        'duration_minutes' => 60,
        'sections' => [[
            'subject' => 'Bahasa',
            'bank_id' => $bank->id,
            'question_ids' => [$question->id],
        ]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('sections.0.bank_id');

    expect($bankChangedAfterValidation)->toBeTrue()
        ->and(ExamPackage::query()->where('name', 'Blueprint dengan bank yang baru diarsipkan')->exists())->toBeFalse();
});

test('question bank options can be listed and new questions are assigned to a selected bank', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-question.view', 'assessment-question.create');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Penalaran Umum');

    $this->getJson('/api/v1/assessment/question-banks')
        ->assertOk()
        ->assertJsonPath('data.0.id', $bank->id)
        ->assertJsonPath('data.0.name', 'Penalaran Umum');

    $questionPayload = [
        'stem' => 'Berapakah 1 + 1?',
        'type' => QuestionType::SingleChoice->value,
        'options' => ['A' => '2', 'B' => '3'],
        'answer_key' => ['A'],
    ];

    $this->postJson('/api/v1/assessment/questions', $questionPayload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('bank_id');

    $this->postJson('/api/v1/assessment/questions', [
        ...$questionPayload,
        'bank_id' => $bank->id,
    ])->assertCreated()
        ->assertJsonPath('data.bank_id', $bank->id);

    $approved = createAssessmentQuestion($bank, 'Soal siap pakai');
    $otherBank = createAssessmentBank('Penalaran Verbal');
    createAssessmentQuestion($otherBank, 'Soal dari bank lain');

    $this->getJson("/api/v1/assessment/questions?bank_id={$bank->id}&status=approved")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $approved->id);
});

test('blueprints create and update ordered approved questions for each section', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-blueprint.manage');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Matematika');
    $first = createAssessmentQuestion($bank, 'Soal pertama');
    $second = createAssessmentQuestion($bank, 'Soal kedua');

    $created = $this->postJson('/api/v1/assessment/blueprints', [
        'name' => 'Tryout Matematika',
        'duration_minutes' => 60,
        'randomize' => false,
        'sections' => [[
            'subject' => 'Aljabar',
            'bank_id' => $bank->id,
            'question_ids' => [$first->id, $second->id],
        ]],
    ])->assertCreated()
        ->assertJsonCount(2, 'data.sections.0.questions')
        ->assertJsonPath('data.sections.0.questions.0.id', $first->id)
        ->assertJsonPath('data.sections.0.questions.1.id', $second->id);

    $sectionId = $created->json('data.sections.0.id');

    $this->putJson('/api/v1/assessment/blueprints/'.$created->json('data.id'), [
        'name' => 'Tryout Matematika Revisi',
        'duration_minutes' => 75,
        'randomize' => false,
        'sections' => [[
            'id' => $sectionId,
            'subject' => 'Aljabar',
            'bank_id' => $bank->id,
            'question_ids' => [$second->id, $first->id],
        ]],
    ])->assertOk()
        ->assertJsonPath('data.sections.0.id', $sectionId)
        ->assertJsonPath('data.sections.0.questions.0.id', $second->id)
        ->assertJsonPath('data.sections.0.questions.1.id', $first->id);

    $injectedFailure = false;
    DB::listen(function (QueryExecuted $query) use (&$injectedFailure): void {
        if (
            ! $injectedFailure
            && str_starts_with(strtolower($query->sql), 'update')
            && str_contains($query->sql, 'exam_sections')
        ) {
            $injectedFailure = true;
            throw new RuntimeException('Simulated section update failure.');
        }
    });

    $this->putJson('/api/v1/assessment/blueprints/'.$created->json('data.id'), [
        'name' => 'Perubahan yang harus di-rollback',
        'duration_minutes' => 90,
        'sections' => [[
            'id' => $sectionId,
            'subject' => 'Perubahan yang harus di-rollback',
            'bank_id' => $bank->id,
            'question_ids' => [$first->id, $second->id],
        ]],
    ])->assertServerError();

    $package = ExamPackage::query()->findOrFail($created->json('data.id'));
    expect(ExamSection::query()->where('package_id', $created->json('data.id'))->count())->toBe(1)
        ->and($injectedFailure)->toBeTrue()
        ->and($package->name)->toBe('Tryout Matematika Revisi')
        ->and($package->duration_minutes)->toBe(75)
        ->and(ExamSection::query()->findOrFail($sectionId)->subject)->toBe('Aljabar')
        ->and(ExamSection::query()->findOrFail($sectionId)->num_questions)->toBe(2)
        ->and(ExamSection::query()->findOrFail($sectionId)->questions()->pluck('questions.id')->all())
        ->toBe([$second->id, $first->id]);
});

test('blueprints reject unapproved questions and questions from another bank', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-blueprint.manage');
    Sanctum::actingAs($user);
    $bank = createAssessmentBank('Fisika');
    $otherBank = createAssessmentBank('Kimia');
    $draft = createAssessmentQuestion($bank, 'Soal Draft', 'draft');
    $wrongBank = createAssessmentQuestion($otherBank, 'Soal Bank Lain');

    foreach ([$draft, $wrongBank] as $question) {
        $this->postJson('/api/v1/assessment/blueprints', [
            'name' => 'Tryout Sains',
            'duration_minutes' => 60,
            'sections' => [[
                'subject' => 'Sains',
                'bank_id' => $bank->id,
                'question_ids' => [$question->id],
            ]],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('sections.0.question_ids');
    }

    expect(ExamPackage::query()->count())->toBe(0);
});

test('assessment management endpoints enforce their permissions', function (): void {
    $questionBank = createAssessmentBank('Matematika');
    $question = createAssessmentQuestion($questionBank, 'Soal Approved');

    $questionEditor = User::factory()->create();
    grantAssessmentPermissions($questionEditor, 'assessment-question.view');
    Sanctum::actingAs($questionEditor);

    $this->getJson('/api/v1/assessment/question-banks')->assertOk();
    $this->postJson('/api/v1/assessment/blueprints', [
        'name' => 'Blueprint tanpa hak kelola',
        'duration_minutes' => 60,
        'sections' => [[
            'subject' => 'Matematika',
            'bank_id' => $questionBank->id,
            'question_ids' => [$question->id],
        ]],
    ])->assertForbidden();

    $student = User::factory()->create();
    Sanctum::actingAs($student);
    $this->getJson('/api/v1/assessment/question-banks')->assertForbidden();
});

test('question authors cannot bypass review when setting question status', function (): void {
    $user = User::factory()->create();
    grantAssessmentPermissions($user, 'assessment-question.create', 'assessment-question.update');
    Sanctum::actingAs($user);

    $bank = createAssessmentBank('Bahasa');
    $payload = [
        'bank_id' => $bank->id,
        'stem' => 'Soal yang perlu direview',
        'type' => QuestionType::SingleChoice->value,
        'options' => ['A' => 'Opsi A'],
        'answer_key' => ['A'],
        'status' => 'approved',
    ];

    $this->postJson('/api/v1/assessment/questions', $payload)->assertForbidden();

    $draft = createAssessmentQuestion($bank, 'Soal Draft', 'draft');
    $this->putJson("/api/v1/assessment/questions/{$draft->id}", [
        'status' => 'approved',
    ])->assertForbidden();

    $approved = createAssessmentQuestion($bank, 'Soal Approved');
    $this->putJson("/api/v1/assessment/questions/{$approved->id}", [
        'stem' => 'Soal Approved yang diperbarui',
        'status' => 'approved',
    ])->assertOk();
});

test('exam attempts use ordered blueprint questions and preserve legacy bank selection', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);
    $program = Program::factory()->published()->create();
    $access = ProgramAccess::factory()->active()->for($user)->for($program)->create();
    $bank = createAssessmentBank('Bahasa Indonesia');
    $otherBank = createAssessmentBank('Bank lain');
    $draftBank = createAssessmentBank('Bank legacy draft');
    $draftOnly = createAssessmentQuestion($draftBank, 'Soal Draft legacy', 'draft');
    $inactiveBank = createAssessmentBank('Bank legacy nonaktif');
    $inactiveApproved = createAssessmentQuestion($inactiveBank, 'Soal Approved nonaktif');
    $inactiveApproved->update(['row_status' => 0]);
    $selected = createAssessmentQuestion($bank, 'Soal pilihan blueprint');
    $selectedSecond = createAssessmentQuestion($bank, 'Soal pilihan blueprint kedua');
    $unselected = createAssessmentQuestion($bank, 'Soal bank yang tidak dipilih');
    $package = ExamPackage::query()->create([
        'name' => 'Paket Bahasa',
        'level' => 'umum',
        'duration_minutes' => 60,
        'randomize' => false,
        'show_result_mode' => 'after',
    ]);
    $laterSection = ExamSection::query()->create([
        'package_id' => $package->id,
        'subject' => 'Pemahaman Bacaan',
        'sort_order' => 2,
        'transition_mode' => 'direct_continuous',
        'section_timer_minutes' => 12,
        'num_questions' => 1,
        'bank_id' => $bank->id,
    ]);
    $laterSection->questions()->attach($selectedSecond->id, ['sort_order' => 1]);
    $firstSection = ExamSection::query()->create([
        'package_id' => $package->id,
        'subject' => 'Tata Bahasa',
        'sort_order' => 1,
        'transition_mode' => 'intermission_break',
        'break_duration_seconds' => 30,
        'section_timer_minutes' => 10,
        'num_questions' => 1,
        'bank_id' => $bank->id,
    ]);
    $firstSection->questions()->attach($selected->id, ['sort_order' => 1]);
    ExamSection::query()->create([
        'package_id' => $package->id,
        'subject' => 'Bagian Legacy',
        'sort_order' => 3,
        'num_questions' => 1,
        'bank_id' => $bank->id,
    ]);
    ExamSection::query()->create([
        'package_id' => $package->id,
        'subject' => 'Bagian Legacy Draft',
        'sort_order' => 4,
        'num_questions' => 1,
        'bank_id' => $draftBank->id,
    ]);
    ExamSection::query()->create([
        'package_id' => $package->id,
        'subject' => 'Bagian Legacy Nonaktif',
        'sort_order' => 5,
        'num_questions' => 1,
        'bank_id' => $inactiveBank->id,
    ]);

    $assessment = ComponentDefinition::query()->create([
        'code' => 'assessment',
        'name' => 'Assessment',
        'is_available' => true,
    ]);
    $program->components()->create([
        'component_definition_id' => $assessment->id,
        'is_enabled' => true,
        'configuration' => ['exam_package_ids' => [$package->id]],
    ]);
    $session = ExamSession::query()->create([
        'user_id' => $user->id,
        'package_id' => $package->id,
        'program_access_id' => $access->id,
        'status' => 'ongoing',
    ]);
    $attempt = ExamAttempt::query()->create([
        'session_id' => $session->id,
        'started_at' => now(),
        'score_total' => 0,
    ]);

    $selected->update(['bank_id' => $otherBank->id]);
    $this->getJson("/api/v1/exams/{$attempt->id}/questions")->assertUnprocessable();
    $selected->update(['bank_id' => $bank->id]);

    $interleavedRequest = false;
    DB::listen(function ($query) use (&$interleavedRequest, $attempt): void {
        if (! $interleavedRequest && str_contains($query->sql, 'exam_answers') && str_starts_with(strtolower(ltrim($query->sql)), 'select')) {
            $interleavedRequest = true;
            $this->getJson("/api/v1/exams/{$attempt->id}/questions")->assertOk();
        }
    });

    $response = $this->getJson("/api/v1/exams/{$attempt->id}/questions")
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.question_id', $selected->id)
        ->assertJsonPath('data.0.section_id', $firstSection->id)
        ->assertJsonPath('data.0.section_timer_minutes', 10)
        ->assertJsonPath('data.0.transition_mode', 'intermission_break')
        ->assertJsonPath('data.0.break_duration_seconds', 30)
        ->assertJsonPath('data.1.question_id', $selectedSecond->id)
        ->assertJsonPath('data.1.section_id', $laterSection->id)
        ->assertJsonPath('data.1.section_timer_minutes', 12)
        ->assertJsonPath('meta.sections.0.id', $firstSection->id)
        ->assertJsonPath('meta.sections.1.id', $laterSection->id);

    foreach ($response->json('data') as $questionResponse) {
        $this->assertArrayNotHasKey('answer_key', $questionResponse);
        $this->assertArrayNotHasKey('explanation', $questionResponse);
        $this->assertArrayNotHasKey('bank_id', $questionResponse);
        $this->assertArrayNotHasKey('context_id', $questionResponse);
    }

    expect($interleavedRequest)->toBeTrue()
        ->and($attempt->answers()->count())->toBe(3)
        ->and([$selected->id, $selectedSecond->id, $unselected->id])->toContain($response->json('data.2.question_id'))
        ->and(collect($response->json('data'))->pluck('question_id')->all())
        ->not->toContain($draftOnly->id)
        ->not->toContain($inactiveApproved->id);

    $historicalQuestionIds = $attempt->answers()->orderBy('id')->pluck('question_id')->all();
    grantAssessmentPermissions($user, 'assessment-blueprint.manage');

    $this->putJson("/api/v1/assessment/blueprints/{$package->id}", [
        'name' => 'Paket Bahasa diperbarui',
        'sections' => [[
            'id' => $firstSection->id,
            'subject' => 'Tata Bahasa',
            'sort_order' => 1,
            'bank_id' => $bank->id,
            'question_ids' => [$selected->id],
        ]],
    ])->assertOk();

    expect($attempt->answers()->orderBy('id')->pluck('question_id')->all())->toBe($historicalQuestionIds);
});
