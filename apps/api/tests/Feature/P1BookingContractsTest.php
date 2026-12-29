<?php

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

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
