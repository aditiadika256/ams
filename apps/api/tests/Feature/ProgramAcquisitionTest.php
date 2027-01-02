<?php

use App\Actions\Orders\CreateOrder;
use App\Domain\Sales\OrderController;
use App\Enums\AccessStatus;
use App\Enums\BatchStatus;
use App\Enums\CodeType;
use App\Enums\ProgramStatus;
use App\Models\AccessCode;
use App\Models\Branch;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\PaymentAttempt;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    config()->set('services.payment.webhook_secret', 'test-server-key');

    $this->authenticate = function (array $permissions = []): User {
        $user = User::factory()->create();

        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findByName($permission, 'web'));
        }

        Sanctum::actingAs($user);

        return $user;
    };

    $this->paymentPayload = function (Order $order, string $status = 'settlement'): array {
        $statusCode = '200';
        $grossAmount = $order->total;

        return [
            'order_id' => $order->payment_reference,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'transaction_status' => $status,
            'fraud_status' => 'accept',
            'signature_key' => hash(
                'sha512',
                $order->payment_reference.$statusCode.$grossAmount.'test-server-key',
            ),
        ];
    };
});

it('reads program and batch pricing inside the order transaction', function (): void {
    $user = User::factory()->create();
    $program = Program::factory()->published()->create(['base_price' => '150000.00']);
    $batch = ProgramBatch::factory()->for($program)->create([
        'status' => BatchStatus::Open,
        'price_override' => '125000.00',
    ]);
    $initialTransactionLevel = DB::transactionLevel();
    $readTransactionLevels = [];

    DB::listen(function ($query) use (&$readTransactionLevels): void {
        if (! str_starts_with(strtolower(ltrim($query->sql)), 'select')) {
            return;
        }

        if (str_contains($query->sql, 'programs') && str_contains($query->sql, 'archived_at')) {
            $readTransactionLevels['programs'] = DB::transactionLevel();
        }
        if (
            str_contains($query->sql, 'program_batches')
            && str_contains($query->sql, 'status')
        ) {
            $readTransactionLevels['batches'] = DB::transactionLevel();
        }
    });

    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id, 'batch_id' => $batch->id, 'quantity' => 1]],
        'payment_provider' => 'cash_at_counter',
    ], $user);

    expect(array_keys($readTransactionLevels))->toContain('programs', 'batches')
        ->and($readTransactionLevels['programs'])->toBeGreaterThan($initialTransactionLevel)
        ->and($readTransactionLevels['batches'])->toBeGreaterThan($initialTransactionLevel)
        ->and($order->total)->toBe('125000.00');
});

it('rejects cancellation when a pending route-bound order was paid before handling', function (): void {
    $user = User::factory()->create();
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'total' => '100000.00',
        'payment_reference' => 'PAYMENT-CANCEL-RACE',
    ]);
    Order::query()->whereKey($order->id)->update(['status' => 'paid']);

    $request = Request::create("/api/v1/orders/{$order->id}/cancel", 'POST');
    $request->setUserResolver(fn () => $user);
    $response = app(OrderController::class)->cancel($request, $order);

    expect($response->getStatusCode())->toBe(409)
        ->and($order->fresh()->status)->toBe('paid');
});

it('cancels pending provider attempts when a Program order is cancelled', function (): void {
    $user = ($this->authenticate)();
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'total' => '100000.00',
        'payment_provider' => 'midtrans',
        'payment_reference' => 'PAYMENT-CANCEL-PENDING',
    ]);
    $attempt = $order->paymentAttempts()->create([
        'provider' => 'midtrans',
        'amount' => '100000.00',
        'local_reference' => 'PAYMENT-CANCEL-PENDING',
    ]);

    $this->postJson("/api/v1/orders/{$order->id}/cancel")->assertSuccessful();
    config()->set('services.midtrans.server_key', 'test-server-key');
    app(\App\Domain\Sales\Payments\PaymentAttemptService::class)->handleNotification(
        'midtrans',
        ($this->paymentPayload)($order, 'expire'),
    );

    expect($order->fresh()->status)->toBe('cancelled')
        ->and($attempt->fresh()->status)->toBe('cancelled');
});

