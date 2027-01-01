<?php

use App\Domain\Gamification\PointService;
use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('expires earned points 180 days after earning them', function (): void {
    $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));

    $user = User::factory()->create();
    $wallet = PointWallet::create([
        'user_id' => $user->id,
        'balance' => 0,
        'total_earned' => 0,
        'total_spent' => 0,
    ]);

    $transaction = app(PointService::class)->earn($wallet, 40, 'test');

    expect($transaction->expires_at)->not->toBeNull()
        ->and($transaction->created_at->diffInDays($transaction->expires_at))->toBe(180.0);
});

it('does not award the same keyed point source twice', function (): void {
    $user = User::factory()->create();
    $wallet = app(PointService::class)->getOrCreateWallet($user);
    $service = app(PointService::class);

    $first = $service->earn($wallet, 20, 'mission_claim', 'mission-1');
    $retry = $service->earn($wallet, 20, 'mission_claim', 'mission-1');
    $service->earn($wallet, 5, 'manual_award');
    $service->earn($wallet, 5, 'manual_award');

    expect($retry->id)->toBe($first->id)
        ->and($wallet->refresh()->balance)->toBe(30)
        ->and(PointTransaction::query()
            ->where('point_wallet_id', $wallet->id)
            ->where('type', 'earn')
            ->count())->toBe(3);
});

it('spends points FIFO and expires only the unspent portion of an expired earn', function (): void {
    $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));

    $user = User::factory()->create();
    $wallet = PointWallet::create([
        'user_id' => $user->id,
        'balance' => 0,
        'total_earned' => 0,
        'total_spent' => 0,
    ]);
    $service = app(PointService::class);
    $oldEarn = $service->earn($wallet, 10, 'test');

    $this->travelTo(Carbon::parse('2026-01-31 10:00:00'));
    $service->earn($wallet, 10, 'test');
    $spend = $service->spend($wallet, 6, 'store_purchase', '501');

    $this->travelTo($oldEarn->expires_at);
    $service->expireDuePointsForWallet($wallet);
    $service->expireDuePointsForWallet($wallet);
    $service->spend($wallet, 1, 'store_purchase', '502');

    expect(DB::table('point_transaction_allocations')
        ->where('transaction_id', $spend->id)
        ->where('earned_transaction_id', $oldEarn->id)
        ->value('amount'))->toBe(6)
        ->and(DB::table('point_transactions')
            ->where('type', 'expire')
            ->where('source_id', (string) $oldEarn->id)
            ->count())->toBe(1)
        ->and(DB::table('point_transactions')
            ->where('type', 'expire')
            ->where('source_id', (string) $oldEarn->id)
            ->value('amount'))->toBe(4)
        ->and($wallet->refresh()->balance)->toBe(9);
});

it('refunds each consumed earn with its original expiry and prevents duplicate refunds', function (): void {
    $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));

    $user = User::factory()->create();
    $wallet = PointWallet::create([
        'user_id' => $user->id,
        'balance' => 0,
        'total_earned' => 0,
        'total_spent' => 0,
    ]);
    $service = app(PointService::class);
    $firstEarn = $service->earn($wallet, 30, 'test');

    $this->travelTo(Carbon::parse('2026-02-10 10:00:00'));
    $secondEarn = $service->earn($wallet, 20, 'test');
    $service->spend($wallet, 40, 'store_purchase', '501');

    $service->refundStorePurchase($wallet, 501, 40, 'Refund order 501');
    $service->refundStorePurchase($wallet, 501, 40, 'Refund order 501');

    $refunds = DB::table('point_transactions')
        ->where('type', 'earn')
        ->where('source_type', 'store_refund')
        ->where('source_id', '501')
        ->orderBy('amount')
        ->get();

    expect($refunds)->toHaveCount(2)
        ->and($refunds->pluck('amount')->all())->toBe([10, 30])
        ->and($refunds->firstWhere('amount', 30)->expires_at)->toBe($firstEarn->expires_at->toDateTimeString())
        ->and($refunds->firstWhere('amount', 10)->expires_at)->toBe($secondEarn->expires_at->toDateTimeString())
        ->and($wallet->refresh()->balance)->toBe(50);
});

