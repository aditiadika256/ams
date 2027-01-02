<?php

namespace App\Actions\Orders;

use App\Enums\BatchStatus;
use App\Enums\ProgramStatus;
use App\Enums\ProgramVisibility;
use App\Domain\Sales\CheckoutVoucherService;
use App\Exceptions\DomainValidationException;
use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\Program;
use App\Models\ProgramBatch;
use App\Models\ProgramInstallment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateOrder
{
    public function __construct(
        private readonly CheckoutVoucherService $vouchers,
    ) {}

    public function handle(array $data, User $user): Order
    {
        $inputs = collect($data['programs']);

        return DB::transaction(function () use ($data, $inputs, $user): Order {
            $programs = Program::query()
                ->whereIn('id', $inputs->pluck('id'))
                ->where('status', ProgramStatus::Published->value)
                ->whereIn('visibility', [ProgramVisibility::Public->value, ProgramVisibility::Unlisted->value])
                ->whereNull('archived_at')
                ->with([
                    'installments' => fn ($query) => $query->active()->orderBy('term_number'),
                    'programComponents' => fn ($query) => $query->where('is_enabled', true),
                ])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($programs->count() !== $inputs->pluck('id')->unique()->count()) {
                throw new DomainValidationException(
                    'PROGRAM_NOT_ACQUIRABLE',
                    'Satu atau lebih Program tidak tersedia untuk checkout.',
                    ['field' => 'programs'],
                );
            }

            $batchIds = $inputs->pluck('batch_id')->filter()->unique()->values();
            $batches = ProgramBatch::query()
                ->whereIn('id', $batchIds)
                ->where('status', BatchStatus::Open->value)
                ->with('installmentOverrides')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($batches->count() !== $batchIds->count()) {
                throw new DomainValidationException(
                    'BATCH_NOT_ACQUIRABLE',
                    'Satu atau lebih Batch tidak tersedia untuk checkout.',
                    ['field' => 'programs'],
                );
            }

            $payload = $this->itemsPayload($inputs, $programs, $batches);
            $voucher = $this->vouchers->lockForCheckout(
                $data['promo_code'] ?? null,
                'program',
                $this->toMinor($payload['total']),
                'promo_code',
            );
            $discountCents = $voucher
                ? $this->vouchers->discountCents($voucher, $this->toMinor($payload['total']))
                : 0;
            if ($discountCents >= $this->toMinor($payload['total'])) {
                throw ValidationException::withMessages([
                    'promo_code' => 'Voucher tidak boleh menghapus seluruh kewajiban pembayaran.',
                ]);
            }
            if ($discountCents > 0) {
                $payload = $this->applyVoucherDiscount($payload, $discountCents, $voucher->code);
            }

            $paymentAccount = null;
            if (($data['payment_provider'] ?? null) === 'manual_transfer') {
                $paymentAccount = PaymentAccount::query()
                    ->active()
                    ->lockForUpdate()
                    ->find($data['payment_account_id']);

                if (! $paymentAccount) {
                    throw new DomainValidationException(
                        'PAYMENT_ACCOUNT_UNAVAILABLE',
                        'Rekening pembayaran tidak aktif atau tidak tersedia.',
                        ['field' => 'payment_account_id'],
                    );
                }
            }

            $reference = 'ORD-'.Str::upper((string) Str::ulid());
            $order = Order::query()->create([
                'user_id' => $user->id,
                'status' => 'pending',
                'total' => $payload['total'],
                'currency' => 'IDR',
                'payment_provider' => $data['payment_provider'],
                'payment_reference' => $reference,
                'payment_account_id' => $paymentAccount?->id,
                'payment_account_snapshot' => $paymentAccount === null ? null : [
                    'bank_name' => $paymentAccount->bank_name,
                    'account_holder' => $paymentAccount->account_holder,
                    'account_number' => $paymentAccount->account_number,
                ],
                'meta' => isset($data['notes'])
                    ? [...($data['meta'] ?? []), 'notes' => trim($data['notes'])]
                    : ($data['meta'] ?? null),
            ]);

            $order->items()->createMany($payload['items']);

            if (in_array($data['payment_provider'], ['duitku', 'midtrans'], true)) {
                $order->paymentAttempts()->create([
                    'provider' => $data['payment_provider'],
                    'channel' => $data['payment_channel'] ?? null,
                    'amount' => $payload['total'],
                    'local_reference' => $reference,
                ]);
            }

            if ($voucher) {
                $this->vouchers->reserveForOrder($voucher, $order, $discountCents);
            }

            return $order->load(['items.program', 'items.batch']);
        });
    }

    private function applyVoucherDiscount(array $payload, int $discountCents, string $code): array
    {
        $remainingDiscount = $discountCents;

        foreach ($payload['items'] as &$item) {
            if ($remainingDiscount === 0) {
                break;
            }

            $lineCents = $this->toMinor($item['unit_price']) * $item['quantity'];
            $itemDiscount = min($remainingDiscount, $lineCents);
            $remainingDiscount -= $itemDiscount;
            $item['unit_price'] = $this->fromMinor($lineCents - $itemDiscount);
            $item['snapshot']['voucher_code'] = $code;
            $item['snapshot']['voucher_discount_amount'] = $this->fromMinor($itemDiscount);

            if (($item['snapshot']['payment_mode'] ?? 'full') === 'installment' && $itemDiscount > 0) {
                $terms = $item['snapshot']['installment_terms'];
                $terms[0]['amount_due'] = $this->fromMinor(
                    $this->toMinor($terms[0]['amount_due']) - $itemDiscount,
                );
                $item['snapshot']['installment_terms'] = $terms;
                $item['snapshot']['installment_total'] = $this->fromMinor(
                    $this->toMinor($item['snapshot']['installment_total']) - $itemDiscount,
                );
            }
        }
        unset($item);

        $payload['total'] = $this->fromMinor($this->toMinor($payload['total']) - $discountCents);

        return $payload;
    }

    private function itemsPayload(Collection $inputs, Collection $programs, Collection $batches): array
    {
        $totalMinor = 0;
        $items = [];

        foreach ($inputs as $input) {
            $program = $programs->get($input['id']);
            $batch = isset($input['batch_id']) ? $batches->get($input['batch_id']) : null;

            if ($batch !== null && $batch->program_id !== $program->id) {
                throw new DomainValidationException(
                    'BATCH_PROGRAM_MISMATCH',
                    'Batch bukan milik Program yang dipilih.',
                    ['field' => 'programs'],
                );
            }

            $unitPrice = $batch?->price_override ?? $program->base_price;
            $quantity = $input['quantity'] ?? 1;
            $paymentMode = $input['payment_mode'] ?? 'full';
            if (! in_array($paymentMode, ['full', 'installment'], true)) {
                throw new DomainValidationException(
                    'PAYMENT_MODE_INVALID',
                    'Pilihan pembayaran Program tidak valid.',
                    ['field' => 'programs'],
                );
            }

            $installmentTerms = [];
            $componentUnlockTerms = [];
            $linePrice = $unitPrice;
            if ($paymentMode === 'installment') {
                $definitions = $program->installments;
                if ($definitions->isEmpty()) {
                    throw new DomainValidationException(
                        'INSTALLMENT_PLAN_UNAVAILABLE',
                        'Program ini belum menyediakan pilihan cicilan.',
                        ['program_id' => $program->id],
                    );
                }

                $definitionIds = $definitions->pluck('id')->all();
                $overrides = $batch?->installmentOverrides
                    ->whereIn('program_installment_id', $definitionIds)
                    ->keyBy('program_installment_id') ?? collect();
                $installmentTotalMinor = 0;
                foreach ($definitions as $definition) {
                    $override = $overrides->get($definition->id);
                    $amountMode = $override?->amount_mode ?? $definition->amount_mode;
                    $amountMinor = $this->resolveTermAmount($definition, $override, $amountMode, $unitPrice);
                    $installmentTotalMinor += $amountMinor;
                    $installmentTerms[] = [
                        'program_installment_id' => $definition->id,
                        'term_number' => $definition->term_number,
                        'title' => $definition->title,
                        'amount_due' => $this->fromMinor($amountMinor),
                        'due_days_offset' => $override?->due_days_offset ?? $definition->due_days_offset,
                        'session_quota_unlock' => $override?->session_quota_unlock ?? $definition->session_quota_unlock,
                    ];
                }

                if ($installmentTerms[0]['due_days_offset'] !== 0 || $installmentTerms[0]['amount_due'] === '0.00') {
                    throw new DomainValidationException(
                        'INSTALLMENT_PLAN_INVALID',
                        'Termin pertama harus bernilai positif dan jatuh tempo saat checkout.',
                        ['program_id' => $program->id],
                    );
                }

                $linePrice = $installmentTerms[0]['amount_due'];
                $componentUnlockTerms = $program->programComponents
                    ->mapWithKeys(fn ($component): array => [
                        (string) $component->id => max(1, (int) ($component->configuration['installment_term'] ?? 1)),
                    ])
                    ->all();
                if (collect($componentUnlockTerms)->contains(
                    fn (int $termNumber): bool => $termNumber > $definitions->count(),
                )) {
                    throw new DomainValidationException(
                        'INSTALLMENT_COMPONENT_TERM_INVALID',
                        'Termin akses komponen melebihi jumlah termin cicilan.',
                        ['program_id' => $program->id],
                    );
                }
            }

            $totalMinor += $this->toMinor($linePrice) * $quantity;
            $items[] = [
                'program_id' => $program->id,
                'program_batch_id' => $batch?->id,
                'program_name' => $program->name,
                'program_slug' => $program->slug,
                'batch_name' => $batch?->name,
                'batch_code' => $batch?->code,
                'unit_price' => $linePrice,
                'currency' => $program->currency,
                'quantity' => $quantity,
                'snapshot' => [
                    'program' => ['name' => $program->name, 'slug' => $program->slug],
                    'batch' => $batch === null ? null : ['name' => $batch->name, 'code' => $batch->code],
                    'payment_mode' => $paymentMode,
                    'full_price' => $unitPrice,
                    'installment_total' => $paymentMode === 'installment'
                        ? $this->fromMinor($installmentTotalMinor)
                        : null,
                    'installment_terms' => $installmentTerms,
                    'component_unlock_terms' => $componentUnlockTerms,
                ],
            ];
        }

        return ['total' => $this->fromMinor($totalMinor), 'items' => $items];
    }

    private function toMinor(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) substr(str_pad($fraction, 2, '0'), 0, 2);
    }

    private function resolveTermAmount(
        ProgramInstallment $definition,
        mixed $override,
        string $amountMode,
        string $basePrice,
    ): int {
        if ($amountMode === 'fixed') {
            $amount = $override?->amount ?? $definition->amount;

            return $this->toMinor((string) $amount);
        }

        if ($amountMode !== 'percentage') {
            throw new DomainValidationException(
                'INSTALLMENT_PLAN_INVALID',
                'Mode nominal termin tidak valid.',
                ['program_installment_id' => $definition->id],
            );
        }

        $percentage = $override?->amount_percentage ?? $definition->amount_percentage;
        if ($percentage === null) {
            throw new DomainValidationException(
                'INSTALLMENT_PLAN_INVALID',
                'Persentase nominal termin belum dikonfigurasi.',
                ['program_installment_id' => $definition->id],
            );
        }

        $baseMinor = $this->toMinor($basePrice);
        $scale = $this->percentageScale((string) $percentage);
        $whole = intdiv($baseMinor, 1_000_000) * $scale;
        $remainder = $baseMinor % 1_000_000;

        return $whole + intdiv(($remainder * $scale) + 500_000, 1_000_000);
    }

    private function percentageScale(string $percentage): int
    {
        [$whole, $fraction] = array_pad(explode('.', $percentage, 2), 2, '');

        return ((int) $whole * 10_000) + (int) substr(str_pad($fraction, 4, '0'), 0, 4);
    }

    private function fromMinor(int $amount): string
    {
        return sprintf('%d.%02d', intdiv($amount, 100), $amount % 100);
    }
}
