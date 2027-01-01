<?php

namespace App\Actions\Access;

use App\Data\AccessGrantData;
use App\Enums\AccessSource;
use App\Exceptions\DomainConflictException;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConfirmPaidOrder
{
    public function __construct(
        private readonly GrantProgramAccess $grant,
        private readonly GrantCollectionAccesses $grantCollection,
        private readonly ProvisionInstallmentTrackers $provisionInstallments,
    ) {}

    public function handle(Order $order, string $grossAmount): Order
    {
        return DB::transaction(function () use ($order, $grossAmount): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (Money::normalize($order->total) !== Money::normalize($grossAmount)) {
                throw new DomainConflictException(
                    'PAYMENT_AMOUNT_MISMATCH',
                    'Nominal callback tidak sama dengan total Order.',
                    ['order_id' => $order->id],
                );
            }

            if (in_array($order->status, ['refund_requested', 'refunded'], true)) {
                return $order->load(['items.program', 'items.batch']);
            }

            $order->load(['items.program.outgoingRelations']);
            $confirmedAt = $order->paid_at ?? now();
            $correlationId = (string) Str::uuid();

            foreach ($order->items as $item) {
                $access = $this->grant->handle(new AccessGrantData(
                    userId: $order->user_id,
                    programId: $item->program_id,
                    batchId: $item->program_batch_id,
                    source: AccessSource::Payment,
                    sourceId: (string) $order->id,
                    grantKey: "payment:order:{$order->id}:item:{$item->id}",
                    metadata: [
                        'order_item_id' => $item->id,
                        ...(($item->snapshot['payment_mode'] ?? 'full') === 'installment'
                            ? ['installment_component_terms' => $item->snapshot['component_unlock_terms'] ?? []]
                            : []),
                    ],
                    correlationId: $correlationId,
                ), null, 'Pembayaran Order terkonfirmasi.');
                $this->provisionInstallments->handle($access, $item, $confirmedAt);

                if ($item->program->outgoingRelations->isNotEmpty()) {
                    $this->grantCollection->handle($access, null, 'Grant child dari pembelian collection.');
                }
            }

            if ($order->status !== 'paid') {
                $order->update(['status' => 'paid', 'paid_at' => $confirmedAt]);

                try {
                    $user = $order->user ?? \App\Models\User::find($order->user_id);
                    if ($user) {
                        app(\App\Domain\Gamification\PointService::class)->awardCashbackPurchase($user, $order);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Failed to award cashback points for order {$order->id}: {$e->getMessage()}");
                }
            }

            return $order->load(['items.program', 'items.batch']);
        });
    }

    public function mark(Order $order, string $status): Order
    {
        return DB::transaction(function () use ($order, $status): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($order->status, ['paid', 'refund_requested', 'refunded'], true)) {
                $order->update(['status' => $status]);
            }

            return $order;
        });
    }
}
