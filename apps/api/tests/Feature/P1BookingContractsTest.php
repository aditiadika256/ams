<?php

use App\Models\User;
use App\Models\WorkspaceBookingRequest;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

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
        ->assertJsonPath('data.0.id', $id);

    $this->postJson("/api/v1/workspace/booking-requests/{$id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $this->postJson("/api/v1/workspace/booking-requests/{$id}/cancel")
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
    $reviewer->givePermissionTo(Permission::findByName('manage_learning_content', 'web'));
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
