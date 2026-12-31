<?php

use App\Domain\Finance\TransactionController;
use App\Models\Order;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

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
