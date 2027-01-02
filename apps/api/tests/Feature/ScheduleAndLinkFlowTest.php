<?php

use App\Models\Branch;
use App\Models\Mentor;
use App\Models\MentorSchedule;
use App\Models\PhysicalRoom;
use App\Models\Program;
use App\Models\ScheduledClassSession;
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
    $this->cabangB = Branch::firstOrCreate(
        ['code' => 'BDG'],
        ['name' => 'Cabang Bandung', 'is_active' => true]
    );

    $this->admin = User::factory()->create(['branch_id' => $this->pusat->id]);
    $this->admin->assignRole('superadmin');

    $this->student = User::factory()->create(['branch_id' => $this->pusat->id]);
    $this->student->assignRole('student');

    $this->mentorUser = User::factory()->create(['branch_id' => $this->pusat->id]);
    $this->mentorUser->assignRole('mentor_harian');

    $this->mentor = Mentor::create([
        'user_id' => $this->mentorUser->id,
        'specialization' => 'Matematika UTBK',
        'is_active' => true,
    ]);

    $this->roomPusat = PhysicalRoom::create([
        'branch_id' => $this->pusat->id,
        'room_number' => 'R-101',
        'room_name' => 'Ruang UTBK 1',
        'capacity' => 25,
        'is_active' => true,
        'row_status' => 1,
    ]);

    $this->roomCabangB = PhysicalRoom::create([
        'branch_id' => $this->cabangB->id,
        'room_number' => 'B-201',
        'room_name' => 'Ruang Bandung',
        'capacity' => 20,
        'is_active' => true,
        'row_status' => 1,
    ]);
});

it('blocks students from admin and mentor schedule or link endpoints', function () {
    Sanctum::actingAs($this->student);

    $this->postJson('/api/v1/learning/available-times/bulk-generate', [])->assertStatus(403);
    $this->postJson('/api/v1/learning/components/schedules', [])->assertStatus(403);
    $this->postJson('/api/v1/learning/class-sessions', [])->assertStatus(403);
    $this->getJson('/api/v1/learning/schedule-evaluations')->assertStatus(403);
    $this->postJson('/api/v1/learning/components/links', [])->assertStatus(403);
});

it('isolates available time lists for branch admins and prevents deleting rooms in active use', function () {
    $branchAdmin = User::factory()->create(['branch_id' => $this->cabangB->id]);
    $branchAdmin->assignRole('admin_cabang');
    $branchAdmin->givePermissionTo(\Spatie\Permission\Models\Permission::findByName('schedule-available-time.view', 'web'));
    $branchAdmin->givePermissionTo(\Spatie\Permission\Models\Permission::findByName('schedule-physical-room.manage', 'web'));

    MentorSchedule::create([
        'mentor_id' => $this->mentor->id,
        'branch_id' => $this->pusat->id,
        'physical_room_id' => $this->roomPusat->id,
        'title' => 'Slot pusat',
        'subject' => 'Matematika',
        'start_time' => now()->addDays(3),
        'end_time' => now()->addDays(3)->addHour(),
        'status' => 'scheduled',
        'slot_status' => 'available',
        'row_status' => 1,
    ]);

    MentorSchedule::create([
        'mentor_id' => $this->mentor->id,
        'branch_id' => $this->cabangB->id,
        'physical_room_id' => $this->roomCabangB->id,
        'title' => 'Slot Bandung',
        'subject' => 'Matematika',
        'start_time' => now()->addDays(4),
        'end_time' => now()->addDays(4)->addHour(),
        'status' => 'scheduled',
        'slot_status' => 'available',
        'row_status' => 1,
    ]);

    Sanctum::actingAs($branchAdmin);

    $this->getJson('/api/v1/learning/available-times')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.branch_id', $this->cabangB->id);

    $this->deleteJson("/api/v1/admin/physical-rooms/{$this->roomPusat->id}")
        ->assertNotFound();

    $this->deleteJson("/api/v1/admin/physical-rooms/{$this->roomCabangB->id}")
        ->assertStatus(409);
});

