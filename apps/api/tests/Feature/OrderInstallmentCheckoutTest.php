<?php

use App\Actions\Orders\CreateOrder;
use App\Exceptions\DomainValidationException;
use App\Models\CheckoutVoucher;
use App\Models\ComponentDefinition;
use App\Models\Program;
use App\Models\ProgramBatch;
use App\Models\ProgramBatchInstallmentOverride;
use App\Models\ProgramComponent;
use App\Models\ProgramInstallment;
use App\Models\User;
use Database\Seeders\ComponentDefinitionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('prices installment checkout from the program plan and snapshots the selection', function (): void {
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'Pembayaran awal',
        'amount' => '30000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);
    ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 2,
        'title' => 'Pelunasan',
        'amount' => '0.00',
        'amount_mode' => 'percentage',
        'amount_percentage' => '70.0000',
        'due_days_offset' => 7,
        'row_status' => 1,
    ]);

    $order = app(CreateOrder::class)->handle([
        'programs' => [[
            'id' => $program->id,
            'quantity' => 1,
            'payment_mode' => 'installment',
            'unit_price' => '1.00',
        ]],
        'payment_provider' => 'cash_at_counter',
    ], User::factory()->create());

    expect($order->total)->toBe('30000.00')
        ->and($order->items->first()->snapshot['payment_mode'])->toBe('installment')
        ->and($order->items->first()->snapshot['installment_terms'])->toHaveCount(2);
});

it('uses batch overrides and the batch price when pricing installment terms', function (): void {
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    $term = ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'Pembayaran awal',
        'amount' => '30000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);
    ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 2,
        'title' => 'Pelunasan',
        'amount' => '0.00',
        'amount_mode' => 'percentage',
        'amount_percentage' => '70.0000',
        'due_days_offset' => 7,
        'row_status' => 1,
    ]);
    $batch = ProgramBatch::factory()->for($program)->create(['price_override' => '120000.00']);
    ProgramBatchInstallmentOverride::query()->create([
        'program_batch_id' => $batch->id,
        'program_installment_id' => $term->id,
        'amount_mode' => 'fixed',
        'amount' => '25000.00',
    ]);

    $order = app(CreateOrder::class)->handle([
        'programs' => [[
            'id' => $program->id,
            'batch_id' => $batch->id,
            'payment_mode' => 'installment',
        ]],
        'payment_provider' => 'cash_at_counter',
    ], User::factory()->create());

    expect($order->total)->toBe('25000.00')
        ->and($order->items->first()->snapshot['installment_total'])->toBe('109000.00');
});

it('rejects installment checkout when a component unlocks past the final configured term', function (): void {
    $this->seed(ComponentDefinitionSeeder::class);
    $program = Program::factory()->published()->create(['base_price' => '100.00']);
    $definition = ComponentDefinition::query()->where('code', 'material')->firstOrFail();
    ProgramComponent::query()->create([
        'program_id' => $program->id,
        'component_definition_id' => $definition->id,
        'is_enabled' => true,
        'configuration' => ['installment_term' => 2],
    ]);
    ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'Termin 1',
        'amount' => '100.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);

    expect(fn () => app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id, 'payment_mode' => 'installment']],
        'payment_provider' => 'cash_at_counter',
    ], User::factory()->create()))->toThrow(DomainValidationException::class);
});

it('applies a Program voucher only to the initial installment and reserves its quota', function (): void {
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'Pembayaran awal',
        'amount' => '30000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);
    ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 2,
        'title' => 'Pelunasan',
        'amount' => '0.00',
        'amount_mode' => 'percentage',
        'amount_percentage' => '70.0000',
        'due_days_offset' => 7,
        'row_status' => 1,
    ]);
    $voucher = CheckoutVoucher::query()->create([
        'code' => 'FIRST10',
        'scope' => 'program',
        'discount_type' => 'percent',
        'discount_value' => '10.00',
        'minimum_subtotal' => '0.00',
        'usage_limit' => 1,
        'used_count' => 0,
        'is_active' => true,
    ]);

    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id, 'payment_mode' => 'installment']],
        'payment_provider' => 'cash_at_counter',
        'promo_code' => $voucher->code,
    ], User::factory()->create());

    expect($order->total)->toBe('27000.00')
        ->and($order->items->first()->snapshot['installment_terms'][0]['amount_due'])->toBe('27000.00')
        ->and($order->items->first()->snapshot['installment_terms'][1]['amount_due'])->toBe('70000.00')
        ->and($voucher->fresh()->reserved_count)->toBe(1)
        ->and($voucher->fresh()->used_count)->toBe(0);
});
