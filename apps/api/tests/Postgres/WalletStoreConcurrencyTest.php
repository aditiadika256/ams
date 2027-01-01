<?php

use App\Domain\Store\StoreController;
use App\Domain\Sales\OrderController;
use App\Enums\WalletType;
use App\Models\PointWallet;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\StoreProduct;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\StoreFinanceConcurrencyProbe;

beforeEach(function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Concurrency suite requires PostgreSQL.');
    }

    if (! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
        throw new RuntimeException('PostgreSQL concurrency suite requires a database name ending in _test.');
    }

    $this->marker = 'pg-fin-'.Str::lower((string) Str::ulid());
    $this->orderNumber = 'STR-'.substr(hash('sha256', $this->marker), 0, 24);
});

afterEach(function (): void {
    if (! isset($this->marker) || DB::getDriverName() !== 'pgsql') {
        return;
    }

    $userIds = User::query()->where('email', 'like', "{$this->marker}%")->pluck('id');
    $walletIds = Wallet::query()->whereIn('user_id', $userIds)->pluck('id');
    Withdrawal::query()->whereIn('wallet_id', $walletIds)->delete();
    WalletTransaction::query()->whereIn('wallet_id', $walletIds)->delete();
    Wallet::query()->whereIn('id', $walletIds)->delete();
    PointWallet::query()->whereIn('user_id', $userIds)->delete();
    $orderIds = Order::query()->whereIn('user_id', $userIds)->pluck('id');
    OrderItem::query()->whereIn('order_id', $orderIds)->delete();
    Order::query()->whereIn('id', $orderIds)->delete();

    $orderIds = StoreOrder::query()->where('order_number', $this->orderNumber)->pluck('id');
    StoreOrderItem::query()->whereIn('store_order_id', $orderIds)->delete();
    StoreOrder::query()->whereIn('id', $orderIds)->delete();
    StoreProduct::query()->where('slug', 'like', "{$this->marker}%")->forceDelete();
    User::query()->whereIn('id', $userIds)->delete();
});

it('allows only one concurrent withdrawal against the final wallet balance', function (): void {
    $user = User::factory()->create(['email' => "{$this->marker}-withdrawal@example.test"]);
    $user->update(['pin_hash' => Hash::make('123456')]);
    $wallet = Wallet::query()->create([
        'user_id' => $user->id,
        'type' => WalletType::Mentor,
        'balance' => '10000.00',
        'pending_balance' => '0.00',
    ]);
    $connection = config('database.connections.pgsql');
    $results = Concurrency::driver('process')->run([
        StoreFinanceConcurrencyProbe::requestWithdrawal($user->id, $connection),
        StoreFinanceConcurrencyProbe::requestWithdrawal($user->id, $connection),
    ]);

    expect(collect($results)->where('ok', true))->toHaveCount(1)
        ->and(collect($results)->where('code', 'INSUFFICIENT_BALANCE'))->toHaveCount(1)
        ->and((float) $wallet->fresh()->balance)->toBe(0.0)
        ->and((float) $wallet->fresh()->pending_balance)->toBe(10000.0)
        ->and(Withdrawal::query()->where('wallet_id', $wallet->id)->count())->toBe(1)
        ->and(WalletTransaction::query()->where('wallet_id', $wallet->id)->count())->toBe(1);
});

it('counts concurrent incorrect wallet PIN attempts without losing updates', function (): void {
    $user = User::factory()->create(['email' => "{$this->marker}-pin-lock@example.test"]);
    $user->update(['pin_hash' => Hash::make('123456')]);
    $connection = config('database.connections.pgsql');

    $results = Concurrency::driver('process')->run([
        StoreFinanceConcurrencyProbe::verifyWrongPin($user->id, $connection),
        StoreFinanceConcurrencyProbe::verifyWrongPin($user->id, $connection),
        StoreFinanceConcurrencyProbe::verifyWrongPin($user->id, $connection),
    ]);

    expect(count($results))->toBe(3)
        ->and($user->fresh()->pin_failed_attempts)->toBe(3)
        ->and($user->fresh()->isPinLocked())->toBeTrue();
});

it('debits a wallet once for concurrent attempts to pay the same order', function (): void {
    $user = User::factory()->create(['email' => "{$this->marker}-wallet-pay@example.test"]);
    $user->update(['pin_hash' => Hash::make('123456')]);
    $wallet = Wallet::query()->create([
        'user_id' => $user->id,
        'type' => WalletType::Student,
        'balance' => '2000.00',
        'pending_balance' => '0.00',
    ]);
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'total' => '1000.00',
    ]);
    $connection = config('database.connections.pgsql');

    $results = Concurrency::driver('process')->run([
        StoreFinanceConcurrencyProbe::payOrderWithWallet($user->id, $order->id, $connection),
        StoreFinanceConcurrencyProbe::payOrderWithWallet($user->id, $order->id, $connection),
    ]);

    expect(collect($results)->where('ok', true))->toHaveCount(1)
        ->and(collect($results)->where('code', 'ORDER_NOT_PAYABLE'))->toHaveCount(1)
        ->and((float) $wallet->fresh()->balance)->toBe(1000.0)
        ->and($order->fresh()->status)->toBe('paid')
        ->and(WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->where('reference_type', Order::class)
            ->where('reference_id', (string) $order->id)
            ->count())->toBe(1);
});

