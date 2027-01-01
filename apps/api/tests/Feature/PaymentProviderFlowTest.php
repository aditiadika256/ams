<?php

use App\Domain\Sales\Payments\DuitkuGateway;
use App\Domain\Sales\Payments\MidtransGateway;
use App\Domain\Sales\Payments\PaymentAttemptService;
use App\Domain\Sales\Payments\PaymentGatewayResult;
use App\Exceptions\PaymentGatewayException;
use App\Models\Order;
use App\Models\Program;
use App\Models\StoreOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Http::preventStrayRequests();
});

function paymentProviderDuitkuPayload(array $attributes, string $apiKey): array
{
    $payload = [
        'merchantCode' => 'D-MERCHANT',
        'amount' => '150000',
        'merchantOrderId' => 'PAYMENT-DUITKU-CALLBACK',
        'reference' => 'DUITKU-REFERENCE-CALLBACK',
        'paymentCode' => 'VA-001',
        'resultCode' => '00',
        'publisherOrderId' => 'PUBLISHER-001',
        ...$attributes,
    ];
    $payload['signature'] = hash_hmac(
        'sha256',
        $payload['merchantCode'].$payload['amount'].$payload['merchantOrderId'].$payload['reference']
            .$payload['paymentCode'].$payload['resultCode'].$payload['publisherOrderId'],
        $apiKey,
    );

    return $payload;
}

function paymentProviderMidtransPayload(array $attributes, string $serverKey): array
{
    $payload = [
        'order_id' => 'PAYMENT-MIDTRANS-CALLBACK',
        'status_code' => '200',
        'gross_amount' => '150000.00',
        'transaction_status' => 'settlement',
        'fraud_status' => 'accept',
        'transaction_id' => 'MIDTRANS-TRANSACTION-001',
        ...$attributes,
    ];
    $payload['signature_key'] = hash(
        'sha512',
        $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$serverKey,
    );

    return $payload;
}

it('creates a signed Duitku v2 inquiry with the persisted amount and local reference', function () {
    config()->set([
        'services.duitku.enabled' => true,
        'services.duitku.merchant_code' => 'D-MERCHANT',
        'services.duitku.api_key' => 'duitku-test-key',
        'services.duitku.environment' => 'sandbox',
        'services.duitku.callback_url' => 'https://merchant.example.test/duitku-callback',
        'services.duitku.return_url' => 'https://merchant.example.test/checkout/return',
    ]);

    $order = Order::query()->create([
        'user_id' => User::factory()->create()->id,
        'status' => 'pending',
        'total' => '150000.00',
    ]);
    $attempt = $order->paymentAttempts()->create([
        'provider' => 'duitku',
        'channel' => 'VC',
        'amount' => '150000.00',
        'local_reference' => 'PAYMENT-DUITKU-001',
        'expires_at' => now()->addHour(),
    ]);
    Http::fake([
        'sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => Http::response([
            'reference' => 'DUITKU-REFERENCE-001',
            'paymentUrl' => 'https://sandbox.duitku.com/topup/payment',
            'statusCode' => '00',
        ], 200),
    ]);

    $result = app(DuitkuGateway::class)->createPayment($attempt, [
        'name' => 'Budi Santoso',
        'email' => 'budi@example.test',
        'phone' => '08123456789',
        'product_details' => 'Program order',
    ]);

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry'
            && $request['paymentAmount'] === 150000
            && $request['merchantOrderId'] === 'PAYMENT-DUITKU-001'
            && $request['paymentMethod'] === 'VC'
            && $request['signatureVersion'] === 2
            && $request['signature'] === hash_hmac(
                'sha256',
                'D-MERCHANTPAYMENT-DUITKU-001150000budi@example.testVC',
                'duitku-test-key',
            );
    });

    expect($result)->toBeInstanceOf(PaymentGatewayResult::class)
        ->and($result->providerReference)->toBe('DUITKU-REFERENCE-001')
        ->and($result->paymentUrl)->toBe('https://sandbox.duitku.com/topup/payment');
});