it('rejects a refund when a paid route-bound order was already refunded', function (): void {
    $user = User::factory()->create();
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'paid',
        'total' => '100000.00',
        'payment_reference' => 'PAYMENT-REFUND-RACE',
    ]);
    Order::query()->whereKey($order->id)->update([
        'status' => 'refunded',
        'meta' => json_encode([
            'refunded_at' => now()->toIso8601String(),
            'refund_reason' => 'Refund pertama',
        ]),
    ]);

    $request = Request::create("/api/v1/orders/{$order->id}/refund", 'POST', [
        'reason' => 'Refund duplikat',
    ]);
    $request->setUserResolver(fn () => $user);
    $response = app(OrderController::class)->refund($request, $order);

    expect($response->getStatusCode())->toBe(409)
        ->and($order->fresh()->meta['refund_reason'])->toBe('Refund pertama');
});

it('records a refund request without returning funds or revoking program access', function (): void {
    $user = User::factory()->create();
    $program = Program::factory()->published()->create();
    $access = ProgramAccess::factory()->active()->for($user)->for($program)->create();
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'paid',
        'total' => '100000.00',
        'payment_reference' => 'PAYMENT-REFUND-REQUEST',
    ]);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/orders/{$order->id}/refund", ['reason' => 'Tidak jadi'])
        ->assertOk()
        ->assertJsonPath('data.status', 'refund_requested');

    expect($order->fresh()->meta['refund_requested_at'])->not->toBeNull()
        ->and($order->fresh()->meta['refund_reason'])->toBe('Tidak jadi')
        ->and($order->fresh()->meta)->not->toHaveKey('refunded_at')
        ->and($access->fresh()->status)->toBe(AccessStatus::Active);
    $this->assertDatabaseCount('wallet_transactions', 0);
});

it('creates an order from published programs with immutable program and batch snapshots', function () {
    $user = ($this->authenticate)();
    $account = PaymentAccount::query()->create([
        'bank_name' => 'Bank Nusantara',
        'account_holder' => 'PT Arkanin',
        'account_number' => '1234567890',
        'is_active' => true,
    ]);
    $program = Program::factory()->published()->create([
        'name' => 'Kelas Intensif',
        'slug' => 'kelas-intensif',
        'base_price' => '150000.00',
    ]);
    $batch = ProgramBatch::factory()->for($program)->create([
        'name' => 'Batch September',
        'code' => 'SEP-26',
        'price_override' => '125000.00',
    ]);

    $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id, 'batch_id' => $batch->id, 'quantity' => 1]],
        'payment_provider' => 'manual_transfer',
        'payment_account_id' => $account->id,
        'total' => '1.00',
        'status' => 'paid',
        'payment_account_snapshot' => ['account_number' => 'FORGED'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['total', 'status', 'payment_account_snapshot']);

    $orderId = $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id, 'batch_id' => $batch->id, 'quantity' => 1]],
        'payment_provider' => 'manual_transfer',
        'payment_account_id' => $account->id,
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.total', '125000.00')
        ->json('data.id');

    $this->assertDatabaseHas('orders', [
        'id' => $orderId,
        'user_id' => $user->id,
        'payment_account_id' => $account->id,
    ]);
    expect(Order::query()->findOrFail($orderId)->payment_account_snapshot)
        ->toMatchArray([
            'bank_name' => 'Bank Nusantara',
            'account_holder' => 'PT Arkanin',
            'account_number' => '1234567890',
        ]);
    $this->assertDatabaseHas('order_items', [
        'order_id' => $orderId,
        'program_id' => $program->id,
        'program_batch_id' => $batch->id,
        'program_name' => 'Kelas Intensif',
        'program_slug' => 'kelas-intensif',
        'batch_name' => 'Batch September',
        'batch_code' => 'SEP-26',
        'unit_price' => '125000.00',
        'currency' => 'IDR',
    ]);

    $program->update(['name' => 'Nama Baru']);
    $batch->update(['name' => 'Batch Baru']);
    $this->getJson("/api/v1/orders/{$orderId}")
        ->assertOk()
        ->assertJsonPath('data.items.0.program_name', 'Kelas Intensif')
        ->assertJsonPath('data.items.0.batch_name', 'Batch September');

    Program::factory()->create(['status' => ProgramStatus::Draft]);
    $this->postJson('/api/v1/orders', [
        'programs' => [['id' => Program::query()->latest('id')->value('id')]],
        'payment_provider' => 'cash_at_counter',
    ])->assertUnprocessable()->assertJsonValidationErrors('programs');
});

