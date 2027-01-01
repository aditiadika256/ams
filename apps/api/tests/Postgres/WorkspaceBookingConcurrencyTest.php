<?php

use App\Enums\WalletType;
use App\Models\ComponentDefinition;
use App\Models\Mentor;
use App\Models\MentorSchedule;
use App\Models\MentorSessionLog;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use App\Models\ProgramComponent;
use App\Models\ProgramSession;
use App\Models\SessionAttendance;
use App\Models\SessionMentorAssignment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WorkspaceBookingRequest;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\WorkspaceBookingConcurrencyProbe;

beforeEach(function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Concurrency suite requires PostgreSQL.');
    }

    if (! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
        throw new RuntimeException('PostgreSQL concurrency suite requires a database name ending in _test.');
    }

    $this->marker = 'pg-booking-'.Str::lower((string) Str::ulid());
});

afterEach(function (): void {
    if (! isset($this->marker) || DB::getDriverName() !== 'pgsql') {
        return;
    }

    $userIds = User::query()->where('email', 'like', "{$this->marker}%")->pluck('id');
    $accessIds = ProgramAccess::query()->whereIn('user_id', $userIds)->pluck('id');
    $bookingIds = \App\Models\WorkspaceBookingRequest::query()->whereIn('user_id', $userIds)->pluck('id');
    $holdIds = \App\Models\WorkspaceBookingRequest::query()->whereIn('id', $bookingIds)->pluck('wallet_hold_id');
    \App\Models\WorkspaceBookingRequest::query()->whereIn('id', $bookingIds)->delete();
    \App\Models\WalletHold::query()->whereIn('id', $holdIds)->delete();
    \App\Models\EnrollmentInstallmentTracker::query()->whereIn('program_access_id', $accessIds)->delete();
    ProgramAccess::query()->whereIn('id', $accessIds)->delete();

    $mentorIds = Mentor::query()->whereIn('user_id', $userIds)->pluck('id');
    MentorSchedule::query()->whereIn('mentor_id', $mentorIds)->delete();

    $programIds = Program::query()->where('slug', 'like', "{$this->marker}%")->pluck('id');
    $batchIds = ProgramBatch::query()->whereIn('program_id', $programIds)->pluck('id');
    $sessionIds = ProgramSession::query()->whereIn('program_batch_id', $batchIds)->pluck('id');
    SessionAttendance::query()->whereIn('program_session_id', $sessionIds)->delete();
    MentorSessionLog::query()->whereIn('program_session_id', $sessionIds)->delete();
    SessionMentorAssignment::query()->whereIn('program_session_id', $sessionIds)->delete();
    Mentor::query()->whereIn('id', $mentorIds)->delete();
    ProgramSession::query()->whereIn('id', $sessionIds)->delete();
    ProgramComponent::query()->whereIn('program_id', $programIds)->forceDelete();
    ProgramBatch::query()->whereIn('id', $batchIds)->delete();
    Program::query()->whereIn('id', $programIds)->delete();

    $walletIds = Wallet::query()->whereIn('user_id', $userIds)->pluck('id');
    \App\Models\WalletTransaction::query()->whereIn('wallet_id', $walletIds)->delete();
    Wallet::query()->whereIn('id', $walletIds)->delete();
    User::query()->whereIn('id', $userIds)->delete();
});

it('credits mentor honor once for concurrent session completion retries', function (): void {
    $mentorUser = User::factory()->create(['email' => "{$this->marker}-completion@example.test"]);
    $mentor = Mentor::query()->create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $program = Program::factory()->published()->create(['slug' => "{$this->marker}-completion-program"]);
    $batch = ProgramBatch::factory()->for($program)->create();
    $session = ProgramSession::factory()->for($batch, 'batch')->create();
    SessionMentorAssignment::query()->create([
        'program_session_id' => $session->id,
        'mentor_id' => $mentor->id,
        'status' => 'ACTIVE',
        'assigned_at' => now(),
    ]);

    $connection = config('database.connections.pgsql');
    $results = Concurrency::driver('process')->run([
        WorkspaceBookingConcurrencyProbe::completeMentorSession($mentorUser->id, $session->id, $connection),
        WorkspaceBookingConcurrencyProbe::completeMentorSession($mentorUser->id, $session->id, $connection),
    ]);
    $wallet = Wallet::query()->where('user_id', $mentorUser->id)->where('type', WalletType::Mentor->value)->firstOrFail();

    expect(collect($results)->where('status', 200))->toHaveCount(2)
        ->and((float) $wallet->balance)->toBe(112500.0)
        ->and(MentorSessionLog::query()->where('program_session_id', $session->id)->count())->toBe(1)
        ->and(\App\Models\WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('reference_type', MentorSessionLog::class)
            ->count())->toBe(1);
});

