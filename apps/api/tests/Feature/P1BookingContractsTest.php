<?php

use App\Enums\WalletType;
use App\Models\Branch;
use App\Models\ComponentDefinition;
use App\Models\EnrollmentInstallmentTracker;
use App\Models\Mentor;
use App\Models\MentorSchedule;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use App\Models\ProgramComponent;
use App\Models\ProgramInstallment;
use App\Models\ProgramSession;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WorkspaceBookingRequest;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    $this->student = User::factory()->create();
    $this->student->assignRole('student');
    $this->mentor = User::factory()->create();
    $this->mentor->assignRole('mentor_utama');
});

it('stores and restores schedule preferences and notes for the owner', function (): void {
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/workspace/schedule-preferences')
        ->assertOk()
        ->assertJsonStructure(['success', 'data']);

    $this->putJson('/api/v1/workspace/schedule-preferences', [
        'week_start' => '2026-12-28',
        'hidden_program_ids' => [3, 4],
        'program_colors' => ['3' => '#525252'],
    ])
        ->assertOk()
        ->assertJsonPath('data.hidden_program_ids.0', 3);

    $this->putJson('/api/v1/workspace/schedule-note', [
        'action' => 'save',
        'items' => [
            ['id' => '1', 'text' => 'Latihan soal', 'checked' => false],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.items.0.text', 'Latihan soal');
});

it('creates lists and cancels owned booking requests', function (): void {
    Sanctum::actingAs($this->student);

    $create = $this->postJson('/api/v1/workspace/booking-requests', [
        'subject' => 'Matematika',
        'mentor_id' => $this->mentor->id,
        'notes' => 'Butuh pembahasan integral',
    ]);
    $create->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', 'pending');

    $id = $create->json('data.id');

    $this->getJson('/api/v1/workspace/booking-requests')
        ->assertOk()
        ->assertJsonStructure(['data' => [['requested_date', 'start_time', 'end_time', 'mode']]])
        ->assertJsonPath('data.0.requested_date', null)
        ->assertJsonPath('data.0.id', $id);

    $this->postJson("/api/v1/workspace/booking-requests/{$id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $this->postJson("/api/v1/workspace/booking-requests/{$id}/cancel")
        ->assertStatus(409);
});

it('requires mentor assignment permission for administrative booking requests', function (): void {
    $member = User::factory()->create();
    $member->assignRole('student');
    $operator = User::factory()->create();
    $operator->assignRole('admin_operasional');

    Sanctum::actingAs($member);

    $this->getJson('/api/v1/admin/booking-requests')->assertForbidden();
    $this->postJson('/api/v1/admin/booking-requests/999999/review', [
        'decision' => 'approve',
    ])->assertForbidden();

    Sanctum::actingAs($operator);

    $this->getJson('/api/v1/admin/booking-requests')->assertOk();
    $this->postJson('/api/v1/admin/booking-requests/999999/review', [
        'decision' => 'approve',
    ])->assertNotFound();
});

it('returns per-program quotas and creates a wallet-backed booking from the workspace contract', function (): void {
    $program = Program::factory()->published()->create();
    $batch = ProgramBatch::factory()->for($program)->create();
    $access = ProgramAccess::factory()->active()->create([
        'user_id' => $this->student->id,
        'program_id' => $program->id,
        'program_batch_id' => $batch->id,
    ]);
    $definition = ComponentDefinition::create([
        'code' => 'meeting',
        'name' => 'Meeting',
        'handler_template' => 'NATIVE',
        'is_system' => true,
        'is_available' => true,
    ]);
    ProgramComponent::create([
        'program_id' => $program->id,
        'component_definition_id' => $definition->id,
        'is_enabled' => true,
    ]);
    ProgramSession::factory()->create(['program_batch_id' => $batch->id]);
    ProgramSession::factory()->create(['program_batch_id' => $batch->id]);
    Mentor::create([
        'user_id' => $this->mentor->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('admin_operasional');
    $financeAdmin = User::factory()->create();
    $financeAdmin->assignRole('admin_keuangan');
    Wallet::create([
        'user_id' => $this->student->id,
        'type' => WalletType::Student,
        'balance' => 250000,
        'pending_balance' => 0,
    ]);
    $this->student->forceFill(['pin_hash' => Hash::make('123456')])->save();

    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/workspace/schedule-quotas')
        ->assertOk()
        ->assertJsonPath('data.quotas.0.program_access_id', $access->id)
        ->assertJsonPath('data.quotas.0.total_sessions', 2)
        ->assertJsonPath('data.quotas.0.remaining_unlocked', 2)
        ->assertJsonPath('data.wallet_balance', 250000)
        ->assertJsonPath('data.mentors.0.id', $this->mentor->id);

    $response = $this->postJson('/api/v1/workspace/booking-requests', [
        'source_flow' => 'STUDENT_REQUEST',
        'program_access_id' => $access->id,
        'topic' => 'Integral',
        'requested_date' => now()->addDays(3)->toDateString(),
        'start_time' => '16:00',
        'end_time' => '17:30',
        'mode' => 'ONLINE',
        'location' => 'Ruang Online',
        'student_offered_fee' => 125000,
        'student_note' => 'Pembahasan latihan',
        'pin' => '123456',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.source_flow', 'STUDENT_REQUEST')
        ->assertJsonPath('data.status', 'PENDING_ADMIN_REVIEW')
        ->assertJsonPath('data.wallet_hold.status', 'held');

    $bookingId = $response->json('data.id');
    $otherStudent = User::factory()->create();
    $otherStudent->assignRole('student');
    $otherStudent->forceFill(['pin_hash' => Hash::make('123456')])->save();
    Wallet::create([
        'user_id' => $otherStudent->id,
        'type' => WalletType::Student,
        'balance' => 250000,
        'pending_balance' => 0,
    ]);
    Sanctum::actingAs($otherStudent);
    $this->postJson('/api/v1/workspace/booking-requests', [
        'source_flow' => 'STUDENT_REQUEST',
        'program_access_id' => $access->id,
        'topic' => 'Foreign access attempt',
        'requested_date' => now()->addDays(3)->toDateString(),
        'start_time' => '16:00',
        'end_time' => '17:30',
        'mode' => 'ONLINE',
        'student_offered_fee' => 125000,
        'pin' => '123456',
    ])->assertNotFound();
    $this->postJson("/api/v1/workspace/booking-requests/{$bookingId}/cancel")
        ->assertNotFound();

    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/workspace/booking-requests/{$bookingId}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'CANCELLED')
        ->assertJsonPath('data.wallet_hold.status', 'released');

    $response = $this->postJson('/api/v1/workspace/booking-requests', [
        'source_flow' => 'STUDENT_REQUEST',
        'program_access_id' => $access->id,
        'topic' => 'Integral',
        'requested_date' => now()->addDays(3)->toDateString(),
        'start_time' => '16:00',
        'end_time' => '17:30',
        'mode' => 'ONLINE',
        'location' => 'Ruang Online',
        'student_offered_fee' => 125000,
        'student_note' => 'Pembahasan latihan',
        'pin' => '123456',
    ])->assertCreated();
    $bookingId = $response->json('data.id');
    $holdId = $response->json('data.wallet_hold.id');

    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/workspace/booking-requests', [
        'source_flow' => 'STUDENT_REQUEST',
        'program_access_id' => $access->id,
        'topic' => 'Integral',
        'requested_date' => now()->addDays(3)->toDateString(),
        'start_time' => '16:00',
        'end_time' => '17:30',
        'mode' => 'ONLINE',
        'location' => 'Ruang Online',
        'student_offered_fee' => 125000,
        'student_note' => 'Pembahasan latihan',
        'pin' => '123456',
    ])->assertStatus(409);

    Sanctum::actingAs($financeAdmin);
    $this->postJson("/api/v1/finance/holds/{$holdId}/release")
        ->assertNotFound();

    Sanctum::actingAs($admin);
    $this->getJson('/api/v1/admin/booking-requests')
        ->assertOk()
        ->assertJsonPath('data.data.0.id', $bookingId)
        ->assertJsonPath('data.summary.pending_admin', 1);
    $this->postJson("/api/v1/admin/booking-requests/{$bookingId}/review", [
        'decision' => 'approve',
    ])->assertUnprocessable();
    $this->postJson("/api/v1/admin/booking-requests/{$bookingId}/review", [
        'decision' => 'approve',
        'mentor_id' => $this->mentor->id,
        'student_fee' => 125001,
        'mentor_fee' => 100000,
    ])->assertUnprocessable();
    $this->postJson("/api/v1/admin/booking-requests/{$bookingId}/review", [
        'decision' => 'approve',
        'mentor_id' => $this->mentor->id,
        'student_fee' => 120000,
        'mentor_fee' => 100000,
        'admin_note' => 'Fee disetujui',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'PENDING_MENTOR_CONFIRMATION')
        ->assertJsonPath('data.platform_margin', 20000);

    $otherMentor = User::factory()->create();
    $otherMentor->assignRole('mentor_utama');
    Sanctum::actingAs($otherMentor);
    $this->postJson("/api/v1/mentor/booking-requests/{$bookingId}/respond", [
        'decision' => 'approve',
    ])->assertNotFound();

    Sanctum::actingAs($this->mentor);
    $this->postJson("/api/v1/mentor/booking-requests/{$bookingId}/respond", [
        'decision' => 'approve',
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'BOOKED');

    $this->travelTo(now()->addDays(4));
    $this->postJson("/api/v1/mentor/booking-requests/{$bookingId}/complete")
        ->assertOk()
        ->assertJsonPath('data.status', 'COMPLETED')
        ->assertJsonPath('data.wallet_hold.status', 'settled');
    $this->postJson("/api/v1/mentor/booking-requests/{$bookingId}/complete")
        ->assertStatus(409);

    $this->assertDatabaseHas('wallets', [
        'user_id' => $this->student->id,
        'balance' => 130000,
        'pending_balance' => 0,
    ]);
    $this->assertDatabaseHas('wallets', [
        'user_id' => $this->mentor->id,
        'type' => WalletType::Mentor,
        'balance' => 100000,
    ]);
    $this->assertDatabaseHas('platform_wallets', [
        'account_key' => 'main',
        'balance' => 20000,
    ]);
});

it('unlocks installment session quotas only after payment and lets authorized admins configure them', function (): void {
    $program = Program::factory()->published()->create();
    $branch = Branch::create(['name' => 'Cabang Installment', 'code' => 'CINS', 'is_active' => true]);
    $batch = ProgramBatch::factory()->for($program)->create(['branch_id' => $branch->id]);
    $access = ProgramAccess::factory()->active()->create([
        'user_id' => $this->student->id,
        'program_id' => $program->id,
        'program_batch_id' => $batch->id,
    ]);
    $definition = ComponentDefinition::create([
        'code' => 'meeting',
        'name' => 'Meeting',
        'handler_template' => 'NATIVE',
        'is_system' => true,
        'is_available' => true,
    ]);
    ProgramComponent::create([
        'program_id' => $program->id,
        'component_definition_id' => $definition->id,
        'is_enabled' => true,
    ]);
    $installment = ProgramInstallment::create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'Termin 1',
        'amount' => 500000,
        'due_days_offset' => 30,
    ]);
    $tracker = EnrollmentInstallmentTracker::create([
        'program_access_id' => $access->id,
        'program_installment_id' => $installment->id,
        'status' => 'pending',
        'due_date' => now()->addDays(30),
        'amount_paid' => 0,
        'session_quota_unlock' => 2,
    ]);
    $secondInstallment = ProgramInstallment::create([
        'program_id' => $program->id,
        'term_number' => 2,
        'title' => 'Termin 2',
        'amount' => 500000,
        'due_days_offset' => 60,
    ]);
    $secondTracker = EnrollmentInstallmentTracker::create([
        'program_access_id' => $access->id,
        'program_installment_id' => $secondInstallment->id,
        'status' => 'paid',
        'due_date' => now()->addDays(60),
        'amount_paid' => 500000,
        'paid_at' => now(),
        'session_quota_unlock' => 2,
    ]);
    $admin = User::factory()->create(['branch_id' => $branch->id]);
    $admin->assignRole('admin_keuangan');

    Sanctum::actingAs($this->student);
    $quotaResponse = $this->getJson('/api/v1/workspace/schedule-quotas')
        ->assertOk()
        ->assertJsonPath('data.quotas.0.total_sessions', 4)
        ->assertJsonPath('data.quotas.0.unlocked_sessions', 2);
    $pendingTracker = collect($quotaResponse->json('data.quotas.0.trackers'))
        ->firstWhere('id', $tracker->id);
    $this->assertFalse($pendingTracker['is_unlocked']);
    $this->patchJson("/api/v1/admin/enrollments/{$access->id}/installment-quotas", [
        'quotas' => [['tracker_id' => $tracker->id, 'session_quota_unlock' => 3]],
    ])->assertForbidden();

    Sanctum::actingAs($admin);
    $this->patchJson("/api/v1/admin/enrollments/{$access->id}/installment-quotas", [
        'quotas' => [['tracker_id' => $tracker->id, 'session_quota_unlock' => 3]],
    ])->assertOk()
        ->assertJsonPath('data.0.session_quota_unlock', 3);
    $this->postJson("/api/v1/admin/enrollments/installments/{$tracker->id}/mark-paid")
        ->assertOk();
    foreach (range(1, 2) as $index) {
        WorkspaceBookingRequest::create([
            'user_id' => $this->student->id,
            'program_access_id' => $access->id,
            'subject' => "Reserved session {$index}",
            'status' => 'BOOKED',
        ]);
    }
    $this->patchJson("/api/v1/admin/enrollments/{$access->id}/installment-quotas", [
        'quotas' => [['tracker_id' => $tracker->id, 'session_quota_unlock' => 1]],
    ])->assertOk();

    Sanctum::actingAs($this->student);
    $quotaResponse = $this->getJson('/api/v1/workspace/schedule-quotas')
        ->assertOk()
        ->assertJsonPath('data.quotas.0.unlocked_sessions', 3)
        ->assertJsonPath('data.quotas.0.remaining_unlocked', 1);
    $updatedTracker = collect($quotaResponse->json('data.quotas.0.trackers'))
        ->firstWhere('id', $tracker->id);
    $this->assertTrue($updatedTracker['is_unlocked']);
    $this->assertSame(1, $updatedTracker['session_quota_unlock']);
});

it('returns UI-shaped mentor slots and reserves each slot for one booking', function (): void {
    $program = Program::factory()->published()->create();
    $batch = ProgramBatch::factory()->for($program)->create();
    $access = ProgramAccess::factory()->active()->create([
        'user_id' => $this->student->id,
        'program_id' => $program->id,
        'program_batch_id' => $batch->id,
    ]);
    $definition = ComponentDefinition::create([
        'code' => 'meeting',
        'name' => 'Meeting',
        'handler_template' => 'NATIVE',
        'is_system' => true,
        'is_available' => true,
    ]);
    ProgramComponent::create([
        'program_id' => $program->id,
        'component_definition_id' => $definition->id,
        'is_enabled' => true,
    ]);
    ProgramSession::factory()->count(2)->create(['program_batch_id' => $batch->id]);
    $mentorProfile = Mentor::create([
        'user_id' => $this->mentor->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $slot = MentorSchedule::create([
        'mentor_id' => $mentorProfile->id,
        'title' => 'Sesi Integral',
        'learning_topic' => 'Integral',
        'location' => 'Online',
        'status' => 'scheduled',
        'slot_status' => 'available',
        'start_time' => now()->addDays(4)->setTime(16, 0),
        'end_time' => now()->addDays(4)->setTime(17, 0),
        'duration_minutes' => 60,
        'is_active' => true,
        'row_status' => 1,
    ]);
    Wallet::create([
        'user_id' => $this->student->id,
        'type' => WalletType::Student,
        'balance' => 250000,
        'pending_balance' => 0,
    ]);
    $this->student->forceFill(['pin_hash' => Hash::make('123456')])->save();
    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/workspace/available-mentor-slots')
        ->assertOk()
        ->assertJsonPath('data.0.id', $slot->id)
        ->assertJsonPath('data.0.mentor_id', $this->mentor->id)
        ->assertJsonPath('data.0.learning_topic', 'Integral');

    $payload = [
        'source_flow' => 'MENTOR_SLOT',
        'available_time_id' => $slot->id,
        'program_access_id' => $access->id,
        'topic' => 'Integral',
        'student_offered_fee' => 125000,
        'student_note' => 'Fokus latihan',
        'pin' => '123456',
    ];
    $response = $this->postJson('/api/v1/workspace/booking-requests', $payload)
        ->assertCreated()
        ->assertJsonPath('data.mentor_id', $this->mentor->id)
        ->assertJsonPath('data.requested_date', now()->addDays(4)->toDateString());
    $this->assertDatabaseHas('mentor_schedules', ['id' => $slot->id, 'slot_status' => 'booked']);

    $this->postJson('/api/v1/workspace/booking-requests', $payload)
        ->assertStatus(409);
});

it('denies booking review routes to users without an existing review permission', function (): void {
    Sanctum::actingAs($this->student);

    $booking = $this->postJson('/api/v1/workspace/booking-requests', [
        'subject' => 'Matematika',
        'mentor_id' => $this->mentor->id,
    ])->assertCreated();
    $bookingId = $booking->json('data.id');

    $this->getJson('/api/v1/admin/booking-requests')->assertForbidden();
    $this->postJson("/api/v1/admin/booking-requests/{$bookingId}/review", [
        'decision' => 'approve',
    ])->assertForbidden();

    expect(WorkspaceBookingRequest::findOrFail($bookingId)->status)->toBe('pending');

    $reviewer = User::factory()->create();
    $reviewer->assignRole(Role::findByName('admin_operasional', 'web'));
    $reviewer->assignRole(Role::findByName('admin_operasional', 'sanctum'));
    Sanctum::actingAs($reviewer);

    $this->getJson('/api/v1/admin/booking-requests')->assertOk();
    $this->postJson("/api/v1/admin/booking-requests/{$bookingId}/review", [
        'decision' => 'approve',
        'mentor_id' => $this->mentor->id,
    ])->assertOk();
    expect(WorkspaceBookingRequest::findOrFail($bookingId)->status)->toBe('approved');
});

it('requires the mentor role to access mentor booking operations', function (): void {
    $booking = WorkspaceBookingRequest::create([
        'user_id' => $this->student->id,
        'mentor_id' => $this->student->id,
        'subject' => 'Matematika',
        'status' => 'pending',
    ]);

    Sanctum::actingAs($this->student);

    $this->getJson('/api/v1/mentor/booking-requests')->assertForbidden();
    $this->postJson("/api/v1/mentor/booking-requests/{$booking->id}/respond", [
        'decision' => 'approve',
    ])->assertForbidden();

    $assignedBooking = WorkspaceBookingRequest::create([
        'user_id' => $this->student->id,
        'mentor_id' => $this->mentor->id,
        'subject' => 'Aljabar',
        'status' => 'pending',
    ]);

    Sanctum::actingAs($this->mentor);

    $this->getJson('/api/v1/mentor/booking-requests')
        ->assertOk()
        ->assertJsonPath('data.0.id', $assignedBooking->id);
    $this->postJson("/api/v1/mentor/booking-requests/{$assignedBooking->id}/respond", [
        'decision' => 'approve',
    ])->assertOk();
    expect($assignedBooking->fresh()->status)->toBe('approved');
});

it('rejects booking requests assigned to a non-mentor user', function (): void {
    Sanctum::actingAs($this->student);

    $this->postJson('/api/v1/workspace/booking-requests', [
        'subject' => 'Matematika',
        'mentor_id' => $this->student->id,
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mentor_id');
});
