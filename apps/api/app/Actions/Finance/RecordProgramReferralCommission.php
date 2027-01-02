<?php

namespace App\Actions\Finance;

use App\Models\CheckoutVoucherRedemption;
use App\Models\EnrollmentInstallmentTracker;
use App\Models\Order;
use App\Models\ProgramReferralCommission;
use Illuminate\Support\Facades\DB;

class RecordProgramReferralCommission
{
    public function forOrder(Order $order): void
    {
        $redemption = CheckoutVoucherRedemption::query()
            ->where('order_id', $order->id)
            ->whereNotNull('referral_mentor_id')
            ->lockForUpdate()
            ->first();

        if ($redemption) {
            $this->record($redemption, "order:{$order->id}", 'order', (string) $order->id, (string) $order->total);
        }
    }

    public function forInstallment(EnrollmentInstallmentTracker $tracker): void
    {
        $redemptionId = $tracker->programAccess?->metadata['voucher_redemption_id'] ?? null;
        if (! $redemptionId) {
            return;
        }

        $redemption = CheckoutVoucherRedemption::query()
            ->whereKey($redemptionId)
            ->whereNotNull('referral_mentor_id')
            ->lockForUpdate()
            ->first();

        if ($redemption) {
            $this->record(
                $redemption,
                "installment:{$tracker->id}",
                'installment',
                (string) $tracker->id,
                (string) $tracker->amount_paid,
            );
        }
    }

    private function record(
        CheckoutVoucherRedemption $redemption,
        string $paymentKey,
        string $paymentType,
        string $paymentReference,
        string $receivedAmount,
    ): void {
        if ($redemption->status !== 'consumed' || $redemption->commission_rate === null) {
            return;
        }

        $receivedCents = $this->toCents($receivedAmount);
        $rateHundredths = $this->toCents((string) $redemption->commission_rate);
        $commissionCents = intdiv(($receivedCents * $rateHundredths) + 5000, 10000);
        if ($receivedCents === 0 || $commissionCents === 0) {
            return;
        }

        DB::transaction(function () use (
            $redemption,
            $paymentKey,
            $paymentType,
            $paymentReference,
            $receivedCents,
            $commissionCents,
        ): void {
            ProgramReferralCommission::query()->firstOrCreate(
                ['payment_key' => $paymentKey],
                [
                    'voucher_redemption_id' => $redemption->id,
                    'mentor_id' => $redemption->referral_mentor_id,
                    'payment_type' => $paymentType,
                    'payment_reference' => $paymentReference,
                    'received_amount' => $this->fromCents($receivedCents),
                    'commission_rate' => $redemption->commission_rate,
                    'commission_amount' => $this->fromCents($commissionCents),
                    'status' => 'pending',
                ],
            );
        });
    }

    private function toCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) substr(str_pad($fraction, 2, '0'), 0, 2);
    }

    private function fromCents(int $amount): string
    {
        return number_format($amount / 100, 2, '.', '');
    }
}
