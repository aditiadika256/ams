<?php

use App\Enums\QuestionType;
use App\Models\ComponentDefinition;
use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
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