it('creates a Midtrans Snap transaction using server authentication and the persisted amount', function () {
    config()->set([
        'services.midtrans.enabled' => true,
        'services.midtrans.server_key' => 'midtrans-test-key',
        'services.midtrans.environment' => 'sandbox',
    ]);

    $order = Order::query()->create([
        'user_id' => User::factory()->create()->id,
        'status' => 'pending',
        'total' => '45000.00',
    ]);
    $attempt = $order->paymentAttempts()->create([
        'provider' => 'midtrans',
        'amount' => '45000.00',
        'local_reference' => 'PAYMENT-MIDTRANS-001',
    ]);
    Http::fake([
        'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token',
        ], 201),
    ]);

    $result = app(MidtransGateway::class)->createPayment($attempt, [
        'name' => 'Dewi Putri',
        'email' => 'dewi@example.test',
        'phone' => '08123456789',
    ]);

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            && $request['transaction_details']['order_id'] === 'PAYMENT-MIDTRANS-001'
            && $request['transaction_details']['gross_amount'] === 45000
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('midtrans-test-key:'));
    });

    expect($result)->toBeInstanceOf(PaymentGatewayResult::class)
        ->and($result->paymentUrl)->toBe('https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token')
        ->and(json_encode($result))->not->toContain('midtrans-test-key');
});

it('rejects an invalid Duitku callback signature before changing payment state', function () {
    config()->set([
        'services.duitku.merchant_code' => 'D-MERCHANT',
        'services.duitku.api_key' => 'duitku-callback-key',
    ]);
    $order = Order::query()->create([
        'user_id' => User::factory()->create()->id,
        'status' => 'pending',
        'total' => '150000.00',
    ]);
    $attempt = $order->paymentAttempts()->create([
        'provider' => 'duitku',
        'amount' => '150000.00',
        'local_reference' => 'PAYMENT-DUITKU-CALLBACK',
    ]);
    $payload = paymentProviderDuitkuPayload([], 'wrong-key');

    $this->post('/api/v1/payments/duitku/webhook', $payload)
        ->assertUnauthorized()
        ->assertJsonPath('code', 'PAYMENT_SIGNATURE_INVALID');

    expect($order->fresh()->status)->toBe('pending')
        ->and($attempt->fresh()->status)->toBe('pending');
});

it('settles a Store attempt idempotently without advancing fulfillment', function () {
    config()->set([
        'services.duitku.merchant_code' => 'D-MERCHANT',
        'services.duitku.api_key' => 'duitku-callback-key',
    ]);
    $storeOrder = StoreOrder::query()->create([
        'user_id' => User::factory()->create()->id,
        'order_number' => 'STORE-PAYMENT-CALLBACK-01',
        'status' => 'pending',
        'total_cash' => '150000.00',
        'shipping_name' => 'Budi',
        'shipping_phone' => '08123456789',
        'shipping_address' => 'Alamat',
        'payment_status' => 'pending',
    ]);
    $attempt = $storeOrder->paymentAttempts()->create([
        'provider' => 'duitku',
        'amount' => '150000.00',
        'local_reference' => 'PAYMENT-DUITKU-CALLBACK',
    ]);
    $payload = paymentProviderDuitkuPayload([], 'duitku-callback-key');

    $this->post('/api/v1/payments/duitku/webhook', $payload)->assertOk();
    $this->post('/api/v1/payments/duitku/webhook', $payload)->assertOk();

    expect($attempt->fresh()->status)->toBe('paid')
        ->and($attempt->fresh()->provider_reference)->toBe('DUITKU-REFERENCE-CALLBACK')
        ->and($storeOrder->fresh()->payment_status)->toBe('paid')
        ->and($storeOrder->fresh()->status)->toBe('pending');
});

it('rejects a signed callback when its amount differs from the persisted attempt', function () {
    config()->set([
        'services.duitku.merchant_code' => 'D-MERCHANT',
        'services.duitku.api_key' => 'duitku-callback-key',
    ]);
    $storeOrder = StoreOrder::query()->create([
        'user_id' => User::factory()->create()->id,
        'order_number' => 'STORE-PAYMENT-MISMATCH-01',
        'shipping_name' => 'Budi',
        'shipping_phone' => '08123456789',
        'shipping_address' => 'Alamat',
        'payment_status' => 'pending',
    ]);
    $attempt = $storeOrder->paymentAttempts()->create([
        'provider' => 'duitku',
        'amount' => '150000.00',
        'local_reference' => 'PAYMENT-DUITKU-CALLBACK',
    ]);
    $payload = paymentProviderDuitkuPayload(['amount' => '1'], 'duitku-callback-key');

    $this->post('/api/v1/payments/duitku/webhook', $payload)
        ->assertConflict()
        ->assertJsonPath('code', 'PAYMENT_AMOUNT_MISMATCH');

    expect($attempt->fresh()->status)->toBe('pending')
        ->and($storeOrder->fresh()->payment_status)->toBe('pending');
});

