<?php

use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\PaymentAttempt;
use App\Models\StoreOrder;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('links a pending payment attempt to either order type and reserves local references uniquely', function () {
    $user = User::factory()->create();
    $programOrder = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'total' => '25000.00',
    ]);
    $storeOrder = StoreOrder::query()->create([
        'user_id' => $user->id,
        'order_number' => 'STORE-ATTEMPT-001',
        'shipping_name' => 'Budi',
        'shipping_phone' => '08123456789',
        'shipping_address' => 'Alamat',
    ]);

    $attributes = [
        'provider' => 'duitku',
        'channel' => 'qris',
        'amount' => '25000.00',
        'local_reference' => 'PAY-LOCAL-001',
        'status' => 'pending',
        'expires_at' => now()->addHour(),
    ];
    $programAttempt = $programOrder->paymentAttempts()->create($attributes);
    $storeAttempt = $storeOrder->paymentAttempts()->create([
        ...$attributes,
        'local_reference' => 'PAY-LOCAL-002',
    ]);

    expect($programAttempt->payable->is($programOrder))->toBeTrue()
        ->and($storeAttempt->payable->is($storeOrder))->toBeTrue()
        ->and($programAttempt->amount)->toBe('25000.00')
        ->and($programAttempt->status)->toBe('pending');

    expect(fn () => PaymentAttempt::query()->create($attributes))
        ->toThrow(QueryException::class);
});

it('preserves transfer-account snapshots on Program and Store orders', function () {
    $user = User::factory()->create();
    $account = PaymentAccount::query()->create([
        'bank_name' => 'Bank Nusantara',
        'account_holder' => 'PT Arkanin',
        'account_number' => '1234567890',
    ]);
    $snapshot = $account->only(['id', 'bank_name', 'account_holder', 'account_number']);

    $programOrder = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'total' => '25000.00',
        'payment_account_id' => $account->id,
        'payment_account_snapshot' => $snapshot,
    ]);
    $storeOrder = StoreOrder::query()->create([
        'user_id' => $user->id,
        'order_number' => 'STORE-SNAPSHOT-001',
        'shipping_name' => 'Budi',
        'shipping_phone' => '08123456789',
        'shipping_address' => 'Alamat',
        'payment_account_id' => $account->id,
        'payment_account_snapshot' => $snapshot,
    ]);

    expect((new OrderResource($programOrder))->resolve()['payment_account_snapshot'])->toEqual($snapshot)
        ->and($programOrder->paymentAccount->is($account))->toBeTrue()
        ->and($storeOrder->fresh()->payment_account_snapshot)->toEqual($snapshot)
        ->and($storeOrder->paymentAccount->is($account))->toBeTrue();
});
