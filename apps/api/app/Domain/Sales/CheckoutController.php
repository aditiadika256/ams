<?php

namespace App\Domain\Sales;

use App\Http\Controllers\Controller;
use App\Models\CheckoutVoucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function config(Request $request): JsonResponse
    {
        $scope = $request->query('scope', 'all');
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
            ->get(['code', 'scope', 'discount_type', 'discount_value', 'minimum_subtotal', 'maximum_discount']);

        return $this->successResponse([
            'gateway' => 'wallet',
            'enabled_payment_methods' => ['wallet', 'midtrans', 'manual'],
            'shipping_options' => [
                ['code' => 'regular', 'name' => 'Reguler', 'cost' => 15000],
                ['code' => 'express', 'name' => 'Express', 'cost' => 30000],
            ],
            'promo_vouchers' => $vouchers,
            'shipping_vouchers' => [],
        ], 'Checkout configuration retrieved successfully');
    }

    public function validateVoucher(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'required|string|max:100',
            'scope' => 'required|string|in:program,store,all',
            'subtotal' => 'required|numeric|min:0',
            'shipping_cost' => 'sometimes|numeric|min:0',
        ]);

        $voucher = CheckoutVoucher::query()
            ->whereRaw('LOWER(code) = ?', [mb_strtolower(trim($validated['code']))])
            ->where('is_active', true)
            ->first();

        if (! $voucher) {
            throw ValidationException::withMessages(['code' => 'Voucher tidak ditemukan atau tidak aktif.']);
        }

        if (! in_array($voucher->scope, ['all', $validated['scope']], true)) {
            throw ValidationException::withMessages(['code' => 'Voucher tidak berlaku untuk scope ini.']);
        }

        $now = now();
        if (($voucher->starts_at && $now->lt($voucher->starts_at)) || ($voucher->expires_at && $now->gt($voucher->expires_at))) {
            throw ValidationException::withMessages(['code' => 'Voucher belum aktif atau sudah kedaluwarsa.']);
        }

        if ($voucher->usage_limit !== null && $voucher->used_count >= $voucher->usage_limit) {
            throw ValidationException::withMessages(['code' => 'Kuota voucher sudah habis.']);
        }

        $subtotal = (float) $validated['subtotal'];
        if ($subtotal < (float) $voucher->minimum_subtotal) {
            throw ValidationException::withMessages(['subtotal' => 'Subtotal belum memenuhi minimum voucher.']);
        }

        $discount = $voucher->discount_type === 'percent'
            ? $subtotal * ((float) $voucher->discount_value / 100)
            : (float) $voucher->discount_value;

        if ($voucher->maximum_discount !== null) {
            $discount = min($discount, (float) $voucher->maximum_discount);
        }

        $discount = min($discount, $subtotal);

        return $this->successResponse([
            'code' => $voucher->code,
            'scope' => $voucher->scope,
            'discount_type' => $voucher->discount_type,
            'discount_value' => (string) $voucher->discount_value,
            'discount_amount' => (string) round($discount, 2),
            'message' => 'Voucher valid.',
        ], 'Voucher validated successfully');
    }
}
