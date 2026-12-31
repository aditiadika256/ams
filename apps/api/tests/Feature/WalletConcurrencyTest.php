<?php

use App\Domain\Finance\WalletService;
use App\Enums\WalletType;
use App\Exceptions\DomainConflictException;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('creates wallet and accurately credits balance', function () {
    $user = User::factory()->create();
    $service = app(WalletService::class);

    $wallet = $service->getOrCreateWallet($user, WalletType::Student);
    expect((float) $wallet->balance)->toBe(0.0);

    $service->credit($wallet, 50000.00, 'manual_credit', '1', 'Topup saldo');

    $wallet->refresh();
    expect((float) $wallet->balance)->toBe(50000.00);
});

it('prevents debit when balance is insufficient', function () {
    $user = User::factory()->create();
    $service = app(WalletService::class);

    $wallet = $service->getOrCreateWallet($user, WalletType::Student);
    $service->credit($wallet, 20000.00, 'manual_credit', '1', 'Saldo awal');

    expect(fn () => $service->debit($wallet, 50000.00, 'purchase', '2', 'Beli buku'))
        ->toThrow(DomainConflictException::class);

    $wallet->refresh();
    expect((float) $wallet->balance)->toBe(20000.00);
});

it('locks out user after 3 consecutive wrong PIN attempts for 30 minutes', function () {
    $user = User::factory()->create();
    $service = app(WalletService::class);

    $service->setPin($user, '123456');

    // Attempt 1: wrong PIN
    expect(fn () => $service->verifyPin($user, '000000'))
        ->toThrow(DomainConflictException::class);
    $user->refresh();
    expect($user->pin_failed_attempts)->toBe(1);

    // Attempt 2: wrong PIN
    expect(fn () => $service->verifyPin($user, '000000'))
        ->toThrow(DomainConflictException::class);
    $user->refresh();
    expect($user->pin_failed_attempts)->toBe(2);

    // Attempt 3: wrong PIN -> locks out
    expect(fn () => $service->verifyPin($user, '000000'))
        ->toThrow(DomainConflictException::class);
    $user->refresh();
    expect($user->isPinLocked())->toBeTrue()
        ->and($user->pin_locked_until)->not->toBeNull();

    // 4th attempt immediately rejected as PIN_LOCKED
    expect(fn () => $service->verifyPin($user, '123456'))
        ->toThrow(DomainConflictException::class);
});

it('requires the current PIN before changing an existing wallet PIN', function () {
    $user = User::factory()->create(['pin_hash' => Hash::make('123456')]);
    Sanctum::actingAs($user);

    $this->postJson('/api/v1/wallet/pin', ['pin' => '654321'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_pin');

    expect(Hash::check('123456', $user->fresh()->pin_hash))->toBeTrue();

    $this->postJson('/api/v1/wallet/pin', [
        'pin' => '654321',
        'current_pin' => '000000',
    ])->assertStatus(409);
    expect(Hash::check('123456', $user->fresh()->pin_hash))->toBeTrue();

    $this->postJson('/api/v1/wallet/pin', [
        'pin' => '654321',
        'current_pin' => '123456',
    ])->assertSuccessful();
    expect(Hash::check('654321', $user->fresh()->pin_hash))->toBeTrue();
});

it('does not debit an order twice when the wallet payment is retried', function () {
    $user = User::factory()->create(['pin_hash' => Hash::make('123456')]);
    $service = app(WalletService::class);
    $wallet = $service->getOrCreateWallet($user, WalletType::Student);
    $service->credit($wallet, 2000);
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'total' => '500.00',
    ]);

    $service->payOrderWithWallet($user, $order, '123456');

    expect(fn () => $service->payOrderWithWallet($user, $order, '123456'))
        ->toThrow(DomainConflictException::class);
    expect((float) $wallet->fresh()->balance)->toBe(1500.0)
        ->and($order->fresh()->status)->toBe('paid');
});

it('counts wrong PIN attempts from the latest persisted user state', function () {
    $user = User::factory()->create(['pin_hash' => Hash::make('123456')]);
    $firstRequestUser = $user->fresh();
    $secondRequestUser = $user->fresh();
    $service = app(WalletService::class);

    foreach ([$firstRequestUser, $secondRequestUser] as $requestUser) {
        expect(fn () => $service->verifyPin($requestUser, '000000'))
            ->toThrow(DomainConflictException::class);
    }

    expect($user->fresh()->pin_failed_attempts)->toBe(2);
});