it('requires an active payment account for manual Program transfers', function () {
    ($this->authenticate)();
    $program = Program::factory()->published()->create();

    $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'manual_transfer',
    ])->assertUnprocessable()->assertJsonValidationErrors('payment_account_id');

    $inactive = PaymentAccount::query()->create([
        'bank_name' => 'Bank Nonaktif',
        'account_holder' => 'PT Arkanin',
        'account_number' => '0000000000',
        'is_active' => false,
    ]);

    $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'manual_transfer',
        'payment_account_id' => $inactive->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('payment_account_id');
});

it('rejects disabled online providers before creating an order or payment attempt', function () {
    ($this->authenticate)();
    $program = Program::factory()->published()->create();

    $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'midtrans',
    ])->assertUnprocessable()->assertJsonValidationErrors('payment_provider');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('payment_attempts', 0);
});

it('creates a pending Midtrans attempt from the server-calculated Program total', function () {
    config()->set([
        'services.midtrans.enabled' => true,
        'services.midtrans.server_key' => 'midtrans-test-key',
        'services.midtrans.environment' => 'sandbox',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/token',
        ]),
    ]);
    ($this->authenticate)();
    $program = Program::factory()->published()->create(['base_price' => '125000.00']);

    $orderId = $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'midtrans',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.total', '125000.00')
        ->assertJsonPath('data.payment_url', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/token')
        ->json('data.id');

    $attempt = PaymentAttempt::query()->sole();
    expect($attempt->payable_id)->toBe($orderId)
        ->and($attempt->provider)->toBe('midtrans')
        ->and($attempt->amount)->toBe('125000.00')
        ->and($attempt->status)->toBe('pending');

    Http::assertSent(fn ($request): bool => $request['transaction_details']['gross_amount'] === 125000);
});

it('marks the Program order and attempt failed when Midtrans cannot create a payment', function () {
    config()->set([
        'services.midtrans.enabled' => true,
        'services.midtrans.server_key' => 'midtrans-test-key',
        'services.midtrans.environment' => 'sandbox',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'error_messages' => ['server key must not leak'],
        ], 503),
    ]);
    ($this->authenticate)();
    $program = Program::factory()->published()->create();

    $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'midtrans',
    ])->assertStatus(502)
        ->assertJsonPath('code', 'PAYMENT_CREATION_FAILED')
        ->assertDontSee('server key must not leak');

    expect(Order::query()->sole()->status)->toBe('failed')
        ->and(PaymentAttempt::query()->sole()->status)->toBe('failed');
});

it('requires Finance authorization to confirm cash at the Program counter and records the cashier', function () {
    $student = ($this->authenticate)();
    $program = Program::factory()->published()->create();
    $orderId = $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'cash_at_counter',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->json('data.id');

    $this->postJson("/api/v1/finance/orders/{$orderId}/confirm")->assertForbidden();

    $cashier = ($this->authenticate)(['finance-order.manage']);
    $this->postJson("/api/v1/finance/orders/{$orderId}/confirm")
        ->assertOk()
        ->assertJsonPath('data.status', 'paid');

    $this->assertDatabaseHas('orders', [
        'id' => $orderId,
        'status' => 'paid',
        'payment_received_by' => $cashier->id,
    ]);
    $this->assertDatabaseCount('program_accesses', 1);
    expect($student->id)->toBe(Order::query()->findOrFail($orderId)->user_id);
});

