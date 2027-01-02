<?php

namespace App\Domain\Sales;

use App\Exceptions\DomainConflictException;
use App\Models\CheckoutVoucher;
use App\Models\CheckoutVoucherRedemption;
use App\Models\Mentor;
use App\Models\Order;
use App\Models\StoreOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutVoucherService
{
    public function lockForCheckout(?string $code, string $scope, int $subtotalCents, string $field): ?CheckoutVoucher
    {
        if (blank($code)) {
            return null;
        }

        $voucher = CheckoutVoucher::query()
            ->whereRaw('LOWER(code) = ?', [mb_strtolower(trim($code))])
            ->lockForUpdate()
            ->first();

        if (! $voucher || ! $voucher->is_active || ! in_array($voucher->scope, ['all', $scope], true)) {
            throw ValidationException::withMessages([
                $field => 'Voucher tidak ditemukan atau tidak berlaku untuk transaksi ini.',
            ]);
        }

        $now = now();
        if (
            ($voucher->starts_at && $now->lt($voucher->starts_at))
            || ($voucher->expires_at && $now->gt($voucher->expires_at))
        ) {
            throw ValidationException::withMessages([
                $field => 'Voucher belum aktif atau sudah kedaluwarsa.',
            ]);
        }

        if (
            $voucher->usage_limit !== null
            && $voucher->used_count + $voucher->reserved_count >= $voucher->usage_limit
        ) {
            throw ValidationException::withMessages([
                $field => 'Kuota voucher sudah habis.',
            ]);
        }

        if ($subtotalCents < $this->toCents($voucher->minimum_subtotal)) {
            throw ValidationException::withMessages([
                $field => 'Subtotal belum memenuhi minimum voucher.',
            ]);
        }

        if (
            $voucher->referral_mentor_id !== null
            && $scope === 'program'
            && ! $this->hasActiveMentor($voucher->referral_mentor_id)
        ) {
            throw ValidationException::withMessages([
                $field => 'Kode referral tidak lagi terhubung ke Mentor aktif.',
            ]);
        }

        if (
            $voucher->discount_value <= 0
            && ($voucher->referral_mentor_id === null || $scope !== 'program')
        ) {
            throw ValidationException::withMessages([
                $field => 'Voucher tidak memiliki manfaat yang aktif.',
            ]);
        }

        return $voucher;
    }

    public function discountCents(CheckoutVoucher $voucher, int $baseCents): int
    {
        $discountCents = $voucher->discount_type === 'percent'
            ? intdiv(($baseCents * $this->toCents($voucher->discount_value)) + 5000, 10000)
            : $this->toCents($voucher->discount_value);

        if ($voucher->maximum_discount !== null) {
            $discountCents = min($discountCents, $this->toCents($voucher->maximum_discount));
        }

        return min($discountCents, $baseCents);
    }

    public function reserveForOrder(
        CheckoutVoucher $voucher,
        Order|StoreOrder $order,
        int $discountCents,
        string $field = 'promo_code',
    ): CheckoutVoucherRedemption {
        return DB::transaction(function () use ($voucher, $order, $discountCents, $field): CheckoutVoucherRedemption {
            $lockedVoucher = CheckoutVoucher::query()->lockForUpdate()->findOrFail($voucher->id);
            if (
                $lockedVoucher->usage_limit !== null
                && $lockedVoucher->used_count + $lockedVoucher->reserved_count >= $lockedVoucher->usage_limit
            ) {
                throw ValidationException::withMessages([
                    $field => 'Kuota voucher sudah habis.',
                ]);
            }

            $lockedVoucher->increment('reserved_count');
            $isProgramOrder = $order instanceof Order;

            return CheckoutVoucherRedemption::query()->create([
                'checkout_voucher_id' => $lockedVoucher->id,
                'order_id' => $isProgramOrder ? $order->id : null,
                'store_order_id' => $isProgramOrder ? null : $order->id,
                'referral_mentor_id' => $isProgramOrder ? $lockedVoucher->referral_mentor_id : null,
                'code_snapshot' => $lockedVoucher->code,
                'discount_amount' => $this->fromCents($discountCents),
                'commission_rate' => $isProgramOrder ? $lockedVoucher->commission_rate : null,
                'status' => 'reserved',
            ]);
        });
    }

    public function consumeForOrder(Order|StoreOrder $order): void
    {
        $this->transitionForOrder($order, 'consumed');
    }

    public function releaseForOrder(Order|StoreOrder $order): void
    {
        $this->transitionForOrder($order, 'released');
    }

    public function toCents(int|float|string $amount): int
    {
        $amount = (string) $amount;
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $amount)) {
            throw new \LogicException('Voucher values must be non-negative decimals.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    public function fromCents(int $amount): string
    {
        return number_format($amount / 100, 2, '.', '');
    }

    private function hasActiveMentor(int $mentorId): bool
    {
        return Mentor::query()
            ->whereKey($mentorId)
            ->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('status', 'active'))
            ->exists();
    }

    private function transitionForOrder(Order|StoreOrder $order, string $nextStatus): void
    {
        DB::transaction(function () use ($order, $nextStatus): void {
            $redemptions = CheckoutVoucherRedemption::query()
                ->where($order instanceof Order ? 'order_id' : 'store_order_id', $order->id)
                ->where('status', 'reserved')
                ->lockForUpdate()
                ->get();

            foreach ($redemptions as $redemption) {
                $voucher = CheckoutVoucher::query()
                    ->lockForUpdate()
                    ->findOrFail($redemption->checkout_voucher_id);

                if ($voucher->reserved_count < 1) {
                    throw new DomainConflictException(
                        'VOUCHER_RESERVATION_CORRUPT',
                        'Kuota voucher tertahan tidak konsisten.',
                        ['voucher_id' => $voucher->id, 'redemption_id' => $redemption->id],
                    );
                }

                $voucher->update([
                    'reserved_count' => $voucher->reserved_count - 1,
                    'used_count' => $voucher->used_count + ($nextStatus === 'consumed' ? 1 : 0),
                ]);
                $redemption->update([
                    'status' => $nextStatus,
                    'consumed_at' => $nextStatus === 'consumed' ? now() : null,
                    'released_at' => $nextStatus === 'released' ? now() : null,
                ]);
            }
        });
    }
}
