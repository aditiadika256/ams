<?php

namespace App\Domain\Store;

use App\Actions\Store\CreateStoreOrder;
use App\Domain\Gamification\PointService;
use App\Domain\Sales\CheckoutVoucherService;
use App\Domain\Sales\Payments\PaymentAttemptService;
use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\StoreOrderStoreRequest;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StoreController extends Controller
{
    public function __construct(
        private readonly PointService $pointService,
    ) {}

    /**
     * GET /api/v1/store/products — Public product catalog.
     */
    public function products(Request $request): JsonResponse
    {
        $query = StoreProduct::active()->orderByDesc('id');

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where('name', 'ilike', "%{$search}%");
        }

        $products = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    /**
     * GET /api/v1/store/products/{slug} — Product detail.
     */
    public function showProduct(string $slug): JsonResponse
    {
        $product = StoreProduct::active()->where('slug', $slug)->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => $product,
        ]);
    }

    /**
     * POST /api/v1/store/orders — Create store order (checkout).
     */
    public function createOrder(
        StoreOrderStoreRequest $request,
        CreateStoreOrder $createStoreOrder,
        PaymentAttemptService $payments,
        CheckoutVoucherService $vouchers,
    ): JsonResponse {
        $order = $createStoreOrder->handle($request->validated(), $request->user());
        if (in_array($order->payment_provider, ['duitku', 'midtrans'], true)) {
            $attempt = $order->paymentAttempts()->latest('id')->firstOrFail();
            try {
                $payments->createProviderPayment($attempt, [
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'phone' => $request->user()->phone,
                    'product_details' => $order->items->pluck('product_name')->implode(', '),
                ]);
            } catch (PaymentGatewayException|InvalidArgumentException) {
                DB::transaction(function () use ($order, $vouchers): void {
                    $lockedOrder = StoreOrder::query()->lockForUpdate()->findOrFail($order->id);
                    $lockedOrder->update(['payment_status' => 'failed']);
                    $vouchers->releaseForOrder($lockedOrder);
                });

                return response()->json([
                    'success' => false,
                    'message' => 'Pembayaran online tidak dapat dibuat. Silakan pilih metode lain atau coba kembali.',
                    'code' => 'PAYMENT_CREATION_FAILED',
                ], 502);
            }

            $order->load('paymentAttempts');
        }

        return response()->json([
            'success' => true,
            'message' => 'Pesanan Store berhasil dibuat.',
            'data' => [
                ...$order->toArray(),
                'payment_url' => $order->paymentAttempts->sortByDesc('id')->first()?->payment_url,
            ],
        ], 201);
    }

    /**
     * GET /api/v1/store/orders — User's store order history.
     */
    public function orders(Request $request): JsonResponse
    {
        $user = $request->user();

        $orders = StoreOrder::with('items')
            ->where('user_id', $user->id)
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $orders,
        ]);
    }

    /**
     * GET /api/v1/store/orders/{id} — Order detail.
     */
    public function showOrder(Request $request, int $id): JsonResponse
    {
        $order = StoreOrder::with('items.product')
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);
        $paymentUrl = $order->paymentAttempts()->latest('id')->value('payment_url');

        return response()->json([
            'success' => true,
            'data' => [
                ...$order->toArray(),
                'payment_url' => $paymentUrl,
            ],
        ]);
    }

    public function cancelOrder(Request $request, int $id, CheckoutVoucherService $vouchers): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        $updated = DB::transaction(function () use ($id, $validated, $request, $vouchers): ?StoreOrder {
            $locked = StoreOrder::query()
                ->where('user_id', $request->user()->id)
                ->with('items')
                ->lockForUpdate()
                ->findOrFail($id);
            if ($locked->status !== 'pending') {
                return null;
            }

            foreach ($locked->items as $item) {
                StoreProduct::withTrashed()
                    ->whereKey($item->store_product_id)
                    ->lockForUpdate()
                    ->increment('stock', $item->quantity);
            }

            if ($locked->payment_method === 'points' && $locked->total_points > 0) {
                $wallet = $this->pointService->getOrCreateWallet($request->user());
                $this->pointService->refundStorePurchase(
                    $wallet,
                    $locked->id,
                    $locked->total_points,
                    'Refund pembatalan pesanan Store'
                );
            }

            $locked->update([
                'status' => 'cancelled',
                'payment_status' => 'cancelled',
                'cancelled_at' => now(),
                'cancel_reason' => $validated['reason'] ?? null,
            ]);
            $locked->paymentAttempts()->where('status', 'pending')->update(['status' => 'cancelled']);
            $vouchers->releaseForOrder($locked);

            return $locked->load('items');
        });

        if ($updated === null) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak dapat dibatalkan pada status ini.',
                'data' => null,
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pesanan berhasil dibatalkan.',
            'data' => $updated,
        ]);
    }

    public function confirmReceived(Request $request, int $id): JsonResponse
    {
        $order = DB::transaction(function () use ($request, $id): ?StoreOrder {
            $order = StoreOrder::query()
                ->where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->findOrFail($id);
            if (
                $order->status !== 'shipped'
                || ((float) $order->total_cash > 0 && $order->payment_status !== 'paid')
            ) {
                return null;
            }

            $order->update([
                'status' => 'completed',
                'received_at' => now(),
            ]);

            return $order->fresh('items');
        });

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan belum dikirim atau pembayarannya belum lunas.',
                'data' => null,
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pesanan dikonfirmasi diterima.',
            'data' => $order->fresh('items'),
        ]);
    }

    public function refundOrder(Request $request, int $id): JsonResponse
    {
        $order = StoreOrder::where('user_id', $request->user()->id)->findOrFail($id);
        if (! in_array($order->status, ['completed', 'shipped'], true) || $order->refunded_at) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak memenuhi syarat refund.',
                'data' => null,
            ], 409);
        }

        $validated = $request->validate([
            'reason' => 'required|string|max:255',
        ]);

        $updated = DB::transaction(function () use ($order, $validated, $request): ?StoreOrder {
            $locked = StoreOrder::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($locked->status, ['completed', 'shipped'], true) || $locked->refunded_at) {
                return null;
            }

            foreach ($locked->items as $item) {
                StoreProduct::withTrashed()
                    ->whereKey($item->store_product_id)
                    ->lockForUpdate()
                    ->increment('stock', $item->quantity);
            }

            if ($locked->payment_method === 'points' && $locked->total_points > 0) {
                $wallet = $this->pointService->getOrCreateWallet($request->user());
                $this->pointService->refundStorePurchase(
                    $wallet,
                    $locked->id,
                    $locked->total_points,
                    'Refund pesanan Store'
                );
            }

            $locked->update([
                'status' => 'refunded',
                'refunded_at' => now(),
                'refund_reason' => $validated['reason'],
            ]);

            return $locked->load('items');
        });

        if ($updated === null) {
            return response()->json([
                'success' => false,
                'message' => 'Pesanan tidak memenuhi syarat refund.',
                'data' => null,
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Refund pesanan berhasil diproses.',
            'data' => $updated,
        ]);
    }
}
