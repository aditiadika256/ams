<?php

use App\Actions\Access\ConfirmPaidOrder;
use App\Actions\Orders\CreateOrder;
use App\Exceptions\DomainConflictException;
use App\Models\AccessEvent;
use App\Models\EnrollmentInstallmentTracker;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramComponent;
use App\Models\ProgramInstallment;
use App\Models\User;
use App\Support\Access\ComponentAccessGate;
use Database\Seeders\ComponentDefinitionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(LazilyRefreshDatabase::class);

it('provisions immutable tracker snapshots once when installment checkout is confirmed', function (): void {
    $confirmedAt = now()->startOfSecond();
    $this->travelTo($confirmedAt);
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    $first = ProgramInstallment::query()->create([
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
    $user = User::factory()->create();
    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id, 'payment_mode' => 'installment']],
        'payment_provider' => 'cash_at_counter',
    ], $user);

    app(ConfirmPaidOrder::class)->handle($order, $order->total);
    $access = ProgramAccess::query()->where('user_id', $user->id)->firstOrFail();
    $trackers = $access->installmentTrackers()->orderBy('term_number_snapshot')->get();

    expect($trackers)->toHaveCount(2)
        ->and($trackers[0]->status)->toBe('paid')
        ->and($trackers[0]->amount_due)->toBe('30000.00')
        ->and($trackers[0]->amount_paid)->toBe('30000.00')
        ->and($trackers[1]->status)->toBe('pending')
        ->and($trackers[1]->amount_due)->toBe('70000.00')
        ->and($trackers[1]->due_date->toDateString())->toBe($confirmedAt->copy()->addDays(7)->toDateString());

    $first->update(['amount' => '50000.00', 'title' => 'Ubah setelah enrollment']);
    $this->travelTo($confirmedAt->copy()->addDay());
    app(ConfirmPaidOrder::class)->handle($order->fresh(), $order->total);

    expect($access->installmentTrackers()->count())->toBe(2)
        ->and($trackers[0]->fresh()->amount_due)->toBe('30000.00')
        ->and($trackers[1]->fresh()->due_date->toDateString())->toBe($confirmedAt->copy()->addDays(7)->toDateString());
});

it('does not create installment trackers for a full-payment order', function (): void {
    $program = Program::factory()->published()->create(['base_price' => '100000.00']);
    ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'DP',
        'amount' => '30000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);
    $user = User::factory()->create();
    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id, 'payment_mode' => 'full']],
        'payment_provider' => 'cash_at_counter',
    ], $user);

    app(ConfirmPaidOrder::class)->handle($order, $order->total);

    expect(EnrollmentInstallmentTracker::query()->count())->toBe(0);
});

it('provisions positive installment amounts below one currency unit', function (): void {
    $program = Program::factory()->published()->create(['base_price' => '1.00']);
    foreach (['0.50', '0.50'] as $index => $amount) {
        ProgramInstallment::query()->create([
            'program_id' => $program->id,
            'term_number' => $index + 1,
            'title' => 'Termin '.($index + 1),
            'amount' => $amount,
            'due_days_offset' => $index,
            'row_status' => 1,
        ]);
    }
    $user = User::factory()->create();
    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id, 'payment_mode' => 'installment']],
        'payment_provider' => 'cash_at_counter',
    ], $user);

    app(ConfirmPaidOrder::class)->handle($order, $order->total);

    expect(EnrollmentInstallmentTracker::query()->where('program_access_id', ProgramAccess::query()->where('user_id', $user->id)->value('id'))->count())
        ->toBe(2);

    $trackers = EnrollmentInstallmentTracker::query()
        ->where('program_access_id', ProgramAccess::query()->where('user_id', $user->id)->value('id'))
        ->orderBy('term_number_snapshot')
        ->get();

    expect($trackers[0]->amount_due)->toBe('0.50')
        ->and($trackers[0]->amount_paid)->toBe('0.50')
        ->and($trackers[1]->amount_due)->toBe('0.50');
});

it('rejects negative installment amounts in an order snapshot', function (): void {
    $program = Program::factory()->published()->create(['base_price' => '1.00']);
    foreach (['0.50', '0.50'] as $index => $amount) {
        ProgramInstallment::query()->create([
            'program_id' => $program->id,
            'term_number' => $index + 1,
            'title' => 'Termin '.($index + 1),
            'amount' => $amount,
            'due_days_offset' => $index,
            'row_status' => 1,
        ]);
    }
    $user = User::factory()->create();
    $order = app(CreateOrder::class)->handle([
        'programs' => [['id' => $program->id, 'payment_mode' => 'installment']],
        'payment_provider' => 'cash_at_counter',
    ], $user);
    $item = $order->items->firstOrFail();
    $snapshot = $item->snapshot;
    $snapshot['installment_terms'][1]['amount_due'] = '-0.50';
    $item->update(['snapshot' => $snapshot]);

    expect(fn () => app(ConfirmPaidOrder::class)->handle($order->fresh(), $order->total))
        ->toThrow(DomainConflictException::class);
});