it('serializes competing slot reservations and overlapping booking requests', function (): void {
    $student = User::factory()->create(['email' => "{$this->marker}-student@example.test"]);
    $student->update(['pin_hash' => Hash::make('123456')]);
    $mentorUser = User::factory()->create(['email' => "{$this->marker}-mentor@example.test"]);
    $mentor = Mentor::query()->create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);

    $program = Program::factory()->published()->create(['slug' => "{$this->marker}-program"]);
    $batch = ProgramBatch::factory()->for($program)->create();
    $access = ProgramAccess::factory()->active()->create([
        'user_id' => $student->id,
        'program_id' => $program->id,
        'program_batch_id' => $batch->id,
    ]);
    $meeting = ComponentDefinition::query()->firstOrCreate(
        ['code' => 'meeting'],
        [
            'name' => 'Meeting',
            'handler_template' => 'NATIVE',
            'is_system' => true,
            'is_available' => true,
        ],
    );
    ProgramComponent::query()->create([
        'program_id' => $program->id,
        'component_definition_id' => $meeting->id,
        'is_enabled' => true,
    ]);
    ProgramSession::factory()->count(4)->create(['program_batch_id' => $batch->id]);
    $slotStart = now()->addDays(4)->setTime(16, 0);
    $slot = MentorSchedule::query()->create([
        'mentor_id' => $mentor->id,
        'title' => 'Sesi Integral',
        'learning_topic' => 'Integral',
        'location' => 'Online',
        'status' => 'scheduled',
        'slot_status' => 'available',
        'start_time' => $slotStart,
        'end_time' => $slotStart->copy()->addHour(),
        'duration_minutes' => 60,
        'is_active' => true,
        'row_status' => 1,
    ]);
    $studentWallet = Wallet::query()->create([
        'user_id' => $student->id,
        'type' => WalletType::Student,
        'balance' => '500000.00',
        'pending_balance' => '0.00',
    ]);

    $connection = config('database.connections.pgsql');
    $payload = [
        'source_flow' => 'MENTOR_SLOT',
        'available_time_id' => $slot->id,
        'program_access_id' => $access->id,
        'topic' => 'Integral',
        'student_offered_fee' => 125000,
        'student_note' => 'Concurrent slot booking',
        'pin' => '123456',
    ];
    $results = Concurrency::driver('process')->run([
        WorkspaceBookingConcurrencyProbe::createBooking($student->id, $payload, $connection),
        WorkspaceBookingConcurrencyProbe::createBooking($student->id, $payload, $connection),
    ]);

    expect(collect($results)->where('ok', true))->toHaveCount(1)
        ->and(collect($results)->where('code', 'MENTOR_SLOT_UNAVAILABLE'))->toHaveCount(1)
        ->and(\App\Models\WorkspaceBookingRequest::query()->where('program_access_id', $access->id)->count())->toBe(1)
        ->and((float) $studentWallet->fresh()->balance)->toBe(375000.0)
        ->and((float) $studentWallet->fresh()->pending_balance)->toBe(125000.0)
        ->and(MentorSchedule::query()->findOrFail($slot->id)->slot_status)->toBe('booked');

    $overlapPayload = [
        'source_flow' => 'STUDENT_REQUEST',
        'program_access_id' => $access->id,
        'topic' => 'Overlapping custom booking',
        'requested_date' => now()->addDays(7)->toDateString(),
        'start_time' => '10:00',
        'end_time' => '11:00',
        'mode' => 'ONLINE',
        'location' => 'Online',
        'student_offered_fee' => 125000,
        'student_note' => 'Concurrent overlap test',
        'pin' => '123456',
    ];
    $overlapResults = Concurrency::driver('process')->run([
        WorkspaceBookingConcurrencyProbe::createBooking($student->id, $overlapPayload, $connection),
        WorkspaceBookingConcurrencyProbe::createBooking($student->id, $overlapPayload, $connection),
    ]);

    expect(collect($overlapResults)->where('ok', true))->toHaveCount(1)
        ->and(collect($overlapResults)->where('code', 'BOOKING_TIME_OVERLAP'))->toHaveCount(1)
        ->and(\App\Models\WorkspaceBookingRequest::query()->where('program_access_id', $access->id)->count())->toBe(2)
        ->and((float) $studentWallet->fresh()->balance)->toBe(250000.0)
        ->and((float) $studentWallet->fresh()->pending_balance)->toBe(250000.0);

    $admin = User::factory()->create(['email' => "{$this->marker}-admin@example.test"]);
    $slotBooking = WorkspaceBookingRequest::query()
        ->where('program_access_id', $access->id)
        ->where('source_flow', 'MENTOR_SLOT')
        ->firstOrFail();
    $reviewResults = Concurrency::driver('process')->run([
        WorkspaceBookingConcurrencyProbe::reviewBooking($admin->id, $slotBooking->id, $mentorUser->id, $connection),
        WorkspaceBookingConcurrencyProbe::reviewBooking($admin->id, $slotBooking->id, $mentorUser->id, $connection),
    ]);

    expect(collect($reviewResults)->where('ok', true))->toHaveCount(1)
        ->and(collect($reviewResults)->where('code', 'BOOKING_ALREADY_REVIEWED'))->toHaveCount(1)
        ->and($slotBooking->fresh()->status)->toBe('PENDING_MENTOR_CONFIRMATION');
});
