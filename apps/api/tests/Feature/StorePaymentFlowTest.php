<?php

use App\Domain\Gamification\PointService;
use App\Models\CheckoutVoucher;
use App\Models\PaymentAccount;
use App\Models\PaymentAttempt;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    $this->student = User::factory()->create();
    $this->student->assignRole('student');
    Sanctum::actingAs($this->student);
    Http::preventStrayRequests();
});

function storePaymentProduct(array $attributes = []): StoreProduct
{
    static $productSequence = 0;
    $productSequence++;

    return StoreProduct::query()->create([
        'name' => "Store Test Product {$productSequence}",
        'slug' => "store-test-product-{$productSequence}-".uniqid(),
        'price_points' => 40,
        'price_cash' => '10000.00',
        'stock' => 5,
        'is_active' => true,
        ...$attributes,
    ]);
}

function storePaymentPayload(StoreProduct $product, array $overrides = []): array
{
    return [
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
        'payment_method' => 'cash',
        'payment_provider' => 'midtrans',
        'shipping_method' => 'regular',
        'shipping_name' => 'Budi Santoso',
        'shipping_phone' => '08123456789',
        'shipping_address' => 'Jl. Merdeka 1',
        ...$overrides,
    ];
}

function enableStoreMidtrans(): void
{
    config()->set([
        'services.midtrans.enabled' => true,
        'services.midtrans.server_key' => 'store-midtrans-test-key',
        'services.midtrans.environment' => 'sandbox',
    ]);
    Http::fake([
        'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'store-snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/store-snap-token',
        ], 201),
    ]);
}

it('debits product points only and opens a cash attempt for courier shipping', function () {
    enableStoreMidtrans();
    $wallet = app(PointService::class)->getOrCreateWallet($this->student);
    app(PointService::class)->earn($wallet, 100, 'test');
    $product = storePaymentProduct(['price_points' => 40, 'price_cash' => '10000.00']);

    $response = $this->postJson('/api/v1/store/orders', storePaymentPayload($product, [
        'payment_method' => 'points',
    ]))->assertCreated();

    $order = StoreOrder::query()->findOrFail($response->json('data.id'));
    expect($order->total_points)->toBe(40)
        ->and($order->total_cash)->toBe('15000.00')
        ->and($order->payment_status)->toBe('pending')
        ->and($wallet->fresh()->balance)->toBe(60);

    $attempt = PaymentAttempt::query()->sole();
    expect($attempt->amount)->toBe('15000.00')
        ->and($attempt->provider)->toBe('midtrans');
    Http::assertSent(fn ($request): bool => $request['transaction_details']['gross_amount'] === 15000);
});

it('calculates cash products, shipping, and voucher discount from server values only', function () {
    enableStoreMidtrans();
    $product = storePaymentProduct(['price_cash' => '10000.00']);
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'STORE3K',
        'scope' => 'store',
        'discount_type' => 'fixed',
        'discount_value' => '3000.00',
        'minimum_subtotal' => '0.00',
        'usage_limit' => 5,
        'used_count' => 0,
        'is_active' => true,
    ]);

    $response = $this->postJson('/api/v1/store/orders', storePaymentPayload($product, [
        'items' => [[
            'product_id' => $product->id,
            'quantity' => 2,
            'price_cash' => 1,
            'price_points' => 1,
        ]],
        'promo_code' => $voucher->code,
        'total_cash' => 1,
        'total_points' => 99,
        'shipping_cost' => 1,
        'payment_fee' => 1,
    ]))->assertCreated();

    $order = StoreOrder::query()->findOrFail($response->json('data.id'));
    expect($order->total_points)->toBe(0)
        ->and($order->total_cash)->toBe('32000.00')
        ->and($order->subtotal_cash)->toBe('20000.00')
        ->and($order->shipping_cost)->toBe('15000.00')
        ->and($order->discount_cash)->toBe('3000.00')
        ->and($order->items()->sole()->cash_each)->toBe('10000.00')
        ->and($voucher->fresh()->reserved_count)->toBe(1)
        ->and($voucher->fresh()->used_count)->toBe(0);

    $attempt = PaymentAttempt::query()->sole();
    expect($attempt->amount)->toBe('32000.00');
});

it('releases Store voucher quota when a pending order is cancelled', function (): void {
    enableStoreMidtrans();
    $product = storePaymentProduct();
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'STORECANCEL',
        'scope' => 'store',
        'discount_type' => 'fixed',
        'discount_value' => '1000.00',
        'minimum_subtotal' => '0.00',
        'usage_limit' => 1,
        'used_count' => 0,
        'is_active' => true,
    ]);
    $response = $this->postJson('/api/v1/store/orders', storePaymentPayload($product, [
        'promo_code' => $voucher->code,
    ]))->assertCreated();
    $orderId = $response->json('data.id');

    $this->postJson("/api/v1/store/orders/{$orderId}/cancel")
        ->assertSuccessful();

    expect($voucher->fresh()->reserved_count)->toBe(0)
        ->and($voucher->fresh()->used_count)->toBe(0)
        ->and($voucher->redemptions()->sole()->status)->toBe('released');
});

