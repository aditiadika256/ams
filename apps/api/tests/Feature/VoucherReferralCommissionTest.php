<?php

use App\Actions\Access\ConfirmPaidOrder;
use App\Actions\Orders\CreateOrder;
use App\Models\CheckoutVoucher;
use App\Models\CheckoutVoucherRedemption;
use App\Models\EnrollmentInstallmentTracker;
use App\Models\Mentor;
use App\Models\Order;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramInstallment;
use App\Models\ProgramReferralCommission;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(LazilyRefreshDatabase::class);

it('applies a Program voucher to server-priced checkout and reserves its quota', function (): void {
    $user = User::factory()->create();
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'PROGRAM10',
        'scope' => 'program',
        'discount_type' => 'percent',
        'discount_value' => '10.00',
        'minimum_subtotal' => '0.00',
        'usage_limit' => 1,
        'used_count' => 0,
        'is_active' => true,
    ]);
    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/orders', [
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'cash_at_counter',
        'promo_code' => $voucher->code,
    ])->assertCreated();

    $order = Order::query()->findOrFail($response->json('data.id'));

    expect($order->total)->toBe('90000.00')
        ->and($voucher->fresh()->reserved_count)->toBe(1)
        ->and($voucher->fresh()->used_count)->toBe(0);
});

it('releases a Program voucher reservation when the pending order is cancelled', function (): void {
    $user = User::factory()->create();
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'CANCEL10',
        'scope' => 'program',
        'discount_type' => 'fixed',
        'discount_value' => '1000.00',
        'minimum_subtotal' => '0.00',
        'usage_limit' => 1,
        'used_count' => 0,
        'is_active' => true,
    ]);
    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'cash_at_counter',
        'promo_code' => $voucher->code,
    ], $user);
    Sanctum::actingAs($user);

    $this->postJson("/api/v1/orders/{$order->id}/cancel")->assertSuccessful();

    expect($voucher->fresh()->reserved_count)->toBe(0)
        ->and($voucher->fresh()->used_count)->toBe(0)
        ->and($voucher->redemptions()->sole()->status)->toBe('released');
});

it('consumes a Program voucher reservation only after payment is confirmed', function (): void {
    $user = User::factory()->create();
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'PAID10',
        'scope' => 'program',
        'discount_type' => 'fixed',
        'discount_value' => '1000.00',
        'minimum_subtotal' => '0.00',
        'usage_limit' => 1,
        'used_count' => 0,
        'is_active' => true,
    ]);
    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'cash_at_counter',
        'promo_code' => $voucher->code,
    ], $user);

    app(ConfirmPaidOrder::class)->handle($order, $order->total);

    expect($voucher->fresh()->reserved_count)->toBe(0)
        ->and($voucher->fresh()->used_count)->toBe(1)
        ->and($voucher->redemptions()->sole()->status)->toBe('consumed');
});

it('records a pending Mentor commission from the net amount actually paid', function (): void {
    $user = User::factory()->create();
    $mentorUser = User::factory()->create(['status' => 'active']);
    $mentor = Mentor::query()->create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'MENTOR10',
        'scope' => 'program',
        'discount_type' => 'fixed',
        'discount_value' => '10000.00',
        'minimum_subtotal' => '0.00',
        'usage_limit' => 1,
        'used_count' => 0,
        'is_active' => true,
        'referral_mentor_id' => $mentor->id,
        'commission_rate' => '10.00',
    ]);
    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'cash_at_counter',
        'promo_code' => $voucher->code,
    ], $user);

    app(ConfirmPaidOrder::class)->handle($order, $order->total);

    $commission = ProgramReferralCommission::query()->sole();
    expect($commission->mentor_id)->toBe($mentor->id)
        ->and($commission->received_amount)->toBe('90000.00')
        ->and($commission->commission_amount)->toBe('9000.00')
        ->and($commission->status)->toBe('pending');
});

it('records separate referral commissions for each installment actually paid', function (): void {
    $user = User::factory()->create();
    $mentorUser = User::factory()->create(['status' => 'active']);
    $mentor = Mentor::query()->create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'DP',
        'amount' => '30000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);
    ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 2,
        'title' => 'Pelunasan',
        'amount' => '70000.00',
        'due_days_offset' => 7,
        'row_status' => 1,
    ]);
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'INSTALLMENTREF',
        'scope' => 'program',
        'discount_type' => 'fixed',
        'discount_value' => '10000.00',
        'minimum_subtotal' => '0.00',
        'used_count' => 0,
        'is_active' => true,
        'referral_mentor_id' => $mentor->id,
        'commission_rate' => '10.00',
    ]);
    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id, 'payment_mode' => 'installment']],
        'payment_provider' => 'cash_at_counter',
        'promo_code' => $voucher->code,
    ], $user);

    app(ConfirmPaidOrder::class)->handle($order, $order->total);

    $access = ProgramAccess::query()->where('user_id', $user->id)->sole();
    $secondTracker = EnrollmentInstallmentTracker::query()
        ->where('program_access_id', $access->id)
        ->where('term_number_snapshot', 2)
        ->sole();
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('superadmin', 'web'));
    $admin->givePermissionTo(Permission::findOrCreate('installment.manage', 'web'));
    Sanctum::actingAs($admin);

    $this->postJson("/api/v1/admin/enrollments/installments/{$secondTracker->id}/mark-paid")
        ->assertSuccessful();

    $commissions = ProgramReferralCommission::query()->orderBy('payment_key')->get();
    expect($commissions)->toHaveCount(2)
        ->and($commissions->pluck('received_amount')->sort()->values()->all())->toBe(['20000.00', '70000.00'])
        ->and($commissions->pluck('commission_amount')->sort()->values()->all())->toBe(['2000.00', '7000.00']);
});

