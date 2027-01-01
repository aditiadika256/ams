<?php

use App\Domain\Finance\TransactionController;
use App\Models\Order;
use App\Models\Transaction;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

it('does not treat a non-order transaction relation as an order during approval', function () {
    Http::fake();
    $user = User::factory()->create();
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'total' => '1000.00',
    ]);
    $transaction = Transaction::query()->create([
        'reference_number' => 'TRX-WRONG-RELATED-TYPE',
        'type' => 'income',
        'category' => 'purchase',
        'amount' => '1000.00',
        'transaction_date' => now()->toDateString(),
        'status' => 'pending',
        'user_id' => $user->id,
        'related_id' => $order->id,
        'related_type' => 'App\\Models\\Withdrawal',
    ]);

    $response = app(TransactionController::class)->approve(
        Request::create('/api/v1/admin/transactions/'.$transaction->id.'/approve', 'POST'),
        $transaction->id,
    );

    expect($response->getStatusCode())->toBe(200)
        ->and($transaction->fresh()->status)->toBe('completed')
        ->and($order->fresh()->status)->toBe('pending');
});

it('does not treat a non-order transaction relation as an order during rejection', function () {
    Http::fake();
    $user = User::factory()->create();
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'total' => '1000.00',
    ]);
    $transaction = Transaction::query()->create([
        'reference_number' => 'TRX-WRONG-RELATED-TYPE-REJECT',
        'type' => 'income',
        'category' => 'purchase',
        'amount' => '1000.00',
        'transaction_date' => now()->toDateString(),
        'status' => 'pending',
        'user_id' => $user->id,
        'related_id' => $order->id,
        'related_type' => 'App\\Models\\Withdrawal',
    ]);

    $response = app(TransactionController::class)->reject(
        Request::create('/api/v1/admin/transactions/'.$transaction->id.'/reject', 'POST'),
        $transaction->id,
    );

    expect($response->getStatusCode())->toBe(200)
        ->and($transaction->fresh()->status)->toBe('cancelled')
        ->and($order->fresh()->status)->toBe('pending');
});

it('requires the dedicated approval route to complete an order payment transaction', function (): void {
    $this->seed(RolesSeeder::class);
    $owner = User::factory()->create();
    $order = Order::query()->create([
        'user_id' => $owner->id,
        'status' => 'pending',
        'total' => '1000.00',
    ]);
    $transaction = Transaction::query()->create([
        'reference_number' => 'TRX-GENERIC-COMPLETE',
        'type' => 'income',
        'category' => 'purchase',
        'amount' => '1000.00',
        'transaction_date' => now()->toDateString(),
        'status' => 'pending',
        'user_id' => $owner->id,
        'related_id' => $order->id,
        'related_type' => Order::class,
    ]);
    $financeUser = User::factory()->create();
    $financeUser->givePermissionTo(Permission::findByName('view_finance_reports', 'web'));
    $financeUser->givePermissionTo(Permission::findByName('finance-transaction.manage', 'web'));
    Sanctum::actingAs($financeUser);

    $this->putJson("/api/v1/finance/transactions/{$transaction->id}", [
        'status' => 'completed',
    ])->assertStatus(409);

    expect($transaction->fresh()->status)->toBe('pending')
        ->and($order->fresh()->status)->toBe('pending');
});

it('does not allow deleting a transaction linked to a business record', function (): void {
    $this->seed(RolesSeeder::class);
    $owner = User::factory()->create();
    $order = Order::query()->create([
        'user_id' => $owner->id,
        'status' => 'paid',
        'total' => '1000.00',
    ]);
    $transaction = Transaction::query()->create([
        'reference_number' => 'TRX-DELETE-LINKED',
        'type' => 'income',
        'category' => 'purchase',
        'amount' => '1000.00',
        'transaction_date' => now()->toDateString(),
        'status' => 'completed',
        'user_id' => $owner->id,
        'related_id' => $order->id,
        'related_type' => Order::class,
    ]);
    $financeUser = User::factory()->create();
    $financeUser->givePermissionTo(Permission::findByName('view_finance_reports', 'web'));
    $financeUser->givePermissionTo(Permission::findByName('finance-transaction.manage', 'web'));
    Sanctum::actingAs($financeUser);

    $this->deleteJson("/api/v1/finance/transactions/{$transaction->id}")->assertStatus(409);

    expect(Transaction::withTrashed()->find($transaction->id))->not->toBeNull();
});

it('does not approve or refund transactions linked to a refund-requested order', function (): void {
    $this->seed(RolesSeeder::class);
    $owner = User::factory()->create();
    $financeUser = User::factory()->create();
    $financeUser->givePermissionTo(Permission::findByName('finance-transaction.approve', 'web'));
    $approvalOrder = Order::query()->create([
        'user_id' => $owner->id,
        'status' => 'refund_requested',
        'total' => '1000.00',
    ]);
    $rejectionOrder = Order::query()->create([
        'user_id' => $owner->id,
        'status' => 'refund_requested',
        'total' => '1000.00',
    ]);
    $approval = Transaction::query()->create([
        'reference_number' => 'TRX-REFUND-REQUEST-APPROVE',
        'type' => 'income',
        'category' => 'purchase',
        'amount' => '1000.00',
        'transaction_date' => now()->toDateString(),
        'status' => 'pending',
        'user_id' => $owner->id,
        'related_id' => $approvalOrder->id,
        'related_type' => Order::class,
    ]);
    $rejection = Transaction::query()->create([
        'reference_number' => 'TRX-REFUND-REQUEST-REJECT',
        'type' => 'income',
        'category' => 'purchase',
        'amount' => '1000.00',
        'transaction_date' => now()->toDateString(),
        'status' => 'pending',
        'user_id' => $owner->id,
        'related_id' => $rejectionOrder->id,
        'related_type' => Order::class,
    ]);
    Sanctum::actingAs($financeUser);

    $approveResponse = $this->postJson("/api/v1/admin/transactions/{$approval->id}/approve");
    $rejectResponse = $this->postJson("/api/v1/admin/transactions/{$rejection->id}/reject");

    $approveResponse->assertConflict();
    $rejectResponse->assertConflict();
    expect($approvalOrder->fresh()->status)->toBe('refund_requested')
        ->and($rejectionOrder->fresh()->status)->toBe('refund_requested')
        ->and($approval->fresh()->status)->toBe('pending')
        ->and($rejection->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('wallet_transactions', 0);
});
