<?php

use App\Enums\QuestionType;
use App\Models\ComponentDefinition;
use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\ExamItemResponse;
use App\Models\ExamPackage;
use App\Models\ExamSection;
use App\Models\ExamSession;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\User;
use Database\Seeders\ComponentDefinitionSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(ComponentDefinitionSeeder::class);
});

it('returns the answer revision and server-calculated deadline with an authorized attempt', function (): void {
    [$user, $attempt, $question] = createCbtOfflineFixture();
    $section = ExamSection::query()->create([
        'package_id' => $attempt->session->package_id,
        'subject' => 'Matematika',
        'sort_order' => 1,
        'transition_mode' => 'intermission_break',
        'break_duration_seconds' => 30,
        'section_timer_minutes' => 10,
        'num_questions' => 1,
        'bank_id' => $question->bank_id,
    ]);
    $section->questions()->attach($question->id, ['sort_order' => 1]);
    Sanctum::actingAs($user);

    $this->getJson("/api/v1/exams/{$attempt->id}/questions")
        ->assertOk()
        ->assertJsonPath('data.0.question_id', $question->id)
        ->assertJsonPath('data.0.revision', 0)
        ->assertJsonPath('data.0.section_id', $section->id)
        ->assertJsonPath('data.0.section_title', 'Matematika')
        ->assertJsonPath('data.0.section_timer_minutes', 10)
        ->assertJsonPath('data.0.transition_mode', 'intermission_break')
        ->assertJsonPath('data.0.break_duration_seconds', 30)
        ->assertJsonPath('meta.package_id', $attempt->session->package_id)
        ->assertJsonPath('meta.package_name', 'Tryout Offline')
        ->assertJsonPath('meta.visual_mode', 'utbk')
        ->assertJsonPath('meta.scoring_mode', 'same_weight')
        ->assertJsonPath('meta.randomize', true)
        ->assertJsonPath('meta.negative_marking', false)
        ->assertJsonPath('meta.proctor_status', 'active')
        ->assertJsonPath('meta.duration_minutes', 60)
        ->assertJsonPath(
            'meta.expires_at',
            $attempt->started_at->copy()->addMinutes(60)->toIso8601String(),
        );
});

it('keeps the randomized question order as the attempt snapshot', function (): void {
    [$user, $attempt, $firstQuestion, $existingAnswer] = createCbtOfflineFixture();
    $existingAnswer->delete();
    $firstQuestion->update(['status' => 'approved']);
    $questions = collect([$firstQuestion]);

    for ($index = 2; $index <= 5; $index++) {
        $questions->push(Question::query()->create([
            'bank_id' => $firstQuestion->bank_id,
            'type' => QuestionType::SingleChoice,
            'stem' => "Question {$index}",
            'options' => ['A' => 'Option A', 'B' => 'Option B'],
            'answer_key' => ['A'],
            'difficulty' => 'medium',
            'status' => 'approved',
            'row_status' => 1,
        ]));
    }

    $section = ExamSection::query()->create([
        'package_id' => $attempt->session->package_id,
        'subject' => 'Randomized section',
        'sort_order' => 1,
        'num_questions' => $questions->count(),
        'bank_id' => $firstQuestion->bank_id,
    ]);
    foreach ($questions as $index => $question) {
        $section->questions()->attach($question->id, ['sort_order' => $index + 1]);
    }

    $expectedQuestionIds = $questions->pluck('id')->map(fn ($id) => (int) $id)->all();
    Sanctum::actingAs($user);
    $firstResponse = $this->getJson("/api/v1/exams/{$attempt->id}/questions")
        ->assertOk()
        ->assertJsonCount($questions->count(), 'data');
    $firstOrder = collect($firstResponse->json('data'))->pluck('question_id')->map(fn ($id) => (int) $id)->all();

    $secondResponse = $this->getJson("/api/v1/exams/{$attempt->id}/questions")
        ->assertOk()
        ->assertJsonCount($questions->count(), 'data');
    $secondOrder = collect($secondResponse->json('data'))->pluck('question_id')->map(fn ($id) => (int) $id)->all();

    sort($expectedQuestionIds);
    $sortedFirstOrder = $firstOrder;
    sort($sortedFirstOrder);
    expect($sortedFirstOrder)->toBe($expectedQuestionIds)
        ->and($secondOrder)->toBe($firstOrder)
        ->and($attempt->answers()->count())->toBe($questions->count());
});

