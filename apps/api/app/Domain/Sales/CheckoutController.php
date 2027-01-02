<?php

namespace App\Domain\Sales;

use App\Http\Controllers\Controller;
use App\Models\CheckoutVoucher;
use App\Models\PaymentAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function config(Request $request): JsonResponse
    {
        $scope = $request->query('scope', 'all');
        $paymentAccounts = PaymentAccount::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'bank_name', 'account_holder', 'account_number']);
        $vouchers = CheckoutVoucher::query()
            ->where('is_active', true)
            ->where(function ($query) use ($scope) {
                $query->where('scope', 'all')->orWhere('scope', $scope);
            })
            ->where(function ($query) {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>=', now());
            })
            ->where(function ($query) {
                $query->whereNull('usage_limit')
                    ->orWhereRaw('used_count + reserved_count < usage_limit');
            })
            ->get(['code', 'scope', 'discount_type', 'discount_value', 'minimum_subtotal', 'maximum_discount']);

        $paymentMethods = [];
        if ($paymentAccounts->isNotEmpty()) {
            $paymentMethods[] = [
                'code' => 'manual_transfer',
                'name' => 'Transfer Bank Manual',
                'group' => 'manual',
                'provider' => 'manual_transfer',
                'category' => 'bank',
                'description' => 'Transfer ke rekening resmi Arkanin.',
                'fee' => 0,
                'enabled' => true,
                'sort_order' => 1,
            ];
        }
        $paymentMethods[] = [
            'code' => 'cash_at_counter',
            'name' => 'Tunai di Kantor/Cabang',
            'group' => 'manual',
            'provider' => 'cash_at_counter',
            'category' => 'cash',
            'description' => 'Bayar langsung kepada petugas Finance.',
            'fee' => 0,
            'enabled' => true,
            'sort_order' => 2,
        ];

        $duitkuMethods = config('services.duitku.payment_methods', []);
        $duitkuEnabled = (bool) config('services.duitku.enabled')
            && $duitkuMethods !== []
            && filled(config('services.duitku.merchant_code'))
            && filled(config('services.duitku.api_key'))
            && filled(config('services.duitku.callback_url'))
            && filled(config('services.duitku.return_url'));
        if ($duitkuEnabled) {
            foreach ($duitkuMethods as $index => $code) {
                $paymentMethods[] = [
                    'code' => $code,
                    'name' => $code,
                    'group' => 'duitku',
                    'provider' => 'duitku',
                    'category' => 'Duitku',
                    'description' => 'Pembayaran online melalui Duitku.',
                    'fee' => 0,
                    'enabled' => true,
                    'sort_order' => 10 + $index,
                ];
            }
        }

        $midtransEnabled = (bool) config('services.midtrans.enabled')
            && filled(config('services.midtrans.server_key'));
        if ($midtransEnabled) {
            $paymentMethods[] = [
                'code' => 'midtrans',
                'name' => 'Midtrans',
                'group' => 'midtrans',
                'provider' => 'midtrans',
                'category' => 'Online',
                'description' => 'Pembayaran online melalui Midtrans.',
                'fee' => 0,
                'enabled' => true,
                'sort_order' => 20,
            ];
        }

        return $this->successResponse([
            'gateway' => 'wallet',
            'enabled_payment_methods' => ['wallet', 'midtrans', 'manual'],
            'payment_gateway' => [
                'manual_enabled' => $paymentAccounts->isNotEmpty() || $scope !== 'store',
                'duitku_enabled' => $duitkuEnabled,
                'duitku_mode' => config('services.duitku.environment'),
                'midtrans_enabled' => $midtransEnabled,
            ],
            'payment_methods' => $paymentMethods,
            'shipping_options' => collect(config('services.store.shipping_options', []))
                ->map(fn (array $option, string $code): array => ['code' => $code, ...$option])
                ->values(),
            'payment_accounts' => $paymentAccounts,
            'promo_vouchers' => $vouchers,
            'shipping_vouchers' => [],
        ], 'Checkout configuration retrieved successfully');
    }

    public function validateVoucher(Request $request, CheckoutVoucherService $vouchers): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            'type' => ['sometimes', 'string', 'in:promo,shipping'],
            'scope' => ['required', 'string', 'in:program,store,all'],
            'subtotal' => ['required', 'numeric', 'min:0'],
            'shipping_cost' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $voucher = $vouchers->lockForCheckout(
            $validated['code'],
            $validated['scope'],
            $vouchers->toCents($validated['subtotal']),
            'code',
        );
        if ($voucher === null) {
            throw ValidationException::withMessages(['code' => 'Kode voucher wajib diisi.']);
        }

        $type = $validated['type'] ?? 'promo';
        if ($type === 'shipping' && $validated['scope'] !== 'store') {
            throw ValidationException::withMessages(['type' => 'Voucher pengiriman hanya berlaku untuk Store.']);
        }
        $baseCents = $type === 'shipping'
            ? $vouchers->toCents($validated['shipping_cost'] ?? 0)
            : $vouchers->toCents($validated['subtotal']);
        $discountCents = $vouchers->discountCents($voucher, $baseCents);

        return $this->successResponse([
            'code' => $voucher->code,
            'scope' => $voucher->scope,
            'applies_to' => $voucher->scope,
            'type' => $type,
            'title' => $voucher->code,
            'description' => '',
            'visibility' => 'private',
            'discount_type' => $voucher->discount_type,
            'discount_value' => (string) $voucher->discount_value,
            'discount_amount' => $vouchers->fromCents($discountCents),
            'message' => 'Voucher valid.',
        ], 'Voucher validated successfully');
    }
}
