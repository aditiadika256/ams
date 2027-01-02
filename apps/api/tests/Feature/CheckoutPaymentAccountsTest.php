<?php

use App\Models\PaymentAccount;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('includes shared transfer accounts in the public checkout configuration', function () {
    $active = PaymentAccount::query()->create([
        'bank_name' => 'Bank Nusantara',
        'account_holder' => 'PT Arkanin',
        'account_number' => '1234567890',
        'is_active' => true,
    ]);
    PaymentAccount::query()->create([
        'bank_name' => 'Bank Nonaktif',
        'account_holder' => 'PT Arkanin',
        'account_number' => '0000000000',
        'is_active' => false,
    ]);

    $this->getJson('/api/v1/checkout/config?scope=store')
        ->assertOk()
        ->assertJsonPath('data.payment_accounts.0.id', $active->id)
        ->assertJsonCount(1, 'data.payment_accounts');

    $this->getJson('/api/v1/checkout/config?scope=program')
        ->assertOk()
        ->assertJsonPath('data.payment_accounts.0.id', $active->id)
        ->assertJsonPath('data.payment_methods.0.code', 'manual_transfer')
        ->assertJsonFragment(['code' => 'cash_at_counter']);
});

it('exposes only enabled online providers and never returns provider credentials', function () {
    config()->set([
        'services.duitku.enabled' => true,
        'services.duitku.merchant_code' => 'merchant-private',
        'services.duitku.api_key' => 'duitku-private',
        'services.duitku.callback_url' => 'https://merchant.example.test/callback',
        'services.duitku.return_url' => 'https://merchant.example.test/return',
        'services.duitku.payment_methods' => ['VC', 'QR'],
        'services.midtrans.enabled' => true,
        'services.midtrans.server_key' => 'midtrans-private',
    ]);

    $this->getJson('/api/v1/checkout/config?scope=program')
        ->assertOk()
        ->assertJsonPath('data.payment_gateway.duitku_enabled', true)
        ->assertJsonPath('data.payment_gateway.midtrans_enabled', true)
        ->assertJsonFragment(['code' => 'VC', 'provider' => 'duitku'])
        ->assertJsonFragment(['code' => 'midtrans', 'provider' => 'midtrans'])
        ->assertDontSee('merchant-private')
        ->assertDontSee('duitku-private')
        ->assertDontSee('midtrans-private');
});

it('forbids users without payment account permission from creating accounts', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/admin/payment-accounts', [
        'bank_name' => 'Bank Nusantara',
        'account_holder' => 'PT Arkanin',
        'account_number' => '1234567890',
    ])->assertForbidden();
});

it('allows a payment manager to create and deactivate an account', function () {
    $manager = User::factory()->create();
    $manager->givePermissionTo(Permission::findByName('payment-accounts.manage', 'web'));
    Sanctum::actingAs($manager);

    $this->postJson('/api/v1/admin/payment-accounts', [
        'bank_name' => 'Bank Nusantara',
        'account_holder' => 'PT Arkanin',
        'account_number' => '1234567890',
    ])->assertSuccessful()
        ->assertJsonPath('data.is_active', true);

    $accountId = PaymentAccount::query()->value('id');
    $this->patchJson("/api/v1/admin/payment-accounts/{$accountId}", [
        'account_holder' => 'PT Arkanin Baru',
        'is_active' => false,
    ])->assertSuccessful()
        ->assertJsonPath('data.account_holder', 'PT Arkanin Baru')
        ->assertJsonPath('data.is_active', false);

    $this->patchJson("/api/v1/admin/payment-accounts/{$accountId}", [
        'is_active' => true,
    ])->assertSuccessful()
        ->assertJsonPath('data.is_active', true);
});
