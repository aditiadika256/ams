<?php

use App\Models\Mentor;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('lets mentors save and reuse their encrypted primary withdrawal channel', function (): void {
    $mentor = User::factory()->create();
    $mentor->assignRole('mentor_utama');
    Sanctum::actingAs($mentor);

    $payload = [
        'bank_name' => 'Bank Arkanin',
        'bank_account_number' => '1234567890',
        'bank_account_name' => 'Mentor Example',
    ];

    $this->putJson('/api/v1/wallet/withdrawal-channel', $payload)
        ->assertOk()
        ->assertJsonPath('data.bank_name', $payload['bank_name'])
        ->assertJsonPath('data.bank_account_number', $payload['bank_account_number'])
        ->assertJsonPath('data.bank_account_name', $payload['bank_account_name'])
        ->assertJsonPath('data.is_primary', true);

    $this->putJson('/api/v1/wallet/withdrawal-channel', [
        ...$payload,
        'bank_account_number' => '9988776655',
    ])->assertOk();

    $this->getJson('/api/v1/wallet/withdrawal-channels')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.bank_account_number', '9988776655');

    $this->getJson('/api/v1/wallet/me')
        ->assertOk()
        ->assertJsonPath('data.primary_withdrawal_channel.bank_account_number', '9988776655');

    $storedAccount = DB::table('mentor_withdrawal_channels')
        ->where('user_id', $mentor->id)
        ->value('bank_account_number');

    expect($storedAccount)->not->toBe('9988776655')
        ->and(Crypt::decryptString($storedAccount))->toBe('9988776655');
});

it('does not expose another mentor withdrawal channel', function (): void {
    $mentor = User::factory()->create();
    $mentor->assignRole('mentor_utama');
    Sanctum::actingAs($mentor);

    $this->putJson('/api/v1/wallet/withdrawal-channel', [
        'bank_name' => 'Bank Arkanin',
        'bank_account_number' => '1234567890',
        'bank_account_name' => 'Mentor Example',
    ])->assertOk();

    $otherMentor = User::factory()->create();
    DB::table('mentor_withdrawal_channels')->insert([
        'user_id' => $otherMentor->id,
        'bank_name' => 'Other Bank',
        'bank_account_number' => Crypt::encryptString('0000000000'),
        'bank_account_name' => Crypt::encryptString('Other Mentor'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->getJson('/api/v1/wallet/withdrawal-channels')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.bank_account_number', '1234567890');
});

it('rejects withdrawal-channel access for non-mentors', function (): void {
    $student = User::factory()->create();
    $student->assignRole('student');
    Sanctum::actingAs($student);

    $this->getJson('/api/v1/wallet/withdrawal-channels')->assertForbidden();
});

it('requires authentication to list withdrawal channels', function (): void {
    $this->getJson('/api/v1/wallet/withdrawal-channels')->assertUnauthorized();
});

it('validates withdrawal-channel fields', function (): void {
    $mentor = User::factory()->create();
    $mentor->assignRole('mentor_utama');
    Sanctum::actingAs($mentor);

    $this->putJson('/api/v1/wallet/withdrawal-channel', [
        'bank_name' => '',
        'bank_account_number' => '',
        'bank_account_name' => '',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'bank_name',
            'bank_account_number',
            'bank_account_name',
        ]);
});

it('restricts admin withdrawal-channel details to finance users', function (): void {
    $mentorUser = User::factory()->create();
    $mentorUser->assignRole('mentor_utama');
    $mentor = Mentor::query()->create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
    ]);
    Sanctum::actingAs($mentorUser);

    $this->putJson('/api/v1/wallet/withdrawal-channel', [
        'bank_name' => 'Bank Arkanin',
        'bank_account_number' => '1234567890',
        'bank_account_name' => 'Mentor Example',
    ])->assertOk();

    $financeUser = User::factory()->create();
    $financeUser->givePermissionTo(Permission::findByName('finance-withdrawal.view', 'web'));
    Sanctum::actingAs($financeUser);

    $this->getJson("/api/v1/admin/mentors/{$mentor->id}/withdrawal-channels")
        ->assertOk()
        ->assertJsonPath('data.withdrawal_channels.0.bank_account_number', '1234567890');

    $otherUser = User::factory()->create();
    Sanctum::actingAs($otherUser);

    $this->getJson("/api/v1/admin/mentors/{$mentor->id}/withdrawal-channels")
        ->assertForbidden();
});
