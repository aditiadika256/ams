<?php

use App\Models\Mentor;
use App\Models\MentorSessionLog;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use App\Models\ProgramSession;
use App\Models\SessionAttendance;
use App\Models\SessionMentorAssignment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    $this->program = Program::factory()->create();
    $this->batch = ProgramBatch::factory()->for($this->program)->create();
    $this->session = ProgramSession::factory()->for($this->batch, 'batch')->create();
    $this->student = User::factory()->create();
    $this->access = ProgramAccess::factory()->active()
        ->for($this->student)
        ->for($this->program)
        ->for($this->batch, 'batch')
        ->create();
    $this->mentorUser = User::factory()->create();
    $this->mentor = Mentor::query()->create([
        'user_id' => $this->mentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);

    SessionMentorAssignment::query()->create([
        'program_session_id' => $this->session->id,
        'mentor_id' => $this->mentor->id,
        'status' => 'ACTIVE',
        'assigned_at' => now(),
    ]);
});

it('denies attendance access to users who are not assigned mentors or admins', function (): void {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/mentor/sessions/{$this->session->id}/attendances")->assertForbidden();

    $this->postJson("/api/v1/mentor/sessions/{$this->session->id}/attendances", [
        'attendances' => [[
            'program_access_id' => $this->access->id,
            'user_id' => $this->student->id,
            'status' => 'present',
        ]],
    ])->assertForbidden();

    expect(SessionAttendance::query()->count())->toBe(0);
});

it('rejects attendance for an enrollment outside the session batch or another user', function (): void {
    $otherProgram = Program::factory()->create();
    $otherBatch = ProgramBatch::factory()->for($otherProgram)->create();
    $otherStudent = User::factory()->create();
    $otherAccess = ProgramAccess::factory()->active()
        ->for($otherStudent)
        ->for($otherProgram)
        ->for($otherBatch, 'batch')
        ->create();
    Sanctum::actingAs($this->mentorUser);

    $this->postJson("/api/v1/mentor/sessions/{$this->session->id}/attendances", [
        'attendances' => [[
            'program_access_id' => $otherAccess->id,
            'user_id' => $otherStudent->id,
            'status' => 'present',
        ]],
    ])->assertUnprocessable();

    $this->postJson("/api/v1/mentor/sessions/{$this->session->id}/attendances", [
        'attendances' => [[
            'program_access_id' => $this->access->id,
            'user_id' => $otherStudent->id,
            'status' => 'present',
        ]],
    ])->assertUnprocessable();

    expect(SessionAttendance::query()->count())->toBe(0);
});

it('allows the assigned mentor to record attendance for the session batch owner', function (): void {
    Sanctum::actingAs($this->mentorUser);

    $this->getJson("/api/v1/mentor/sessions/{$this->session->id}/attendances")->assertOk();

    $this->postJson("/api/v1/mentor/sessions/{$this->session->id}/attendances", [
        'attendances' => [[
            'program_access_id' => $this->access->id,
            'user_id' => $this->student->id,
            'status' => 'present',
        ]],
    ])->assertSuccessful();

    $this->assertDatabaseHas('session_attendances', [
        'program_session_id' => $this->session->id,
        'program_access_id' => $this->access->id,
        'user_id' => $this->student->id,
        'recorded_by' => $this->mentorUser->id,
    ]);
});

it('denies an unassigned mentor from completing and crediting another mentor session', function (): void {
    $otherUser = User::factory()->create();
    Mentor::query()->create([
        'user_id' => $otherUser->id,
        'specialization' => 'Fisika',
        'is_active' => true,
    ]);
    Sanctum::actingAs($otherUser);

    $this->postJson("/api/v1/mentor/sessions/{$this->session->id}/complete-and-log", [
        'topic' => 'Gerak lurus',
    ])->assertForbidden();

    expect(MentorSessionLog::query()->count())->toBe(0)
        ->and(WalletTransaction::query()->count())->toBe(0);
});

it('credits mentor honor only once when completing a session is retried', function (): void {
    Sanctum::actingAs($this->mentorUser);
    $payload = [
        'topic' => 'Aljabar',
        'duration_minutes' => 90,
        'hourly_rate' => 75000,
    ];

    $this->postJson("/api/v1/mentor/sessions/{$this->session->id}/complete-and-log", $payload)
        ->assertOk();
    $this->postJson("/api/v1/mentor/sessions/{$this->session->id}/complete-and-log", $payload)
        ->assertOk();

    $wallet = Wallet::query()
        ->where('user_id', $this->mentorUser->id)
        ->where('type', 'mentor')
        ->firstOrFail();
    $log = MentorSessionLog::query()->where('program_session_id', $this->session->id)->firstOrFail();

    expect((float) $wallet->balance)->toBe(112500.0)
        ->and(MentorSessionLog::query()->where('program_session_id', $this->session->id)->count())->toBe(1)
        ->and(WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('reference_type', MentorSessionLog::class)
            ->where('reference_id', (string) $log->id)
            ->count())->toBe(1);
});
