<?php

use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('generates finance reports from order totals and scopes them to the operator branch', function (): void {
    $branchA = Branch::create(['name' => 'Cabang Report A', 'code' => 'CRA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Report B', 'code' => 'CRB', 'is_active' => true]);
    $userA = User::factory()->create(['branch_id' => $branchA->id]);
    $userB = User::factory()->create(['branch_id' => $branchB->id]);

    Order::withoutGlobalScopes()->create([
        'branch_id' => $branchA->id,
        'user_id' => $userA->id,
        'status' => 'paid',
        'total' => '1500.00',
        'currency' => 'IDR',
        'created_at' => now(),
    ]);
    Order::withoutGlobalScopes()->create([
        'branch_id' => $branchB->id,
        'user_id' => $userB->id,
        'status' => 'paid',
        'total' => '9000.00',
        'currency' => 'IDR',
        'created_at' => now(),
    ]);

    $financeUser = User::factory()->create(['branch_id' => $branchA->id]);
    $financeUser->givePermissionTo(Permission::findByName('view_finance_reports', 'web'));
    $financeUser->givePermissionTo(Permission::findByName('finance-report.view', 'web'));
    Sanctum::actingAs($financeUser);

    $this->getJson('/api/v1/finance/revenue/summary')
        ->assertOk()
        ->assertJsonPath('data.today', '1500.00');

    $date = now()->toDateString();
    $this->getJson("/api/v1/finance/revenue/daily?start_date={$date}&end_date={$date}")
        ->assertOk()
        ->assertJsonPath('data.0.revenue', '1500.00');

    $this->getJson("/api/v1/finance/reports/custom?start_date={$date}&end_date={$date}&type=revenue&group_by=month")
        ->assertOk()
        ->assertJsonPath('data.0.date', now()->format('Y-m'))
        ->assertJsonPath('data.0.value', '1500.00');
});