it('credits a Mentor wallet exactly once after Finance approves a commission', function (): void {
    $mentorUser = User::factory()->create(['status' => 'active']);
    $mentor = Mentor::query()->create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'REVIEW10',
        'scope' => 'program',
        'discount_type' => 'fixed',
        'discount_value' => '1000.00',
        'minimum_subtotal' => '0.00',
        'used_count' => 0,
        'is_active' => true,
        'referral_mentor_id' => $mentor->id,
        'commission_rate' => '10.00',
    ]);
    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id]],
        'payment_provider' => 'cash_at_counter',
        'promo_code' => $voucher->code,
    ], User::factory()->create());
    app(ConfirmPaidOrder::class)->handle($order, $order->total);
    $commission = ProgramReferralCommission::query()->sole();
    $admin = User::factory()->create();
    $admin->givePermissionTo(Permission::findOrCreate('finance-voucher.manage', 'web'));
    Sanctum::actingAs($admin);

    $path = "/api/v1/finance/vouchers/commissions/{$commission->id}/approve";
    $this->postJson($path, ['reason' => str_repeat('x', 501)])->assertUnprocessable();
    $this->postJson($path)->assertSuccessful();
    $this->postJson($path)->assertStatus(409);

    expect($commission->fresh()->status)->toBe('approved')
        ->and(Wallet::query()->where('user_id', $mentorUser->id)->where('type', 'mentor')->sole()->balance)
        ->toBe('9900.00')
        ->and(WalletTransaction::query()->where('reference_type', ProgramReferralCommission::class)
            ->where('reference_id', (string) $commission->id)->count())
        ->toBe(1);
});

it('allows authorized Finance users to create vouchers only for active referral Mentors', function (): void {
    $activeMentorUser = User::factory()->create(['status' => 'active']);
    $activeMentor = Mentor::query()->create([
        'user_id' => $activeMentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $inactiveMentorUser = User::factory()->create(['status' => 'active']);
    $inactiveMentor = Mentor::query()->create([
        'user_id' => $inactiveMentorUser->id,
        'specialization' => 'Fisika',
        'is_active' => false,
    ]);
    $financeUser = User::factory()->create();
    $financeUser->givePermissionTo(Permission::findOrCreate('finance-voucher.manage', 'web'));
    Sanctum::actingAs($financeUser);
    $readOnlyFinance = User::factory()->create();
    $readOnlyFinance->givePermissionTo(Permission::findOrCreate('finance-voucher.view', 'web'));
    Sanctum::actingAs($readOnlyFinance);
    $this->getJson('/api/v1/finance/vouchers')->assertSuccessful();
    $this->postJson('/api/v1/finance/vouchers', [])->assertForbidden();
    Sanctum::actingAs($financeUser);
    $payload = [
        'code' => ' mentor10 ',
        'scope' => 'program',
        'discount_type' => 'fixed',
        'discount_value' => '0.00',
        'minimum_subtotal' => '0.00',
        'referral_mentor_id' => $activeMentor->id,
        'commission_rate' => '10.00',
    ];

    $this->postJson('/api/v1/finance/vouchers', $payload)
        ->assertCreated()
        ->assertJsonPath('data.code', 'MENTOR10');

    $this->postJson('/api/v1/finance/vouchers', [
        ...$payload,
        'code' => 'INACTIVE10',
        'referral_mentor_id' => $inactiveMentor->id,
    ])->assertUnprocessable();
});

it('records a Finance rejection without crediting the Mentor wallet', function (): void {
    $mentorUser = User::factory()->create(['status' => 'active']);
    $mentor = Mentor::query()->create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'REJECT10',
        'scope' => 'program',
        'discount_type' => 'fixed',
        'discount_value' => '1000.00',
        'minimum_subtotal' => '0.00',
        'used_count' => 1,
        'is_active' => true,
        'referral_mentor_id' => $mentor->id,
        'commission_rate' => '10.00',
    ]);
    $redemption = CheckoutVoucherRedemption::query()->create([
        'checkout_voucher_id' => $voucher->id,
        'referral_mentor_id' => $mentor->id,
        'code_snapshot' => $voucher->code,
        'status' => 'consumed',
        'commission_rate' => '10.00',
    ]);
    $commission = ProgramReferralCommission::query()->create([
        'voucher_redemption_id' => $redemption->id,
        'mentor_id' => $mentor->id,
        'payment_key' => 'order:rejected-test',
        'payment_type' => 'order',
        'payment_reference' => 'rejected-test',
        'received_amount' => '10000.00',
        'commission_rate' => '10.00',
        'commission_amount' => '1000.00',
        'status' => 'pending',
    ]);
    $financeUser = User::factory()->create();
    $financeUser->givePermissionTo(Permission::findOrCreate('finance-voucher.manage', 'web'));
    Sanctum::actingAs($financeUser);

    $this->postJson("/api/v1/finance/vouchers/commissions/{$commission->id}/reject", [
        'reason' => 'Pembayaran perlu diperiksa ulang.',
    ])->assertSuccessful();

    expect($commission->fresh()->status)->toBe('rejected')
        ->and($commission->fresh()->review_note)->toBe('Pembayaran perlu diperiksa ulang.')
        ->and(Wallet::query()->where('user_id', $mentorUser->id)->count())->toBe(0);
});