it('uses a varied randomized order for separate attempts', function (): void {
    [$firstUser, $firstAttempt, $firstQuestion, $firstAnswer] = createCbtOfflineFixture();
    $firstAnswer->delete();
    $firstQuestion->update(['status' => 'approved']);

    $firstQuestions = collect([$firstQuestion]);
    for ($index = 2; $index <= 8; $index++) {
        $firstQuestions->push(Question::query()->create([
            'bank_id' => $firstQuestion->bank_id,
            'type' => QuestionType::SingleChoice,
            'stem' => "Question {$index}",
            'options' => ['A' => 'Option A', 'B' => 'Option B'],
            'answer_key' => ['A'],
            'difficulty' => 'medium',
            'status' => 'approved',
            'row_status' => 1,
        ]));
    }
    $firstSection = ExamSection::query()->create([
        'package_id' => $firstAttempt->session->package_id,
        'subject' => 'Randomized',
        'sort_order' => 1,
        'num_questions' => 8,
        'bank_id' => $firstQuestion->bank_id,
    ]);
    foreach ($firstQuestions as $index => $question) {
        $firstSection->questions()->attach($question->id, ['sort_order' => $index + 1]);
    }

    [$secondUser, $secondAttempt, $secondQuestion, $secondAnswer] = createCbtOfflineFixture();
    $secondAnswer->delete();
    $secondQuestion->update(['status' => 'approved']);
    $secondQuestions = collect([$secondQuestion]);
    for ($index = 2; $index <= 8; $index++) {
        $secondQuestions->push(Question::query()->create([
            'bank_id' => $secondQuestion->bank_id,
            'type' => QuestionType::SingleChoice,
            'stem' => "Question {$index}",
            'options' => ['A' => 'Option A', 'B' => 'Option B'],
            'answer_key' => ['A'],
            'difficulty' => 'medium',
            'status' => 'approved',
            'row_status' => 1,
        ]));
    }
    $secondSection = ExamSection::query()->create([
        'package_id' => $secondAttempt->session->package_id,
        'subject' => 'Randomized',
        'sort_order' => 1,
        'num_questions' => 8,
        'bank_id' => $secondQuestion->bank_id,
    ]);
    foreach ($secondQuestions as $index => $question) {
        $secondSection->questions()->attach($question->id, ['sort_order' => $index + 1]);
    }

    Sanctum::actingAs($firstUser);
    $firstOrder = collect(
        $this->getJson("/api/v1/exams/{$firstAttempt->id}/questions")->assertOk()->json('data')
    )->pluck('stem')->all();

    Sanctum::actingAs($secondUser);
    $secondOrder = collect(
        $this->getJson("/api/v1/exams/{$secondAttempt->id}/questions")->assertOk()->json('data')
    )->map(fn (array $item) => $item['stem'])->all();

    expect($firstOrder)->not->toBe($secondOrder);
});