it('enforces same-branch guard and skips overlapping slots on bulk generate and update', function () {
    Sanctum::actingAs($this->admin);

    // Mismatched physical room branch -> 422
    $this->postJson('/api/v1/learning/available-times/bulk-generate', [
        'mentor_id' => $this->mentor->id,
        'branch_id' => $this->pusat->id,
        'physical_room_id' => $this->roomCabangB->id,
        'learning_topic' => 'Matematika',
        'start_date' => '2026-12-14',
        'end_date' => '2026-12-14',
        'days_of_week' => [1], // Monday
        'start_time' => '09:00',
        'end_time' => '11:00',
        'duration_minutes' => 60,
        'break_minutes' => 0,
    ])->assertStatus(422);

    // Valid generation -> 2 slots (09:00-10:00, 10:00-11:00)
    $res = $this->postJson('/api/v1/learning/available-times/bulk-generate', [
        'mentor_id' => $this->mentor->id,
        'branch_id' => $this->pusat->id,
        'physical_room_id' => $this->roomPusat->id,
        'learning_topic' => 'Matematika',
        'start_date' => '2026-12-14',
        'end_date' => '2026-12-14',
        'days_of_week' => [1],
        'start_time' => '09:00',
        'end_time' => '11:00',
        'duration_minutes' => 60,
        'break_minutes' => 0,
    ]);
    $res->assertStatus(201);
    expect($res->json('data.created_count'))->toBe(2);
    expect($res->json('data.skipped_conflicts'))->toBe(0);

    // Re-running same window skips both conflicts cleanly
    $overlap = $this->postJson('/api/v1/learning/available-times/bulk-generate', [
        'mentor_id' => $this->mentor->id,
        'branch_id' => $this->pusat->id,
        'physical_room_id' => $this->roomPusat->id,
        'learning_topic' => 'Matematika',
        'start_date' => '2026-12-14',
        'end_date' => '2026-12-14',
        'days_of_week' => [1],
        'start_time' => '09:00',
        'end_time' => '11:00',
        'duration_minutes' => 60,
        'break_minutes' => 0,
    ]);
    $overlap->assertStatus(201);
    expect($overlap->json('data.created_count'))->toBe(0);
    expect($overlap->json('data.skipped_conflicts'))->toBe(2);

    // Updating slot room to mismatched branch fails 422
    $slotId = $res->json('data.slots.0.id');
    $this->patchJson("/api/v1/learning/available-times/{$slotId}", [
        'physical_room_id' => $this->roomCabangB->id,
    ])->assertStatus(422);
});

it('uses mentor operational branch for new schedules without moving existing records', function () {
    Sanctum::actingAs($this->admin);

    $existingSlot = \App\Models\MentorSchedule::create([
        'mentor_id' => $this->mentor->id,
        'branch_id' => $this->pusat->id,
        'title' => 'Existing availability',
        'subject' => 'Matematika',
        'start_time' => now()->addDays(3)->setTime(9, 0),
        'end_time' => now()->addDays(3)->setTime(10, 0),
        'status' => 'scheduled',
        'row_status' => 1,
    ]);

    $existingSession = $this->postJson('/api/v1/learning/class-sessions', [
        'mentor_id' => $this->mentorUser->id,
        'title' => 'Existing session',
        'scheduled_start' => now()->addDays(4)->setTime(9, 0)->toIso8601String(),
        'scheduled_end' => now()->addDays(4)->setTime(10, 0)->toIso8601String(),
    ])->assertCreated();

    $this->mentor->update(['branch_id' => $this->cabangB->id]);

    $newSlot = $this->postJson('/api/v1/learning/available-times/bulk-generate', [
        'mentor_id' => $this->mentor->id,
        'learning_topic' => 'Matematika',
        'start_date' => now()->next('Monday')->addWeek()->toDateString(),
        'end_date' => now()->next('Monday')->addWeek()->toDateString(),
        'days_of_week' => [1],
        'start_time' => '09:00',
        'end_time' => '10:00',
        'duration_minutes' => 60,
    ])->assertCreated();

    $newSession = $this->postJson('/api/v1/learning/class-sessions', [
        'mentor_id' => $this->mentorUser->id,
        'title' => 'New session',
        'scheduled_start' => now()->addDays(5)->setTime(13, 0)->toIso8601String(),
        'scheduled_end' => now()->addDays(5)->setTime(14, 0)->toIso8601String(),
    ])->assertCreated();
    $individualSlot = $this->postJson("/api/v1/learning/mentors/{$this->mentor->id}/schedules", [
        'title' => 'New individual slot',
        'start_time' => now()->addDays(6)->setTime(13, 0)->toIso8601String(),
        'end_time' => now()->addDays(6)->setTime(14, 0)->toIso8601String(),
    ])->assertCreated();

    expect($newSlot->json('data.slots.0.branch_id'))->toBe($this->cabangB->id)
        ->and($newSession->json('data.branch_id'))->toBe($this->cabangB->id)
        ->and($individualSlot->json('branch_id'))->toBe($this->cabangB->id)
        ->and($existingSlot->fresh()->branch_id)->toBe($this->pusat->id)
        ->and(ScheduledClassSession::findOrFail($existingSession->json('data.id'))->branch_id)->toBe($this->pusat->id);
});

