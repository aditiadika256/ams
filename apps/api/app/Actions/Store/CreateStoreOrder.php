<?php

namespace App\Actions\Store;

use App\Domain\Gamification\PointService;
use App\Domain\Sales\CheckoutVoucherService;
use App\Models\PaymentAccount;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class CreateStoreOrder
{
    public function __construct(
        private readonly PointService $pointService,
        private readonly CheckoutVoucherService $vouchers,
    ) {}

    public function handle(array $data, User $user): StoreOrder
    {
        return DB::transaction(function () use ($data, $user): StoreOrder {
            $shippingMethod = $data['shipping_method'];
            $shippingOption = config("services.store.shipping_options.{$shippingMethod}");
            if (! is_array($shippingOption)) {
                throw ValidationException::withMessages([
                    'shipping_method' => 'Metode pengiriman tidak tersedia.',
                ]);
            }

            $shippingCostCents = $this->toCents($shippingOption['cost']);
            $subtotalCashCents = 0;
            $totalPoints = 0;
            $lineItems = [];

            foreach ($data['items'] as $item) {
                $product = StoreProduct::query()
                    ->active()
                    ->lockForUpdate()
                    ->find($item['product_id']);

                if (! $product) {
                    throw ValidationException::withMessages([
                        'items' => 'Salah satu produk sudah tidak tersedia.',
                    ]);
                }

                if ($product->stock < $item['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => "Stok produk \"{$product->name}\" tidak mencukupi.",
                    ]);
                }

                $product->decrement('stock', $item['quantity']);
                $totalPoints += $product->price_points * $item['quantity'];
                $subtotalCashCents += $this->toCents($product->price_cash ?? 0) * $item['quantity'];
                $lineItems[] = [
                    'store_product_id' => $product->id,
                    'product_name' => $product->name,
                    'quantity' => $item['quantity'],
                    'points_each' => $product->price_points,
                    'cash_each' => $product->price_cash ?? 0,
                ];
            }

            $isPointsTender = $data['payment_method'] === 'points';
            $promoVoucher = $this->vouchers->lockForCheckout(
                $data['promo_code'] ?? null,
                'store',
                $subtotalCashCents,
                'promo_code',
            );
            $shippingVoucherCode = $data['shipping_voucher_code'] ?? null;
            if (
                $promoVoucher
                && $shippingVoucherCode
                && mb_strtolower(trim($promoVoucher->code)) === mb_strtolower(trim($shippingVoucherCode))
            ) {
                throw ValidationException::withMessages([
                    'shipping_voucher_code' => 'Kode voucher yang sama tidak dapat digunakan dua kali.',
                ]);
            }

            $shippingVoucher = $this->vouchers->lockForCheckout(
                $shippingVoucherCode,
                'store',
                $subtotalCashCents,
                'shipping_voucher_code',
            );
            if ($shippingVoucher && $shippingCostCents === 0) {
                throw ValidationException::withMessages([
                    'shipping_voucher_code' => 'Voucher pengiriman tidak berlaku untuk pengambilan mandiri.',
                ]);
            }

            $discountCashCents = $promoVoucher
                ? $this->vouchers->discountCents($promoVoucher, $subtotalCashCents)
                : 0;
            $shippingDiscountCents = $shippingVoucher
                ? min($shippingCostCents, $this->vouchers->discountCents($shippingVoucher, $shippingCostCents))
                : 0;
            $cashProductsCents = $isPointsTender ? 0 : $subtotalCashCents - $discountCashCents;
            $cashDueCents = $cashProductsCents + $shippingCostCents - $shippingDiscountCents;

            $provider = $data['payment_provider'] ?? null;
            $paymentAccount = null;
            if ($cashDueCents > 0 && ! $provider) {
                throw ValidationException::withMessages([
                    'payment_provider' => 'Pilih metode pembayaran untuk kewajiban tunai pesanan.',
                ]);
            }
            if ($cashDueCents === 0 && $provider) {
                throw ValidationException::withMessages([
                    'payment_provider' => 'Metode pembayaran tidak diperlukan karena tidak ada kewajiban tunai.',
                ]);
            }
            if ($provider === 'manual_transfer') {
                $paymentAccount = PaymentAccount::query()
                    ->active()
                    ->lockForUpdate()
                    ->find($data['payment_account_id'] ?? null);
                if (! $paymentAccount) {
                    throw ValidationException::withMessages([
                        'payment_account_id' => 'Rekening pembayaran tidak aktif atau tidak tersedia.',
                    ]);
                }
            }

            $orderNumber = 'STR-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
            $order = StoreOrder::query()->create([
                'user_id' => $user->id,
                'order_number' => $orderNumber,
                'status' => 'pending',
                'total_points' => $isPointsTender ? $totalPoints : 0,
                'subtotal_cash' => $this->fromCents($subtotalCashCents),
                'shipping_method' => $shippingMethod,
                'shipping_cost' => $this->fromCents($shippingCostCents),
                'discount_cash' => $this->fromCents($discountCashCents),
                'shipping_discount_cash' => $this->fromCents($shippingDiscountCents),
                'total_cash' => $this->fromCents($cashDueCents),
                'payment_method' => $data['payment_method'],
                'payment_provider' => $provider,
                'payment_channel' => $data['payment_channel'] ?? null,
                'payment_status' => $cashDueCents > 0 ? 'pending' : 'paid',
                'payment_account_id' => $paymentAccount?->id,
                'payment_account_snapshot' => $paymentAccount ? [
                    'bank_name' => $paymentAccount->bank_name,
                    'account_holder' => $paymentAccount->account_holder,
                    'account_number' => $paymentAccount->account_number,
                ] : null,
                'promo_code' => $promoVoucher?->code,
                'shipping_voucher_code' => $shippingVoucher?->code,
                'shipping_name' => $data['shipping_name'],
                'shipping_phone' => $data['shipping_phone'],
                'shipping_address' => $data['shipping_address']
                    ?? 'Pengambilan mandiri di kantor cabang Arkanin',
                'shipping_city' => $data['shipping_city'] ?? null,
                'shipping_postal_code' => $data['shipping_postal_code'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($isPointsTender && $totalPoints > 0) {
                $wallet = $this->pointService->getOrCreateWallet($user);
                $this->pointService->spend(
                    $wallet,
                    $totalPoints,
                    'store_purchase',
                    (string) $order->id,
                    'Pembelian produk di Store',
                );
            }

            $order->items()->createMany($lineItems);

            if ($cashDueCents > 0) {
                $order->paymentAttempts()->create([
                    'provider' => $provider,
                    'channel' => $data['payment_channel'] ?? null,
                    'amount' => $this->fromCents($cashDueCents),
                    'local_reference' => $orderNumber,
                ]);
            }

            foreach ([
                [$promoVoucher, $discountCashCents, 'promo_code'],
                [$shippingVoucher, $shippingDiscountCents, 'shipping_voucher_code'],
            ] as [$voucher, $discountCents, $field]) {
                if ($voucher) {
                    $this->vouchers->reserveForOrder($voucher, $order, $discountCents, $field);
                }
            }

            if ($cashDueCents === 0) {
                $this->vouchers->consumeForOrder($order);
            }

            return $order->load(['items', 'paymentAttempts']);
        });
    }

    private function toCents(int|float|string $amount): int
    {
        $amount = (string) $amount;
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $amount)) {
            throw new LogicException('Store catalog prices must be non-negative decimals.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function fromCents(int $amount): string
    {
        return number_format($amount / 100, 2, '.', '');
    }
}