it('grants a Program payment once for a verified Midtrans callback retry', function () {
    config()->set('services.midtrans.server_key', 'midtrans-callback-key');
    $program = Program::factory()->published()->create();
    $order = Order::query()->create([
        'user_id' => User::factory()->create()->id,
        'status' => 'pending',
        'total' => '150000.00',
    ]);
    $order->items()->create([
        'program_id' => $program->id,
        'program_name' => $program->name,
        'program_slug' => $program->slug,
        'unit_price' => '150000.00',
        'currency' => 'IDR',
        'quantity' => 1,
    ]);
    $attempt = $order->paymentAttempts()->create([
        'provider' => 'midtrans',
        'amount' => '150000.00',
        'local_reference' => 'PAYMENT-MIDTRANS-CALLBACK',
    ]);
    $payload = paymentProviderMidtransPayload([
        'order_id' => $attempt->local_reference,
    ], 'midtrans-callback-key');

    $this->postJson('/api/v1/payments/midtrans/webhook', $payload)->assertOk();
    $this->postJson('/api/v1/payments/midtrans/webhook', $payload)->assertOk();

    expect($attempt->fresh()->status)->toBe('paid')
        ->and($order->fresh()->status)->toBe('paid');
    $this->assertDatabaseCount('program_accesses', 1);
});

it('records a Midtrans reversal without advancing Store fulfillment', function () {
    config()->set('services.midtrans.server_key', 'midtrans-callback-key');
    $storeOrder = StoreOrder::query()->create([
        'user_id' => User::factory()->create()->id,
        'order_number' => 'STORE-MIDTRANS-REVERSED-01',
        'status' => 'pending',
        'total_cash' => '150000.00',
        'shipping_name' => 'Dewi',
        'shipping_phone' => '08123456789',
        'shipping_address' => 'Alamat',
        'payment_status' => 'paid',
    ]);
    $attempt = $storeOrder->paymentAttempts()->create([
        'provider' => 'midtrans',
        'amount' => '150000.00',
        'local_reference' => 'PAYMENT-MIDTRANS-REVERSED',
        'status' => 'paid',
    ]);
    $payload = paymentProviderMidtransPayload([
        'order_id' => $attempt->local_reference,
        'transaction_status' => 'deny',
    ], 'midtrans-callback-key');

    $this->postJson('/api/v1/payments/midtrans/webhook', $payload)->assertOk();

    expect($attempt->fresh()->status)->toBe('reversed')
        ->and($storeOrder->fresh()->payment_status)->toBe('reversed')
        ->and($storeOrder->fresh()->status)->toBe('pending');
});

it('does not treat a denied Midtrans transaction as paid', function (string $transactionStatus) {
    $notification = app(MidtransGateway::class)->parseNotification([
        'order_id' => 'PAYMENT-MIDTRANS-FRAUD-001',
        'transaction_status' => $transactionStatus,
        'fraud_status' => 'deny',
        'gross_amount' => '150000.00',
    ]);

    expect($notification->status)->toBe('failed');
})->with(['capture', 'settlement']);

it('marks an attempt failed when the provider rejects creation without exposing its response body', function () {
    config()->set([
        'services.midtrans.enabled' => true,
        'services.midtrans.server_key' => 'midtrans-secret',
        'services.midtrans.environment' => 'sandbox',
    ]);
    $order = Order::query()->create([
        'user_id' => User::factory()->create()->id,
        'status' => 'pending',
        'total' => '45000.00',
    ]);
    $attempt = $order->paymentAttempts()->create([
        'provider' => 'midtrans',
        'amount' => '45000.00',
        'local_reference' => 'PAYMENT-MIDTRANS-FAILURE',
    ]);
    Http::fake([
        'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'error_messages' => ['server key midtrans-secret was rejected'],
        ], 500),
    ]);

    expect(fn () => app(PaymentAttemptService::class)->createProviderPayment($attempt, [
        'name' => 'Dewi Putri',
        'email' => 'dewi@example.test',
    ]))->toThrow(PaymentGatewayException::class);

    expect($attempt->fresh()->status)->toBe('failed');
});