it('links a store purchase spend to its order and restores its points on cancellation', function (): void {
    $this->seed(RolesSeeder::class);
    $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));

    $student = User::factory()->create();
    $student->assignRole('student');
    $wallet = app(PointService::class)->getOrCreateWallet($student);
    $earned = app(PointService::class)->earn($wallet, 100, 'test');
    $product = StoreProduct::create([
        'name' => 'Paket Modul',
        'slug' => 'paket-modul-point-test',
        'price_points' => 40,
        'stock' => 5,
        'is_active' => true,
    ]);

    Sanctum::actingAs($student);
    $orderResponse = $this->postJson('/api/v1/store/orders', [
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
        'payment_method' => 'points',
        'payment_provider' => null,
        'shipping_method' => 'pickup_branch',
        'shipping_name' => 'Budi Santoso',
        'shipping_phone' => '08123456789',
        'shipping_address' => 'Jl. Merdeka 1',
    ])->assertCreated();
    $orderId = $orderResponse->json('data.id');

    expect(DB::table('point_transactions')
        ->where('type', 'spend')
        ->where('source_type', 'store_purchase')
        ->where('source_id', (string) $orderId)
        ->exists())->toBeTrue();

    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->patchJson("/api/v1/admin/store/orders/{$orderId}/status", ['status' => 'cancelled'])
        ->assertSuccessful();

    $refund = DB::table('point_transactions')
        ->where('type', 'earn')
        ->where('source_type', 'store_refund')
        ->where('source_id', (string) $orderId)
        ->first();

    expect($refund)->not->toBeNull()
        ->and($refund->expires_at)->toBe($earned->expires_at->toDateTimeString())
        ->and($wallet->refresh()->balance)->toBe(100);
});

it('expires due point lots through the scheduled command', function (): void {
    $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));

    $user = User::factory()->create();
    $wallet = app(PointService::class)->getOrCreateWallet($user);
    app(PointService::class)->earn($wallet, 25, 'test');
    $this->travelTo(Carbon::parse('2026-07-01 10:00:00'));

    Artisan::call('points:expire');

    expect($wallet->refresh()->balance)->toBe(0)
        ->and(DB::table('point_transactions')->where('type', 'expire')->count())->toBe(1);
});

it('shows an up-to-date point balance when an earned lot has expired', function (): void {
    $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));

    $user = User::factory()->create();
    $wallet = app(PointService::class)->getOrCreateWallet($user);
    app(PointService::class)->earn($wallet, 25, 'test');
    $this->travelTo(Carbon::parse('2026-07-01 10:00:00'));

    Sanctum::actingAs($user);
    $this->getJson('/api/v1/points/me')
        ->assertSuccessful()
        ->assertJsonPath('data.balance', 0);
});

it('reconstructs FIFO allocations for historical spends before tracking new lots', function (): void {
    $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));

    $user = User::factory()->create();
    $wallet = PointWallet::create([
        'user_id' => $user->id,
        'balance' => 0,
        'total_earned' => 100,
        'total_spent' => 100,
    ]);
    $legacyEarn = PointTransaction::create([
        'point_wallet_id' => $wallet->id,
        'type' => 'earn',
        'amount' => 100,
        'balance_after' => 100,
        'source_type' => 'legacy',
        'description' => 'Legacy earn',
    ]);
    $legacySpend = PointTransaction::create([
        'point_wallet_id' => $wallet->id,
        'type' => 'spend',
        'amount' => 100,
        'balance_after' => 0,
        'source_type' => 'legacy',
        'description' => 'Legacy spend',
    ]);
    $service = app(PointService::class);
    $earned = $service->earn($wallet, 10, 'test');
    $spend = $service->spend($wallet, 10, 'store_purchase', '501');

    $this->travelTo($earned->expires_at);
    $service->expireDuePointsForWallet($wallet);

    expect(DB::table('point_transaction_allocations')
        ->where('transaction_id', $legacySpend->id)
        ->where('earned_transaction_id', $legacyEarn->id)
        ->value('amount'))->toBe(100)
        ->and(DB::table('point_transaction_allocations')
            ->where('transaction_id', $spend->id)
            ->where('earned_transaction_id', $earned->id)
            ->value('amount'))->toBe(10)
        ->and(DB::table('point_transactions')->where('type', 'expire')->count())->toBe(0)
        ->and($wallet->refresh()->balance)->toBe(0);
});

it('does not refund points for a cash-only store order cancellation', function (): void {
    $this->seed(RolesSeeder::class);
    $user = User::factory()->create();
    $product = StoreProduct::create([
        'name' => 'Buku Tunai',
        'slug' => 'buku-tunai-cancel-test',
        'price_points' => 25,
        'price_cash' => 10000,
        'stock' => 4,
        'is_active' => true,
    ]);
    $order = StoreOrder::create([
        'user_id' => $user->id,
        'order_number' => 'STR-CASH-CANCEL-001',
        'status' => 'pending',
        'total_points' => 25,
        'total_cash' => 10000,
        'payment_method' => 'cash',
        'shipping_name' => 'Budi Santoso',
        'shipping_phone' => '08123456789',
        'shipping_address' => 'Jl. Merdeka 1',
    ]);
    $order->items()->create([
        'store_product_id' => $product->id,
        'product_name' => $product->name,
        'quantity' => 1,
        'points_each' => 25,
        'cash_each' => 10000,
    ]);
    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->patchJson("/api/v1/admin/store/orders/{$order->id}/status", ['status' => 'cancelled'])
        ->assertSuccessful();

    expect(PointWallet::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and($product->refresh()->stock)->toBe(5);
});