it('accepts duplicate answer sync idempotently and rejects a stale revision', function (): void {
    [$user, $attempt, $question, $answer] = createCbtOfflineFixture();
    Sanctum::actingAs($user);
    $payload = [
        'question_id' => $question->id,
        'answer' => ['B'],
        'expected_revision' => 0,
        'idempotency_key' => (string) Str::uuid(),
    ];

    $this->postJson("/api/v1/exams/{$attempt->id}/answers", $payload)
        ->assertOk()
        ->assertJsonPath('data.revision', 1)
        ->assertJsonPath('data.idempotent', false);

    $this->postJson("/api/v1/exams/{$attempt->id}/answers", $payload)
        ->assertOk()
        ->assertJsonPath('data.revision', 1)
        ->assertJsonPath('data.idempotent', true);

    $this->postJson("/api/v1/exams/{$attempt->id}/answers", [
        ...$payload,
        'answer' => ['A'],
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(409);

    expect($answer->fresh()->answer)->toBe(['B'])
        ->and($attempt->answers()->count())->toBe(1);
});

it('rejects expired attempts when loading questions, saving answers, or submitting', function (): void {
    [$user, $attempt, $question] = createCbtOfflineFixture(
        startedAt: Carbon::now()->subMinutes(61),
    );
    Sanctum::actingAs($user);

    $this->getJson("/api/v1/exams/{$attempt->id}/questions")->assertStatus(410);
    $this->postJson("/api/v1/exams/{$attempt->id}/answers", [
        'question_id' => $question->id,
        'answer' => ['B'],
        'expected_revision' => 0,
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(410);
    $this->postJson("/api/v1/exams/{$attempt->id}/submit")->assertStatus(410);
});

it('validates proctor event payloads and rejects heartbeat or event after expiry', function (): void {
    [$user, $attempt] = createCbtOfflineFixture();
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/exams/{$attempt->id}/log", [
        'type' => str_repeat('x', 101),
        'meta' => ['timestamp' => now()->toIso8601String()],
    ])->assertUnprocessable();

    $this->postJson("/api/v1/exams/{$attempt->id}/log", [
        'type' => 'visibility_hidden',
        'meta' => 'not-an-object',
    ])->assertUnprocessable();

    $attempt->update(['started_at' => now()->subMinutes(61)]);

    $this->postJson("/api/v1/exams/{$attempt->id}/log", [
        'type' => 'visibility_hidden',
        'meta' => ['timestamp' => now()->toIso8601String()],
    ])->assertStatus(410);
    $this->postJson("/api/v1/exams/{$attempt->id}/heartbeat")
        ->assertStatus(410);
});

it('denies another user from reading, syncing, or submitting an attempt', function (): void {
    [, $attempt, $question, $answer] = createCbtOfflineFixture();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/exams/{$attempt->id}/questions")->assertUnauthorized();
    $this->postJson("/api/v1/exams/{$attempt->id}/answers", [
        'question_id' => $question->id,
        'answer' => ['B'],
        'expected_revision' => 0,
        'idempotency_key' => (string) Str::uuid(),
    ])->assertUnauthorized();
    $this->postJson("/api/v1/exams/{$attempt->id}/submit")->assertUnauthorized();

    expect($answer->fresh()->answer)->toBe(['A'])
        ->and($attempt->fresh()->submitted_at)->toBeNull();
});

it('rechecks the submitted state after locking an attempt for submission', function (): void {
    [$user, $attempt] = createCbtOfflineFixture();
    Sanctum::actingAs($user);
    $markedSubmitted = false;

    DB::listen(function (QueryExecuted $query) use ($attempt, &$markedSubmitted): void {
        if (
            $markedSubmitted ||
            ! str_contains($query->sql, 'exam_attempts') ||
            ! str_starts_with(strtolower(ltrim($query->sql)), 'select')
        ) {
            return;
        }

        $markedSubmitted = true;
        DB::table('exam_attempts')
            ->where('id', $attempt->id)
            ->update(['submitted_at' => now()]);
    });

    $this->postJson("/api/v1/exams/{$attempt->id}/submit")->assertBadRequest();
    expect($markedSubmitted)->toBeTrue();
});

it('recalculates dropped-question scores from exam answers and records the audit trail', function (): void {
    [, $attempt, $droppedQuestion, $droppedAnswer] = createCbtOfflineFixture();
    $retainedQuestion = Question::query()->create([
        'bank_id' => $droppedQuestion->bank_id,
        'type' => QuestionType::SingleChoice->value,
        'stem' => 'Question retained in scoring.',
        'options' => ['A' => 'Option A', 'B' => 'Option B'],
        'answer_key' => ['A'],
        'status' => 'approved',
    ]);
    $droppedAnswer->update(['score' => 5]);
    $attempt->answers()->create([
        'question_id' => $retainedQuestion->id,
        'score' => 7,
    ]);
    $legacyAttempt = ExamAttempt::query()->create([
        'session_id' => $attempt->session_id,
        'started_at' => now(),
        'score_total' => 20,
    ]);
    ExamItemResponse::query()->create([
        'exam_attempt_id' => $legacyAttempt->id,
        'user_id' => $attempt->session->user_id,
        'question_id' => $retainedQuestion->id,
        'score_earned' => 6.5,
    ]);

    $section = ExamSection::query()->create([
        'package_id' => $attempt->session->package_id,
        'subject' => 'Matematika',
        'sort_order' => 1,
        'num_questions' => 2,
        'bank_id' => $droppedQuestion->bank_id,
    ]);
    $section->questions()->attach([
        $droppedQuestion->id => ['sort_order' => 1],
        $retainedQuestion->id => ['sort_order' => 2],
    ]);

    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findOrCreate('monitor-result.manage', 'web'));
    Sanctum::actingAs($operator);

    $this->postJson("/api/v1/assessment/analysis/{$attempt->session->package_id}/drop-question", [
        'question_id' => $droppedQuestion->id,
        'reason' => 'Question key is invalid.',
    ])
        ->assertOk()
        ->assertJsonPath('data.affected_attempts_count', 2);

    expect((float) $attempt->fresh()->score_total)->toBe(7.0)
        ->and((float) $legacyAttempt->fresh()->score_total)->toBe(6.5);
    $this->assertDatabaseHas('irt_parameter_logs', [
        'exam_package_id' => $attempt->session->package_id,
        'question_id' => $droppedQuestion->id,
        'drop_policy' => 'exclude',
        'affected_attempts_count' => 2,
        'notes' => 'Question key is invalid.',
    ]);
});

/**
 * @return array{User, ExamAttempt, Question, ExamAnswer}
 */
function createCbtOfflineFixture(?Carbon $startedAt = null): array
{
    $user = User::factory()->create();
    $program = Program::factory()->create();
    $access = ProgramAccess::factory()->active()->for($user)->for($program)->create();
    $package = ExamPackage::query()->create([
        'name' => 'Tryout Offline',
        'visual_mode' => 'utbk',
        'scoring_mode' => 'same_weight',
        'negative_marking' => false,
        'level' => 'umum',
        'duration_minutes' => 60,
        'randomize' => true,
        'show_result_mode' => 'after',
    ]);
    $program->components()->create([
        'component_definition_id' => ComponentDefinition::query()
            ->where('code', 'assessment')
            ->firstOrFail()
            ->id,
        'is_enabled' => true,
        'configuration' => ['exam_package_ids' => [$package->id]],
    ]);
    $session = ExamSession::query()->create([
        'package_id' => $package->id,
        'user_id' => $user->id,
        'program_access_id' => $access->id,
        'status' => 'ongoing',
        'start_at' => $startedAt ?? now(),
    ]);
    $attempt = ExamAttempt::query()->create([
        'session_id' => $session->id,
        'started_at' => $startedAt ?? now(),
        'score_total' => 0,
    ]);
    $bank = QuestionBank::query()->create([
        'name' => 'Bank Offline',
        'level' => 'umum',
        'subject' => 'Umum',
    ]);
    $question = Question::query()->create([
        'bank_id' => $bank->id,
        'type' => QuestionType::SingleChoice->value,
        'stem' => 'Pilih jawaban.',
        'options' => ['A' => 'Opsi A', 'B' => 'Opsi B'],
        'answer_key' => ['A'],
    ]);
    $answer = ExamAnswer::query()->create([
        'attempt_id' => $attempt->id,
        'question_id' => $question->id,
        'answer' => ['A'],
    ]);

    return [$user, $attempt, $question, $answer];
}