it('handles session lifecycle, pin checkin, H-1 reschedule policy, and paginated evaluations', function () {
    $program = Program::create([
        'name' => 'UTBK Intensif',
        'slug' => 'utbk-intensif',
        'status' => 'PUBLISHED',
    ]);

    Sanctum::actingAs($this->admin);

    $defRes = $this->postJson('/api/v1/learning/components/schedules', [
        'title' => 'Offline Intensive 8x',
        'session_mode' => 'offline_onsite',
        'duration_minutes' => 90,
        'reschedule_deadline_hours' => 24,
        'max_reschedule_count' => 1,
    ]);
    $defRes->assertStatus(201);
    $defId = $defRes->json('data.id');

    // Create near-term session (only 4 hours away -> violates H-1 rule for students)
    $sessionRes = $this->postJson('/api/v1/learning/class-sessions', [
        'session_definition_id' => $defId,
        'program_id' => $program->id,
        'branch_id' => $this->pusat->id,
        'physical_room_id' => $this->roomPusat->id,
        'mentor_id' => $this->mentorUser->id,
        'title' => 'Pertemuan 1 - Aljabar',
        'scheduled_start' => now()->addHours(4)->toIso8601String(),
        'scheduled_end' => now()->addHours(6)->toIso8601String(),
        'student_ids' => [$this->student->id],
    ]);
    $sessionRes->assertStatus(201);
    $sessionId = $sessionRes->json('data.id');

    // Start session and issue QR + PIN
    $startRes = $this->postJson("/api/v1/learning/sessions/{$sessionId}/start");
    $startRes->assertStatus(200);
    $pin = $startRes->json('data.checkin_pin');
    expect(strlen($pin))->toBe(6);

    // Switch to student: wrong PIN fails, correct PIN succeeds
    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/learning/sessions/{$sessionId}/check-in", [
        'pin' => '000000',
    ])->assertStatus(422);

    $this->postJson("/api/v1/learning/sessions/{$sessionId}/check-in", [
        'pin' => $pin,
    ])->assertStatus(200)
        ->assertJsonPath('data.attendance_status', 'present');

    // Student reschedule inside H-1 window fails 422, admin_override forbidden 403
    $this->postJson("/api/v1/learning/sessions/{$sessionId}/reschedule", [
        'student_id' => $this->student->id,
        'reason' => 'Sakit mendadak tidak bisa hadir',
    ])->assertStatus(422);

    $this->postJson("/api/v1/learning/sessions/{$sessionId}/reschedule", [
        'student_id' => $this->student->id,
        'reason' => 'Memaksa override',
        'admin_override' => true,
    ])->assertStatus(403);

    // Student submits feedback
    $this->postJson("/api/v1/learning/sessions/{$sessionId}/feedback", [
        'student_id' => $this->student->id,
        'feedback_rating' => 9,
        'feedback_criteria' => ['discipline' => 5, 'delivery' => 4, 'mastery' => 5, 'communication' => 5],
        'feedback_notes' => 'Materi sangat jelas',
    ])->assertStatus(200);

    // Admin performs override & views paginated evaluations recap
    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/learning/sessions/{$sessionId}/reschedule", [
        'student_id' => $this->student->id,
        'reason' => 'Surat keterangan dokter',
        'admin_override' => true,
    ])->assertStatus(200)
        ->assertJsonPath('data.attendance_status', 'rescheduled');

    $evalRes = $this->getJson('/api/v1/learning/schedule-evaluations?per_page=10');
    $evalRes->assertStatus(200)
        ->assertJsonPath('data.summary.total_sessions', 1)
        ->assertJsonPath('data.summary.average_mentor_rating', 9)
        ->assertJsonPath('data.meta.per_page', 10);
});

it('manages external links with URL validation and soft delete', function () {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/learning/components/links', [
        'title' => 'Bad Link',
        'target_url' => 'not-a-valid-url',
    ])->assertStatus(422);

    $create = $this->postJson('/api/v1/learning/components/links', [
        'title' => 'GDrive Tugas 1',
        'target_url' => 'https://drive.google.com/drive/folders/abc',
        'is_locked_by_installment' => true,
    ]);
    $create->assertStatus(201);
    $linkId = $create->json('data.id');

    $this->getJson('/api/v1/learning/components/links')
        ->assertStatus(200)
        ->assertJsonFragment(['title' => 'GDrive Tugas 1']);

    $this->deleteJson("/api/v1/learning/components/links/{$linkId}")
        ->assertStatus(200);

    $this->getJson('/api/v1/learning/components/links')
        ->assertStatus(200)
        ->assertJsonMissing(['title' => 'GDrive Tugas 1']);
});
