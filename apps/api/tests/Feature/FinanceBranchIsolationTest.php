<?php

use App\Models\Branch;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletHold;
use App\Models\Withdrawal;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('limits withdrawals and wallet holds to the finance operator branch', function (): void {
    $branchA = Branch::create(['name' => 'Cabang Finance A', 'code' => 'CFA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Finance B', 'code' => 'CFB', 'is_active' => true]);
    $userA = User::factory()->create(['branch_id' => $branchA->id]);
    $userB = User::factory()->create(['branch_id' => $branchB->id]);
    $walletA = Wallet::withoutGlobalScopes()->create([
        'user_id' => $userA->id,
        'branch_id' => $branchA->id,
        'type' => 'mentor',
        'balance' => 1000,
        'pending_balance' => 0,
    ]);
    $walletB = Wallet::withoutGlobalScopes()->create([
        'user_id' => $userB->id,
        'branch_id' => $branchB->id,
        'type' => 'mentor',
        'balance' => 1000,
        'pending_balance' => 0,
    ]);
    Withdrawal::query()->create([
        'user_id' => $userA->id,
        'wallet_id' => $walletA->id,
        'amount' => 100,
        'bank_name' => 'Bank A',
        'bank_account_number' => '1001',
        'bank_account_name' => 'Mentor A',
        'status' => 'pending',
    ]);
    $foreignWithdrawal = Withdrawal::query()->create([
        'user_id' => $userB->id,
        'wallet_id' => $walletB->id,
        'amount' => 100,
        'bank_name' => 'Bank B',
        'bank_account_number' => '2002',
        'bank_account_name' => 'Mentor B',
        'status' => 'pending',
    ]);
    WalletHold::query()->create([
        'user_id' => $userA->id,
        'wallet_id' => $walletA->id,
        'amount' => 100,
        'reason' => 'Booking A',
        'status' => 'held',
        'row_status' => 1,
    ]);
    $foreignHold = WalletHold::query()->create([
        'user_id' => $userB->id,
        'wallet_id' => $walletB->id,
        'amount' => 100,
        'reason' => 'Booking B',
        'status' => 'held',
        'row_status' => 1,
    ]);

    $financeUser = User::factory()->create(['branch_id' => $branchA->id]);
    foreach (['finance-withdrawal.view', 'finance-withdrawal.approve', 'view_finance_reports', 'finance-transaction.view', 'finance-transaction.manage'] as $permission) {
        $financeUser->givePermissionTo(Permission::findByName($permission, 'web'));
    }
    Sanctum::actingAs($financeUser);

    $this->getJson('/api/v1/admin/withdrawals')
        ->assertOk()
        ->assertJsonCount(1, 'data.data');

    $this->getJson('/api/v1/finance/holds')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->postJson("/api/v1/admin/withdrawals/{$foreignWithdrawal->id}/approve", [
        'transfer_reference' => 'TRF-FOREIGN',
    ])->assertNotFound();

    $this->postJson("/api/v1/finance/holds/{$foreignHold->id}/release")->assertNotFound();
});
