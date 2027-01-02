<?php

namespace App\Domain\Store;

use App\Domain\Gamification\PointService;
use App\Domain\Sales\CheckoutVoucherService;
use App\Http\Controllers\Controller;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Store Admin',
    description: 'Admin Store catalog products and physical shipment order management'
)]
class StoreAdminController extends Controller
{
    public function __construct(
        private readonly PointService $pointService,
    ) {}

    // ── Products CRUD ──────────────────────────────────────

    #[OA\Get(
        path: '/api/v1/admin/store/products',
        summary: 'List store products with category and search filters',
        tags: ['Store Admin'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'category', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['book', 'merchandise', 'module'])),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [new OA\Response(response: 200, description: 'Store products retrieved successfully')]
    )]
    public function productIndex(Request $request): JsonResponse
    {
        $query = StoreProduct::query()->withTrashed()->orderByDesc('id');

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('search')) {
            $search = mb_strtolower(trim((string) $request->search));
            $query->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"]);
        }

        return response()->json([
            'success' => true,
            'data' => $query->paginate(20),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/store/products',
        summary: 'Create a store product',
        tags: ['Store Admin'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'price_points', 'stock'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'image_url', type: 'string', nullable: true),
                    new OA\Property(property: 'price_points', type: 'integer'),
                    new OA\Property(property: 'price_cash', type: 'number', nullable: true),
                    new OA\Property(property: 'stock', type: 'integer'),
                    new OA\Property(property: 'is_active', type: 'boolean'),
                    new OA\Property(property: 'category', type: 'string', enum: ['book', 'merchandise', 'module']),
                ]
            )
        ),
        responses: [new OA\Response(response: 201, description: 'Product created')]
    )]
    public function productStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:200',
            'description' => 'nullable|string|max:2000',
            'image_url' => 'nullable|string|max:500',
            'price_points' => 'required|integer|min:0',
            'price_cash' => 'nullable|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'is_active' => 'boolean',
            'category' => 'nullable|string|in:book,merchandise,module',
        ]);

        $validated['slug'] = Str::slug($validated['name']).'-'.Str::random(4);

        $product = StoreProduct::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil ditambahkan.',
            'data' => $product,
        ], 201);
    }

    #[OA\Put(
        path: '/api/v1/admin/store/products/{id}',
        summary: 'Update a store product',
        tags: ['Store Admin'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Product updated')]
    )]
    public function productUpdate(Request $request, int $id): JsonResponse
    {
        $product = StoreProduct::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:200',
            'description' => 'nullable|string|max:2000',
            'image_url' => 'nullable|string|max:500',
            'price_points' => 'sometimes|integer|min:0',
            'price_cash' => 'nullable|numeric|min:0',
            'stock' => 'sometimes|integer|min:0',
            'is_active' => 'boolean',
            'category' => 'nullable|string|in:book,merchandise,module',
        ]);

        $product->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil diperbarui.',
            'data' => $product->fresh(),
        ]);
    }

    #[OA\Delete(
        path: '/api/v1/admin/store/products/{id}',
        summary: 'Soft delete a store product',
        tags: ['Store Admin'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Product deleted')]
    )]
    public function productDestroy(int $id): JsonResponse
    {
        $product = StoreProduct::findOrFail($id);
        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil dihapus.',
        ]);
    }

    // ── Orders Management ──────────────────────────────────

    #[OA\Get(
        path: '/api/v1/admin/store/orders',
        summary: 'List store shipment orders',
        tags: ['Store Admin'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'confirmed', 'shipped', 'completed', 'cancelled'])),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [new OA\Response(response: 200, description: 'Store orders retrieved successfully')]
    )]
    public function orderIndex(Request $request): JsonResponse
    {
        $query = StoreOrder::with(['user:id,name,email', 'items'])->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = mb_strtolower(trim((string) $request->search));
            $like = "%{$search}%";
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(order_number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(shipping_name, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(tracking_number, \'\')) LIKE ?', [$like]);
            });
        }

        return response()->json([
            'success' => true,
            'data' => $query->paginate(20),
        ]);
    }

    #[OA\Patch(
        path: '/api/v1/admin/store/orders/{id}/status',
        summary: 'Update store order shipment status and tracking number (auto-refunds points on cancel)',
        tags: ['Store Admin'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['status'],
                properties: [
                    new OA\Property(property: 'status', type: 'string', enum: ['confirmed', 'shipped', 'completed', 'cancelled']),
                    new OA\Property(property: 'tracking_number', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 200, description: 'Store order status updated')]
    )]
    public function orderUpdateStatus(Request $request, int $id, CheckoutVoucherService $vouchers): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:confirmed,shipped,completed,cancelled',
            'tracking_number' => 'nullable|string|max:100',
        ]);

        $newStatus = $validated['status'];

        $order = DB::transaction(function () use ($id, $newStatus, $validated, $vouchers): ?StoreOrder {
            $order = StoreOrder::with('items.product')->lockForUpdate()->findOrFail($id);
            if (
                $newStatus !== 'cancelled'
                && (float) $order->total_cash > 0
                && $order->payment_status !== 'paid'
            ) {
                return null;
            }

            if ($newStatus === 'cancelled' && $order->status !== 'cancelled') {
                if ($order->payment_method === 'points' && $order->total_points > 0 && $order->user) {
                    $wallet = $this->pointService->getOrCreateWallet($order->user);
                    $this->pointService->refundStorePurchase(
                        $wallet,
                        $order->id,
                        $order->total_points,
                        "Refund poin pesanan Store #{$order->order_number}"
                    );
                }

                foreach ($order->items as $item) {
                    StoreProduct::withTrashed()
                        ->whereKey($item->store_product_id)
                        ->lockForUpdate()
                        ->increment('stock', $item->quantity);
                }
            }

            $order->update([
                'status' => $newStatus,
                'payment_status' => $newStatus === 'cancelled'
                    ? 'cancelled'
                    : $order->payment_status,
                'cancelled_at' => $newStatus === 'cancelled' ? now() : $order->cancelled_at,
                'tracking_number' => $validated['tracking_number'] ?? $order->tracking_number,
                'confirmed_at' => $newStatus === 'confirmed' ? now() : $order->confirmed_at,
            ]);
            if ($newStatus === 'cancelled') {
                $order->paymentAttempts()->where('status', 'pending')->update(['status' => 'cancelled']);
                $vouchers->releaseForOrder($order);
            }

            return $order->fresh(['items']);
        });

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Pembayaran harus lunas sebelum pesanan dapat diproses.',
                'code' => 'STORE_PAYMENT_REQUIRED',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status pesanan berhasil diperbarui.',
            'data' => $order,
        ]);
    }
}