it('marks a points-only pickup order paid without a cash attempt or shipping charge', function () {
    $wallet = app(PointService::class)->getOrCreateWallet($this->student);
    app(PointService::class)->earn($wallet, 100, 'test');
    $product = storePaymentProduct(['price_points' => 40, 'price_cash' => '10000.00']);

    $response = $this->postJson('/api/v1/store/orders', storePaymentPayload($product, [
        'payment_method' => 'points',
        'payment_provider' => null,
        'shipping_method' => 'pickup_branch',
        'shipping_address' => null,
    ]))->assertCreated();

    $order = StoreOrder::query()->findOrFail($response->json('data.id'));

    expect($order->total_points)->toBe(40)
        ->and($order->total_cash)->toBe('0.00')
        ->and($order->shipping_cost)->toBe('0.00')
        ->and($order->payment_status)->toBe('paid')
        ->and($order->payment_method)->toBe('points')
        ->and($order->paymentAttempts)->toBeEmpty();
});

it('includes saved payment instructions and a current gateway URL on order detail', function () {
    enableStoreMidtrans();
    $product = storePaymentProduct();
    $response = $this->postJson('/api/v1/store/orders', storePaymentPayload($product))->assertCreated();
    $orderId = $response->json('data.id');

    $this->getJson("/api/v1/store/orders/{$orderId}")
        ->assertSuccessful()
        ->assertJsonPath('data.payment_status', 'pending')
        ->assertJsonPath('data.payment_url', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/store-snap-token')
        ->assertJsonPath('data.shipping_cost', '15000.00');
});

it('rejects mixed product tender and counter cash for courier shipping', function () {
    $product = storePaymentProduct();
    $wallet = app(PointService::class)->getOrCreateWallet($this->student);
    app(PointService::class)->earn($wallet, 100, 'test');

    $this->postJson('/api/v1/store/orders', storePaymentPayload($product, [
        'payment_method' => 'mixed',
    ]))->assertUnprocessable()->assertJsonValidationErrors('payment_method');

    $this->postJson('/api/v1/store/orders', storePaymentPayload($product, [
        'payment_provider' => 'cash_at_counter',
    ]))->assertUnprocessable()->assertJsonValidationErrors('payment_provider');
});

it('publishes Store payment choices and server-defined pickup and courier shipping', function () {
    PaymentAccount::query()->create([
        'bank_name' => 'Bank Nusantara',
        'account_holder' => 'PT Arkanin',
        'account_number' => '1234567890',
        'is_active' => true,
    ]);
    config()->set([
        'services.midtrans.enabled' => true,
        'services.midtrans.server_key' => 'store-midtrans-test-key',
        'services.duitku.enabled' => true,
        'services.duitku.merchant_code' => 'store-merchant',
        'services.duitku.api_key' => 'store-duitku-key',
        'services.duitku.callback_url' => 'https://merchant.example.test/callback',
        'services.duitku.return_url' => 'https://merchant.example.test/return',
        'services.duitku.payment_methods' => ['VC'],
    ]);

    $this->getJson('/api/v1/checkout/config?scope=store')
        ->assertSuccessful()
        ->assertJsonFragment(['code' => 'manual_transfer', 'provider' => 'manual_transfer'])
        ->assertJsonFragment(['code' => 'cash_at_counter', 'provider' => 'cash_at_counter'])
        ->assertJsonFragment(['code' => 'midtrans', 'provider' => 'midtrans'])
        ->assertJsonFragment(['code' => 'VC', 'provider' => 'duitku'])
        ->assertJsonFragment(['code' => 'pickup_branch', 'cost' => 0]);
});

it('prevents shipment fulfillment until the cash obligation is settled', function () {
    $account = PaymentAccount::query()->create([
        'bank_name' => 'Bank Nusantara',
        'account_holder' => 'PT Arkanin',
        'account_number' => '1234567890',
        'is_active' => true,
    ]);
    $product = storePaymentProduct();
    $response = $this->postJson('/api/v1/store/orders', storePaymentPayload($product, [
        'payment_provider' => 'manual_transfer',
        'payment_account_id' => $account->id,
    ]))->assertCreated();
    $orderId = $response->json('data.id');

    $this->getJson("/api/v1/store/orders/{$orderId}")
        ->assertSuccessful()
        ->assertJsonPath('data.payment_account_snapshot.bank_name', 'Bank Nusantara')
        ->assertJsonPath('data.total_cash', '25000.00');

    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->patchJson("/api/v1/admin/store/orders/{$orderId}/status", ['status' => 'confirmed'])
        ->assertConflict();

    StoreOrder::query()->whereKey($orderId)->update(['payment_status' => 'paid']);
    $this->patchJson("/api/v1/admin/store/orders/{$orderId}/status", ['status' => 'confirmed'])
        ->assertSuccessful()
        ->assertJsonPath('data.status', 'confirmed');
});

it('restores stock and refunds points only once when a points order is cancelled', function () {
    $wallet = app(PointService::class)->getOrCreateWallet($this->student);
    app(PointService::class)->earn($wallet, 100, 'test');
    $product = storePaymentProduct(['price_points' => 40]);
    $response = $this->postJson('/api/v1/store/orders', storePaymentPayload($product, [
        'payment_method' => 'points',
        'payment_provider' => null,
        'shipping_method' => 'pickup_branch',
        'shipping_address' => null,
    ]))->assertCreated();
    $orderId = $response->json('data.id');

    $this->postJson("/api/v1/store/orders/{$orderId}/cancel")->assertSuccessful();
    $this->postJson("/api/v1/store/orders/{$orderId}/cancel")->assertConflict();

    expect($wallet->fresh()->balance)->toBe(100)
        ->and($product->fresh()->stock)->toBe(5)
        ->and(DB::table('point_transactions')
            ->where('type', 'earn')
            ->where('source_type', 'store_refund')
            ->where('source_id', (string) $orderId)
            ->count())->toBe(1);
});
