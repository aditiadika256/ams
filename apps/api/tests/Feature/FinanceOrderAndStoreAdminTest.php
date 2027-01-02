<?php

use App\Actions\Access\ConfirmPaidOrder;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Program;
use App\Models\StoreOrder;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesSeeder::class);

    $this->pusat = Branch::firstOrCreate(
        ['code' => 'PUSAT'],
        ['name' => 'Kantor Pusat', 'is_active' => true]
    );

    $this->admin = User::factory()->create(['branch_id' => $this->pusat->id]);
    $this->admin->assignRole('superadmin');

    $this->student = User::factory()->create(['branch_id' => $this->pusat->id, 'name' => 'Budi Santoso']);
    $this->student->assignRole('student');
});

it('blocks students and allows admin to list, confirm paid, and update status of orders', function () {
    $program = Program::create([
        'name' => 'ProgramSNBT',
        'slug' => 'program-snbt',
        'base_price' => '250000.00',
        'currency' => 'IDR',
        'status' => 'PUBLISHED',
    ]);

    $order = Order::create([
        'branch_id' => $this->pusat->id,
        'user_id' => $this->student->id,
        'status' => 'pending',
        'total' => '250000.00',
        'currency' => 'IDR',
        'payment_provider' => 'manual_transfer',
        'payment_reference' => 'ORD-MANUAL-001',
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'program_id' => $program->id,
        'program_name' => $program->name,
        'program_slug' => $program->slug,
        'unit_price' => '250000.00',
        'currency' => 'IDR',
        'quantity' => 1,
    ]);

    // Student blocked
    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/finance/orders')->assertStatus(403);
    $this->postJson("/api/v1/finance/orders/{$order->id}/confirm")->assertStatus(403);

    // Admin lists with search
    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/finance/orders?search=Budi')
        ->assertStatus(200)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.user.email', $this->student->email);

    // Admin confirms paid & grants access
    $this->postJson("/api/v1/finance/orders/{$order->id}/confirm")
        ->assertStatus(200)
        ->assertJsonPath('data.status', 'paid');

    // Paid order cannot be reverted
    $this->patchJson("/api/v1/finance/orders/{$order->id}/status", ['status' => 'expired'])
        ->assertStatus(422);
});

it('does not overwrite a pending refund request from finance order actions', function (): void {
    $order = Order::create([
        'branch_id' => $this->pusat->id,
        'user_id' => $this->student->id,
        'status' => 'refund_requested',
        'total' => '250000.00',
        'currency' => 'IDR',
        'payment_provider' => 'manual_transfer',
        'payment_reference' => 'ORD-REFUND-REQUEST-001',
    ]);
    Sanctum::actingAs($this->admin);

    $this->postJson("/api/v1/finance/orders/{$order->id}/confirm")->assertUnprocessable();
    $this->patchJson("/api/v1/finance/orders/{$order->id}/status", ['status' => 'expired'])
        ->assertUnprocessable();

    expect($order->fresh()->status)->toBe('refund_requested');
});

it('reports a conflict when finance confirmation races a refund request', function (): void {
    $order = Order::create([
        'branch_id' => $this->pusat->id,
        'user_id' => $this->student->id,
        'status' => 'pending',
        'total' => '250000.00',
        'currency' => 'IDR',
        'payment_reference' => 'ORD-REFUND-CONFIRM-RACE',
    ]);
    $this->mock(ConfirmPaidOrder::class, function ($mock): void {
        $mock->shouldReceive('handle')->once()->andReturnUsing(
            fn (Order $order): Order => $order->forceFill(['status' => 'refund_requested']),
        );
    });
    Sanctum::actingAs($this->admin);

    $this->postJson("/api/v1/finance/orders/{$order->id}/confirm")->assertConflict();
});

it('reports a conflict when finance status update races a refund request', function (): void {
    $order = Order::create([
        'branch_id' => $this->pusat->id,
        'user_id' => $this->student->id,
        'status' => 'pending',
        'total' => '250000.00',
        'currency' => 'IDR',
        'payment_reference' => 'ORD-REFUND-STATUS-RACE',
    ]);
    $this->mock(ConfirmPaidOrder::class, function ($mock): void {
        $mock->shouldReceive('mark')->once()->andReturnUsing(
            fn (Order $order): Order => $order->forceFill(['status' => 'refund_requested']),
        );
    });
    Sanctum::actingAs($this->admin);

    $this->patchJson("/api/v1/finance/orders/{$order->id}/status", ['status' => 'expired'])
        ->assertConflict();
});

it('manages store products and shipment orders with permission enforcement', function () {
    Sanctum::actingAs($this->student);
    $this->getJson('/api/v1/admin/store/products')->assertStatus(403);
    $this->getJson('/api/v1/admin/store/orders')->assertStatus(403);

    Sanctum::actingAs($this->admin);
    $prod = $this->postJson('/api/v1/admin/store/products', [
        'name' => 'Buku Latihan UTBK',
        'price_points' => 500,
        'price_cash' => 85000,
        'stock' => 25,
        'category' => 'book',
        'is_active' => true,
    ]);
    $prod->assertStatus(201);
    $prodId = $prod->json('data.id');

    $this->getJson('/api/v1/admin/store/products?search=Latihan')
        ->assertStatus(200)
        ->assertJsonFragment(['name' => 'Buku Latihan UTBK']);

    $storeOrder = StoreOrder::create([
        'order_number' => 'STR-2026-001',
        'user_id' => $this->student->id,
        'status' => 'pending',
        'total_points' => 0,
        'total_cash' => 85000,
        'payment_status' => 'paid',
        'shipping_name' => 'Budi Santoso',
        'shipping_phone' => '08123456789',
        'shipping_address' => 'Jl. Merdeka 1',
    ]);

    $this->patchJson("/api/v1/admin/store/orders/{$storeOrder->id}/status", [
        'status' => 'shipped',
        'tracking_number' => 'JNE-009911',
    ])->assertStatus(200)
        ->assertJsonPath('data.status', 'shipped')
        ->assertJsonPath('data.tracking_number', 'JNE-009911');

    $this->deleteJson("/api/v1/admin/store/products/{$prodId}")->assertStatus(200);
});

it('supports full CMS pages lifecycle', function () {
    Sanctum::actingAs($this->admin);

    $create = $this->postJson('/api/v1/cms/pages', [
        'title' => 'Tentang Arkanin',
        'content' => '<p>Profil lembaga bimbingan belajar.</p>',
        'status' => 'published',
        'meta_title' => 'Tentang Kami',
    ]);
    $create->assertStatus(201);
    $pageId = $create->json('data.id');

    $this->getJson('/api/v1/cms/pages?search=Arkanin')
        ->assertStatus(200)
        ->assertJsonFragment(['title' => 'Tentang Arkanin']);

    $this->putJson("/api/v1/cms/pages/{$pageId}", [
        'title' => 'Tentang Arkanin Baru',
        'status' => 'draft',
    ])->assertStatus(200);

    $this->deleteJson("/api/v1/cms/pages/{$pageId}")->assertStatus(200);
});
