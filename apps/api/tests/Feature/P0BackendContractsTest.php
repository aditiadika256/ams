<?php

use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\PointWallet;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    $this->user = User::factory()->create();
    $this->user->assignRole('student');
});

it('returns the authenticated mission state and allows one daily check-in', function (): void {
    Sanctum::actingAs($this->user);

    $this->getJson('/api/v1/missions/me')
        ->assertOk()
        ->assertJsonStructure([
            'success',
            'data' => [
                'exp',
                'current_rank',
                'next_rank',
                'rank_progress_pct',
                'study_streak',
                'badges',
                'badges_unlocked_count',
                'badges_total_count',
                'active_mission',
                'missions',
                'claimed_count',
                'claimable_count',
            ],
        ]);

    $first = $this->postJson('/api/v1/missions/streak/check-in');
    $first->assertOk()->assertJsonPath('success', true);

    $second = $this->postJson('/api/v1/missions/streak/check-in');
    $second->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.bonus_exp', 0);
});

it('saves an opaque points pin and never exposes it', function (): void {
    Sanctum::actingAs($this->user);

    $this->postJson('/api/v1/points/pin', ['pin' => '123456'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.has_pin', true)
        ->assertJsonMissing(['pin' => '123456']);

    expect(Hash::check('123456', $this->user->fresh()->pin_hash))->toBeTrue();
});

it('returns only the authenticated wallet transaction detail', function (): void {
    Sanctum::actingAs($this->user);

    $other = User::factory()->create();
    $wallet = Wallet::create([
        'user_id' => $this->user->id,
        'type' => 'student',
        'balance' => '100.00',
        'pending_balance' => '0.00',
    ]);
    $otherWallet = Wallet::create([
        'user_id' => $other->id,
        'type' => 'student',
        'balance' => '50.00',
        'pending_balance' => '0.00',
    ]);

    $own = WalletTransaction::create([
        'wallet_id' => $wallet->id,
        'type' => 'credit',
        'amount' => '100.00',
        'balance_after' => '100.00',
        'reference_type' => 'test',
        'reference_id' => '1',
        'description' => 'Saldo awal',
    ]);
    $foreign = WalletTransaction::create([
        'wallet_id' => $otherWallet->id,
        'type' => 'credit',
        'amount' => '50.00',
        'balance_after' => '50.00',
        'description' => 'Saldo pengguna lain',
    ]);

    $this->getJson("/api/v1/wallet/transactions/{$own->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $own->id);

    $this->getJson("/api/v1/wallet/transactions/{$foreign->id}")
        ->assertNotFound();
});

it('allows a student to cancel a pending store order once and refunds points', function (): void {
    Sanctum::actingAs($this->user);

    $product = StoreProduct::create([
        'name' => 'Buku Test',
        'slug' => 'buku-test',
        'description' => null,
        'image_url' => null,
        'category' => 'book',
        'price_points' => 100,
        'price_cash' => 25000,
        'stock' => 5,
        'is_active' => true,
    ]);

    $order = StoreOrder::create([
        'user_id' => $this->user->id,
        'order_number' => 'STR-TEST-1',
        'status' => 'pending',
        'total_points' => 100,
        'total_cash' => 25000,
        'payment_method' => 'points',
        'shipping_name' => 'Test User',
        'shipping_phone' => '081234567890',
        'shipping_address' => 'Alamat Test',
    ]);

    $first = $this->postJson("/api/v1/store/orders/{$order->id}/cancel", ['reason' => 'Salah pilih']);
    $first->assertOk()->assertJsonPath('data.status', 'cancelled');

    $second = $this->postJson("/api/v1/store/orders/{$order->id}/cancel", ['reason' => 'Salah pilih']);
    $second->assertStatus(409);

    expect($product->fresh()->stock)->toBe(5);
});