it('does not let Finance confirm a cancelled cash-at-counter order', function () {
    $student = ($this->authenticate)();
    $program = Program::factory()->published()->create();
    $orderId = $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'cash_at_counter',
    ])->assertCreated()->json('data.id');

    $this->postJson("/api/v1/orders/{$orderId}/cancel", ['reason' => 'Tidak jadi membeli.'])
        ->assertOk();

    ($this->authenticate)(['finance-order.manage']);
    $this->postJson("/api/v1/finance/orders/{$orderId}/confirm")
        ->assertUnprocessable();

    expect(Order::query()->findOrFail($orderId)->status)->toBe('cancelled');
    $this->assertDatabaseCount('program_accesses', 0);
    expect($student->id)->toBe(Order::query()->findOrFail($orderId)->user_id);
});

it('rejects an invalid payment signature without changing order or granting access', function () {
    $program = Program::factory()->published()->create();
    $order = Order::query()->create([
        'user_id' => User::factory()->create()->id,
        'status' => 'pending',
        'total' => '100000.00',
        'payment_reference' => 'PAYMENT-INVALID-SIGNATURE',
    ]);
    $order->items()->create([
        'program_id' => $program->id,
        'program_name' => $program->name,
        'program_slug' => $program->slug,
        'unit_price' => '100000.00',
        'currency' => 'IDR',
        'quantity' => 1,
    ]);
    $payload = ($this->paymentPayload)($order);
    $payload['signature_key'] = 'invalid';

    $this->postJson('/api/v1/payments/webhook', $payload)
        ->assertUnauthorized()
        ->assertJsonPath('code', 'PAYMENT_SIGNATURE_INVALID');

    expect($order->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('program_accesses', 0);
});

it('rejects a signed callback with a mismatched amount and logs only allowlisted fields', function () {
    Log::spy();
    $program = Program::factory()->published()->create();
    $order = Order::query()->create([
        'user_id' => User::factory()->create()->id,
        'status' => 'pending',
        'total' => '100000.00',
        'payment_reference' => 'PAYMENT-AMOUNT-MISMATCH',
    ]);
    $order->items()->create([
        'program_id' => $program->id,
        'program_name' => $program->name,
        'program_slug' => $program->slug,
        'unit_price' => '100000.00',
        'currency' => 'IDR',
        'quantity' => 1,
    ]);
    $payload = ($this->paymentPayload)($order);
    $payload['gross_amount'] = '1.00';
    $payload['signature_key'] = hash(
        'sha512',
        $order->payment_reference.$payload['status_code'].$payload['gross_amount'].'test-server-key',
    );
    $payload['card_number'] = '4111111111111111';

    $this->postJson('/api/v1/payments/webhook', $payload)
        ->assertConflict()
        ->assertJsonPath('code', 'PAYMENT_AMOUNT_MISMATCH');

    expect($order->fresh()->status)->toBe('pending');
    $this->assertDatabaseCount('program_accesses', 0);
    Log::shouldHaveReceived('info')->once()->withArgs(function (string $message, array $context): bool {
        return $message === 'Payment webhook received.'
            && ! array_key_exists('signature_key', $context)
            && ! array_key_exists('card_number', $context);
    });
});

it('confirms a paid order once and grants each item idempotently on webhook retries', function () {
    $program = Program::factory()->published()->create();
    $order = Order::query()->create([
        'user_id' => User::factory()->create()->id,
        'status' => 'pending',
        'total' => '100000.00',
        'currency' => 'IDR',
        'payment_reference' => 'PAYMENT-RETRY-1',
    ]);
    $item = $order->items()->create([
        'program_id' => $program->id,
        'program_name' => $program->name,
        'program_slug' => $program->slug,
        'unit_price' => '100000.00',
        'currency' => 'IDR',
        'quantity' => 1,
    ]);
    $payload = ($this->paymentPayload)($order);

    $this->postJson('/api/v1/payments/webhook', $payload)->assertOk();
    $this->postJson('/api/v1/payments/webhook', $payload)->assertOk();

    expect($order->fresh()->status)->toBe('paid')
        ->and($order->fresh()->paid_at)->not->toBeNull();
    $this->assertDatabaseHas('program_accesses', [
        'user_id' => $order->user_id,
        'program_id' => $program->id,
        'source_type' => 'PAYMENT',
        'source_id' => (string) $order->id,
        'grant_key' => "payment:order:{$order->id}:item:{$item->id}",
    ]);
    $this->assertDatabaseCount('program_accesses', 1);
    $this->assertDatabaseCount('access_events', 1);
});

it('keeps a refund request pending when duplicate settlement or failure webhooks arrive', function (): void {
    $user = User::factory()->create();
    $program = Program::factory()->published()->create();
    $order = Order::query()->create([
        'user_id' => $user->id,
        'status' => 'pending',
        'total' => '100000.00',
        'payment_reference' => 'PAYMENT-REFUND-WEBHOOK-RETRY',
    ]);
    $order->items()->create([
        'program_id' => $program->id,
        'program_name' => $program->name,
        'program_slug' => $program->slug,
        'unit_price' => '100000.00',
        'currency' => 'IDR',
        'quantity' => 1,
    ]);
    $payload = ($this->paymentPayload)($order);

    $this->postJson('/api/v1/payments/webhook', $payload)->assertOk();
    Sanctum::actingAs($user);
    $this->postJson("/api/v1/orders/{$order->id}/refund", ['reason' => 'Tidak jadi'])
        ->assertOk()
        ->assertJsonPath('data.status', 'refund_requested');
    $this->postJson('/api/v1/payments/webhook', $payload)->assertOk();
    $this->postJson('/api/v1/payments/webhook', ($this->paymentPayload)($order, 'deny'))->assertOk();

    expect($order->fresh()->status)->toBe('refund_requested');
    $this->assertDatabaseCount('program_accesses', 1);
    $this->assertDatabaseCount('access_events', 1);
    $this->assertDatabaseCount('point_transactions', 1);
});

it('marks a denied payment failed without creating entitlement', function () {
    $order = Order::query()->create([
        'user_id' => User::factory()->create()->id,
        'status' => 'pending',
        'total' => '50000.00',
        'payment_reference' => 'PAYMENT-DENIED-1',
    ]);

    $this->postJson('/api/v1/payments/webhook', ($this->paymentPayload)($order, 'deny'))
        ->assertOk();

    expect($order->fresh()->status)->toBe('failed');
    $this->assertDatabaseCount('program_accesses', 0);
});

it('enrolls a user into a published free program through the grant service', function () {
    $user = ($this->authenticate)();
    $free = Program::factory()->published()->create(['base_price' => '0.00']);
    $paid = Program::factory()->published()->create(['base_price' => '10000.00']);

    $this->postJson('/api/v1/access/free-enrollments', [
        'program_id' => $free->id,
    ])->assertCreated()
        ->assertJsonPath('data.user_id', $user->id)
        ->assertJsonPath('data.source_type', 'FREE_ENROLLMENT');

    $this->postJson('/api/v1/access/free-enrollments', [
        'program_id' => $free->id,
    ])->assertOk();
    $this->assertDatabaseCount('program_accesses', 1);

    $this->postJson('/api/v1/access/free-enrollments', [
        'program_id' => $paid->id,
    ])->assertUnprocessable()->assertJsonPath('code', 'PROGRAM_NOT_FREE');
});

it('redeems an enrollment code atomically and enforces its final quota', function () {
    $user = ($this->authenticate)();
    $program = Program::factory()->published()->create();
    $plainCode = 'JOIN-ARKANIN-2026';
    $code = AccessCode::query()->create([
        'code_hash' => hash('sha256', $plainCode),
        'code_hint' => '2026',
        'type' => CodeType::EnrollmentCode,
        'program_id' => $program->id,
        'max_redemptions' => 1,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDay(),
        'is_active' => true,
    ]);

    $this->postJson('/api/v1/access/redeem-enrollment-code', [
        'code' => $plainCode,
        'idempotency_key' => 'redeem-user-one',
    ])->assertCreated()->assertJsonPath('data.program_id', $program->id);

    expect($code->fresh()->redemptions_count)->toBe(1);
    $this->assertDatabaseHas('access_code_redemptions', [
        'access_code_id' => $code->id,
        'user_id' => $user->id,
        'idempotency_key' => 'redeem-user-one',
    ]);

    ($this->authenticate)();
    $this->postJson('/api/v1/access/redeem-enrollment-code', [
        'code' => $plainCode,
        'idempotency_key' => 'redeem-user-two',
    ])->assertConflict()->assertJsonPath('code', 'ACCESS_CODE_QUOTA_EXHAUSTED');
    $this->assertDatabaseCount('access_code_redemptions', 1);
});

it('replays an existing code redemption after expiry and rejects new acquisition for a draft program', function () {
    $user = ($this->authenticate)();
    $program = Program::factory()->published()->create();
    $plainCode = 'REPLAY-AFTER-EXPIRY';
    $code = AccessCode::query()->create([
        'code_hash' => hash('sha256', $plainCode),
        'code_hint' => 'PIRY',
        'type' => CodeType::EnrollmentCode,
        'program_id' => $program->id,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addDay(),
        'is_active' => true,
    ]);

    $accessId = $this->postJson('/api/v1/access/redeem-enrollment-code', [
        'code' => $plainCode,
        'idempotency_key' => 'replay-expired-code',
    ])->assertCreated()->json('data.id');

    $code->update(['ends_at' => now()->subMinute(), 'is_active' => false]);
    $this->postJson('/api/v1/access/redeem-enrollment-code', [
        'code' => $plainCode,
        'idempotency_key' => 'replay-expired-code',
    ])->assertOk()->assertJsonPath('data.id', $accessId);

    expect(ProgramAccess::query()->where('user_id', $user->id)->count())->toBe(1);

    $draft = Program::factory()->create();
    $draftCode = 'DRAFT-PROGRAM-CODE';
    AccessCode::query()->create([
        'code_hash' => hash('sha256', $draftCode),
        'code_hint' => 'CODE',
        'type' => CodeType::EnrollmentCode,
        'program_id' => $draft->id,
        'is_active' => true,
    ]);

    $this->postJson('/api/v1/access/redeem-enrollment-code', [
        'code' => $draftCode,
        'idempotency_key' => 'draft-program-code',
    ])->assertUnprocessable()->assertJsonPath('code', 'PROGRAM_NOT_AVAILABLE');
});

it('requires granular permission and reason for admin grant and lifecycle actions', function () {
    $member = User::factory()->create();
    $program = Program::factory()->create();
    $branch = Branch::create(['name' => 'Cabang Enrollment Grant', 'code' => 'CEG', 'is_active' => true]);
    $batch = ProgramBatch::factory()->for($program)->create([
        'branch_id' => $branch->id,
        'starts_at' => now()->subDay(),
        'ends_at' => now()->addMonths(2),
    ]);

    $this->postJson('/api/v1/admin/program-accesses/grant', [])->assertUnauthorized();

    ($this->authenticate)();
    $this->postJson('/api/v1/admin/program-accesses/grant', [
        'user_id' => $member->id,
        'program_id' => $program->id,
        'reason' => 'Grant tanpa permission.',
        'idempotency_key' => 'admin-grant-no-permission',
    ])->assertForbidden();

    $grantOperator = ($this->authenticate)(['program-access.grant']);
    $grantOperator->update(['branch_id' => $branch->id]);
    $accessId = $this->postJson('/api/v1/admin/program-accesses/grant', [
        'user_id' => $member->id,
        'program_id' => $program->id,
        'program_batch_id' => $batch->id,
        'reason' => 'Memberikan akses dari admin.',
        'idempotency_key' => 'admin-grant-member-one',
    ])->assertCreated()->json('data.id');

    $suspendOperator = ($this->authenticate)(['program-access.suspend']);
    $suspendOperator->update(['branch_id' => $branch->id]);
    $this->postJson("/api/v1/admin/program-accesses/{$accessId}/suspend", [
        'reason' => 'Menangguhkan akses sementara.',
    ])->assertOk()->assertJsonPath('data.status', 'SUSPENDED');

    $this->assertDatabaseHas('access_events', [
        'program_access_id' => $accessId,
        'action' => 'access.suspended',
        'reason' => 'Menangguhkan akses sementara.',
    ]);
    expect(ProgramAccess::query()->findOrFail($accessId)->status)->toBe(AccessStatus::Suspended);
});