it('allows only one concurrent refund of a paid program order', function (): void {
    $user = User::factory()->create(['email' => "{$this->marker}-program-refund@example.test"]);
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'paid',
        'total' => '1000.00',
    ]);
    $connection = config('database.connections.pgsql');

    $results = Concurrency::driver('process')->run([
        StoreFinanceConcurrencyProbe::refundProgramOrder($user->id, $order->id, $connection),
        StoreFinanceConcurrencyProbe::refundProgramOrder($user->id, $order->id, $connection),
    ]);

    expect(collect($results)->where('status', 200))->toHaveCount(1)
        ->and(collect($results)->where('status', 409))->toHaveCount(1)
        ->and($order->fresh()->status)->toBe('refund_requested')
        ->and($order->fresh()->meta['refund_requested_at'])->not->toBeNull()
        ->and($order->fresh()->meta['refund_reason'])->toBe('Concurrent refund test');
});

it('restocks a refunded store order only once under concurrent requests', function (): void {
    $user = User::factory()->create(['email' => "{$this->marker}-store@example.test"]);
    $products = collect(range(1, 8))->map(fn (int $index) => StoreProduct::query()->create([
        'name' => "Concurrency Product {$index}",
        'slug' => "{$this->marker}-product-{$index}",
        'price_points' => 0,
        'price_cash' => '100.00',
        'stock' => 0,
        'is_active' => true,
    ]));
    $order = StoreOrder::query()->create([
        'user_id' => $user->id,
        'order_number' => $this->orderNumber,
        'status' => 'shipped',
        'total_points' => 0,
        'total_cash' => '800.00',
        'payment_method' => 'cash',
        'shipping_name' => 'Test User',
        'shipping_phone' => '123456',
        'shipping_address' => 'Test Address',
    ]);
    foreach ($products as $product) {
        StoreOrderItem::query()->create([
            'store_order_id' => $order->id,
            'store_product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 1,
            'points_each' => 0,
            'cash_each' => '100.00',
        ]);
    }

    $connection = config('database.connections.pgsql');
    $results = Concurrency::driver('process')->run([
        StoreFinanceConcurrencyProbe::refundStoreOrder($user->id, $order->id, $connection),
        StoreFinanceConcurrencyProbe::refundStoreOrder($user->id, $order->id, $connection),
    ]);

    expect(collect($results)->where('status', 200))->toHaveCount(1)
        ->and(collect($results)->where('status', 409))->toHaveCount(1)
        ->and($order->fresh()->status)->toBe('refunded')
        ->and($order->fresh()->refunded_at)->not->toBeNull()
        ->and($products->every(fn (StoreProduct $product): bool => $product->fresh()->stock === 1))->toBeTrue();
});

it('rejects a store refund when the order changes after its initial status check', function (): void {
    $user = User::factory()->create(['email' => "{$this->marker}-stale-refund@example.test"]);
    $product = StoreProduct::query()->create([
        'name' => 'Stale Refund Product',
        'slug' => "{$this->marker}-stale-refund-product",
        'price_points' => 0,
        'price_cash' => '100.00',
        'stock' => 0,
        'is_active' => true,
    ]);
    $order = StoreOrder::query()->create([
        'user_id' => $user->id,
        'order_number' => $this->orderNumber,
        'status' => 'shipped',
        'total_points' => 0,
        'total_cash' => '100.00',
        'payment_method' => 'cash',
        'shipping_name' => 'Test User',
        'shipping_phone' => '123456',
        'shipping_address' => 'Test Address',
    ]);
    StoreOrderItem::query()->create([
        'store_order_id' => $order->id,
        'store_product_id' => $product->id,
        'product_name' => $product->name,
        'quantity' => 1,
        'points_each' => 0,
        'cash_each' => '100.00',
    ]);

    $statusChanged = false;
    DB::listen(function (QueryExecuted $query) use (&$statusChanged, $order): void {
        if (! $statusChanged
            && str_starts_with(strtolower($query->sql), 'select')
            && str_contains($query->sql, 'store_orders')
            && str_contains($query->sql, 'user_id')) {
            $statusChanged = true;
            StoreOrder::query()->whereKey($order->id)->update([
                'status' => 'refunded',
                'refunded_at' => now(),
            ]);
        }
    });

    $request = Request::create('/api/v1/store/orders/refund', 'POST', ['reason' => 'Concurrent status change']);
    $request->setUserResolver(fn () => $user);
    $response = app(StoreController::class)->refundOrder($request, $order->id);

    expect($statusChanged)->toBeTrue()
        ->and($response->getStatusCode())->toBe(409)
        ->and($product->fresh()->stock)->toBe(0);
});
