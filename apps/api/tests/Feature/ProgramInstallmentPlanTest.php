<?php

use App\Models\Program;
use App\Models\ProgramBatch;
use App\Models\ProgramInstallment;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(LazilyRefreshDatabase::class);

it('saves an ordered fixed and percentage installment plan for a program', function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('superadmin', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('program.update', 'web'));
    Sanctum::actingAs($user);
    $program = Program::factory()->create();

    $this->putJson("/api/v1/admin/programs/{$program->id}/installments", [
        'installments' => [
            [
                'term_number' => 1,
                'title' => 'Pembayaran awal',
                'amount_mode' => 'fixed',
                'amount' => '30000.00',
                'due_days_offset' => 0,
                'session_quota_unlock' => 1,
            ],
            [
                'term_number' => 2,
                'title' => 'Pelunasan',
                'amount_mode' => 'percentage',
                'amount_percentage' => '70.0000',
                'due_days_offset' => 7,
                'session_quota_unlock' => 2,
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('data.installments.0.term_number', 1)
        ->assertJsonPath('data.installments.1.amount_mode', 'percentage');

    expect(ProgramInstallment::query()->where('program_id', $program->id)->active()->count())->toBe(2);
});

it('rejects invalid installment amounts and non-sequential term numbers', function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('superadmin', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('program.update', 'web'));
    Sanctum::actingAs($user);
    $program = Program::factory()->create();

    $this->putJson("/api/v1/admin/programs/{$program->id}/installments", [
        'installments' => [
            [
                'term_number' => 2,
                'title' => 'Termin',
                'amount_mode' => 'percentage',
                'amount_percentage' => '0',
                'due_days_offset' => 0,
            ],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['installments.0.term_number', 'installments.0.amount_percentage']);
});

it('stores batch term overrides only for terms owned by its program', function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user = User::factory()->create();
    $user->givePermissionTo(Permission::findOrCreate('program-batch.manage', 'web'));
    Sanctum::actingAs($user);
    $program = Program::factory()->create();
    $term = ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'DP',
        'amount' => '30000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);

    $this->postJson("/api/v1/admin/programs/{$program->id}/batches", [
        'name' => 'Batch Override',
        'code' => 'BATCH-OVERRIDE',
        'mode' => 'ONLINE',
        'installment_overrides' => [[
            'program_installment_id' => $term->id,
            'amount_mode' => 'fixed',
            'amount' => '25000.00',
            'due_days_offset' => 2,
        ]],
    ])->assertCreated()
        ->assertJsonPath('data.installment_overrides.0.amount', '25000.00');

    $otherProgram = Program::factory()->create();
    $otherTerm = ProgramInstallment::query()->create([
        'program_id' => $otherProgram->id,
        'term_number' => 1,
        'title' => 'Other DP',
        'amount' => '20000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);

    $this->postJson("/api/v1/admin/programs/{$program->id}/batches", [
        'name' => 'Invalid Batch',
        'code' => 'BATCH-INVALID',
        'mode' => 'ONLINE',
        'installment_overrides' => [[
            'program_installment_id' => $otherTerm->id,
            'amount_mode' => 'fixed',
            'amount' => '15000.00',
        ]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['installment_overrides.0.program_installment_id']);

    expect(ProgramBatch::query()->where('code', 'BATCH-INVALID')->exists())->toBeFalse();
});