it('reschedules an unresolved tracker and records immutable date history', function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('superadmin', 'web'));
    $admin->givePermissionTo(Permission::findOrCreate('installment.manage', 'web'));
    Sanctum::actingAs($admin);
    $access = ProgramAccess::factory()->active()->create();
    $term = ProgramInstallment::query()->create([
        'program_id' => $access->program_id,
        'term_number' => 1,
        'title' => 'DP',
        'amount' => '30000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);
    $tracker = EnrollmentInstallmentTracker::query()->create([
        'program_access_id' => $access->id,
        'program_installment_id' => $term->id,
        'status' => 'overdue',
        'due_date' => now()->subDay(),
        'amount_due' => '30000.00',
        'amount_paid' => '0.00',
        'session_quota_unlock' => 0,
        'row_status' => 1,
    ]);
    $newDueDate = now()->addDays(10)->toIso8601String();

    $this->patchJson("/api/v1/admin/enrollments/installments/{$tracker->id}/due-date", [
        'due_date' => $newDueDate,
        'reason' => 'Jadwal disesuaikan admin.',
    ])->assertOk()
        ->assertJsonPath('data.status', 'pending');

    $event = AccessEvent::query()
        ->where('program_access_id', $access->id)
        ->where('action', 'installment.due_date_rescheduled')
        ->firstOrFail();

    expect($tracker->fresh()->status)->toBe('pending')
        ->and($tracker->fresh()->due_date->toIso8601String())->toBe($newDueDate)
        ->and($event->actor_user_id)->toBe($admin->id)
        ->and($event->before_state['due_date'])->not->toBe($event->after_state['due_date'])
        ->and($event->reason)->toBe('Jadwal disesuaikan admin.');
});

it('unlocks component instances by paid term without revoking earlier entitlements', function (): void {
    $this->seed(ComponentDefinitionSeeder::class);
    $user = User::factory()->create();
    $program = Program::factory()->create();
    $material = \App\Models\ComponentDefinition::query()->where('code', 'material')->firstOrFail();
    $assessment = \App\Models\ComponentDefinition::query()->where('code', 'assessment')->firstOrFail();
    $materialComponent = ProgramComponent::query()->create([
        'program_id' => $program->id,
        'component_definition_id' => $material->id,
        'configuration' => [],
    ]);
    $assessmentComponent = ProgramComponent::query()->create([
        'program_id' => $program->id,
        'component_definition_id' => $assessment->id,
        'configuration' => [],
    ]);
    $access = ProgramAccess::factory()->active()->for($user)->for($program)->create([
        'metadata' => [
            'installment_component_terms' => [
                (string) $materialComponent->id => 1,
                (string) $assessmentComponent->id => 2,
            ],
        ],
    ]);
    $firstTerm = ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 1,
        'title' => 'DP',
        'amount' => '30000.00',
        'due_days_offset' => 0,
        'row_status' => 1,
    ]);
    $secondTerm = ProgramInstallment::query()->create([
        'program_id' => $program->id,
        'term_number' => 2,
        'title' => 'Termin 2',
        'amount' => '70000.00',
        'due_days_offset' => 7,
        'row_status' => 1,
    ]);
    EnrollmentInstallmentTracker::query()->create([
        'program_access_id' => $access->id,
        'program_installment_id' => $firstTerm->id,
        'status' => 'paid',
        'due_date' => now(),
        'amount_due' => '30000.00',
        'term_number_snapshot' => 1,
        'session_quota_unlock' => 1,
        'row_status' => 1,
    ]);
    $secondTracker = EnrollmentInstallmentTracker::query()->create([
        'program_access_id' => $access->id,
        'program_installment_id' => $secondTerm->id,
        'status' => 'overdue',
        'due_date' => now()->subDay(),
        'amount_due' => '70000.00',
        'term_number_snapshot' => 2,
        'session_quota_unlock' => 1,
        'row_status' => 1,
    ]);
    $gate = app(ComponentAccessGate::class);

    expect($gate->allows($user, $access, 'material'))->toBeTrue()
        ->and($gate->allows($user, $access, 'assessment'))->toBeFalse()
        ->and($gate->allows($user, $access, 'assessment', $assessmentComponent->id))->toBeFalse()
        ->and($gate->readableComponents($user, $access, $program->components()->with('definition')->get())->modelKeys())
        ->toBe([$materialComponent->id]);

    $secondTracker->update(['status' => 'paid']);

    expect($gate->allows($user, $access, 'assessment'))->toBeTrue()
        ->and($gate->allows($user, $access, 'assessment', $assessmentComponent->id))->toBeTrue();
});
