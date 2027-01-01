<?php

namespace App\Domain\Sales;

use App\Actions\Access\ConfirmPaidOrder;
use App\Actions\Orders\CreateOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\OrderIndexRequest;
use App\Http\Requests\Sales\OrderStoreRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Orders',
    description: 'Sales orders endpoints'
)]
class OrderController extends Controller
{
    #[OA\Get(
        path: '/api/v1/orders',
        summary: 'List authenticated user orders',
        tags: ['Orders'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\QueryParameter(name: 'status', description: 'Filter status (pending|paid|refund_requested|refunded|expired|failed)', required: false, schema: new OA\Schema(type: 'string')),
            new OA\QueryParameter(name: 'page', required: false, schema: new OA\Schema(type: 'integer', format: 'int32')),
            new OA\QueryParameter(name: 'per_page', required: false, schema: new OA\Schema(type: 'integer', format: 'int32')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Orders list'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(OrderIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $user = $request->user();

        $query = Order::query()
            ->forUser($user->id)
            ->with('items');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $perPage = $filters['per_page'] ?? 15;

        $orders = $query
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return $this->successResponse(
            OrderResource::collection($orders),
            'Orders retrieved successfully'
        );
    }

    #[OA\Get(
        path: '/api/v1/orders/{id}',
        summary: 'Get order detail for authenticated user',
        tags: ['Orders'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\PathParameter(name: 'id', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Order detail'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Order not found'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function show(Request $request, Order $order): JsonResponse
    {
        $user = $request->user();

        if ($order->user_id !== $user->id) {
            return $this->forbiddenResponse('You are not allowed to view this order');
        }

        $order->load('items');

        return $this->successResponse(
            new OrderResource($order),
            'Order retrieved successfully'
        );
    }

    #[OA\Post(
        path: '/api/v1/orders',
        summary: 'Create new order for authenticated user',
        tags: ['Orders'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['programs'],
                properties: [
                    new OA\Property(
                        property: 'programs',
                        type: 'array',
                        items: new OA\Items(
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'id', type: 'integer', example: 1),
                                new OA\Property(property: 'quantity', type: 'integer', example: 1),
                            ]
                        )
                    ),
                    new OA\Property(property: 'payment_provider', type: 'string', example: 'midtrans'),
                    new OA\Property(property: 'payment_reference', type: 'string', example: 'INV-2025-0001'),
                    new OA\Property(property: 'meta', type: 'object'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Order created'),
            new OA\Response(response: 422, description: 'Validation or program error'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function store(OrderStoreRequest $request, CreateOrder $action): JsonResponse
    {
        $order = $action->handle($request->validated(), $request->user());

        return $this->createdResponse(
            new OrderResource($order),
            'Order created successfully'
        );
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $failure = DB::transaction(function () use ($request, $order): ?JsonResponse {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->user_id !== $request->user()->id) {
                return $this->forbiddenResponse('You are not allowed to change this order');
            }

            if ($lockedOrder->status !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => 'Pesanan tidak dapat dibatalkan pada status ini.',
                    'data' => null,
                ], 409);
            }

            $validated = $request->validate([
                'reason' => 'nullable|string|max:255',
            ]);

            $lockedOrder->update([
                'status' => 'cancelled',
                'meta' => array_merge($lockedOrder->meta ?? [], [
                    'cancelled_at' => now()->toIso8601String(),
                    'cancel_reason' => $validated['reason'] ?? null,
                ]),
            ]);

            return null;
        });

        if ($failure !== null) {
            return $failure;
        }

        return $this->successResponse(
            new OrderResource($order->fresh('items')),
            'Order cancelled successfully'
        );
    }

    public function refund(Request $request, Order $order): JsonResponse
    {
        $failure = DB::transaction(function () use ($request, $order): ?JsonResponse {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->user_id !== $request->user()->id) {
                return $this->forbiddenResponse('You are not allowed to change this order');
            }

            if (
                $lockedOrder->status !== 'paid'
                || ($lockedOrder->meta['refund_requested_at'] ?? null)
                || ($lockedOrder->meta['refunded_at'] ?? null)
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pesanan tidak memenuhi syarat refund.',
                    'data' => null,
                ], 409);
            }

            $validated = $request->validate([
                'reason' => 'required|string|max:255',
            ]);

            $lockedOrder->update([
                'status' => 'refund_requested',
                'meta' => array_merge($lockedOrder->meta ?? [], [
                    'refund_requested_at' => now()->toIso8601String(),
                    'refund_reason' => $validated['reason'],
                ]),
            ]);

            return null;
        });

        if ($failure !== null) {
            return $failure;
        }

        return $this->successResponse(
            new OrderResource($order->fresh('items')),
            'Refund request submitted successfully'
        );
    }

    #[OA\Get(
        path: '/api/v1/finance/orders',
        summary: 'Admin list all student program orders with status and search filters',
        tags: ['Orders'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\QueryParameter(name: 'status', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'paid', 'refund_requested', 'refunded', 'failed', 'expired'])),
            new OA\QueryParameter(name: 'search', required: false, schema: new OA\Schema(type: 'string')),
            new OA\QueryParameter(name: 'page', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\QueryParameter(name: 'per_page', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Admin orders retrieved successfully'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function adminIndex(Request $request): JsonResponse
    {
        $query = Order::query()
            ->with(['user:id,name,email', 'items']);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('search')) {
            $search = mb_strtolower(trim((string) $request->query('search')));
            $like = "%{$search}%";
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(COALESCE(payment_reference, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('CAST(id AS TEXT) LIKE ?', [$like])
                    ->orWhereHas('user', function ($uq) use ($like) {
                        $uq->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                    });
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $orders = $query->orderByDesc('created_at')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Orders retrieved successfully',
            'data' => OrderResource::collection($orders->items()),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/finance/orders/{id}/confirm',
        summary: 'Confirm pending order as paid and grant program access',
        tags: ['Orders'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Order confirmed and access granted'),
            new OA\Response(response: 422, description: 'Order already paid or invalid state'),
            new OA\Response(response: 409, description: 'Order state changed before confirmation'),
        ]
    )]
    public function adminConfirmPaid(int $id, ConfirmPaidOrder $action): JsonResponse
    {
        $order = Order::query()->findOrFail($id);

        if (in_array($order->status, ['paid', 'refund_requested', 'refunded'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Order lunas atau sedang dalam proses refund tidak dapat dikonfirmasi ulang.',
            ], 422);
        }

        $confirmed = $action->handle($order, (string) $order->total);

        if ($confirmed->status !== 'paid') {
            return response()->json([
                'success' => false,
                'message' => 'Status order berubah sebelum konfirmasi dapat diselesaikan.',
            ], 409);
        }

        return $this->successResponse(
            new OrderResource($confirmed->load(['user:id,name,email', 'items'])),
            'Order berhasil dikonfirmasi lunas dan akses program diaktifkan.'
        );
    }

    #[OA\Patch(
        path: '/api/v1/finance/orders/{id}/status',
        summary: 'Update pending/unpaid order status (failed, expired, pending)',
        tags: ['Orders'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['status'],
                properties: [
                    new OA\Property(property: 'status', type: 'string', enum: ['pending', 'failed', 'expired']),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Order status updated'),
            new OA\Response(response: 422, description: 'Paid or refund requests cannot be reverted'),
            new OA\Response(response: 409, description: 'Order state changed before update'),
        ]
    )]
    public function adminUpdateStatus(Request $request, int $id, ConfirmPaidOrder $action): JsonResponse
    {
        $order = Order::query()->findOrFail($id);

        if (in_array($order->status, ['paid', 'refund_requested', 'refunded'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Status order lunas atau dalam proses refund tidak dapat diubah.',
            ], 422);
        }

        $validated = $request->validate([
            'status' => 'required|string|in:pending,failed,expired',
        ]);

        $updated = $action->mark($order, $validated['status']);

        if ($updated->status !== $validated['status']) {
            return response()->json([
                'success' => false,
                'message' => 'Status order berubah sebelum pembaruan dapat diselesaikan.',
            ], 409);
        }

        return $this->successResponse(
            new OrderResource($updated->load(['user:id,name,email', 'items'])),
            'Status order berhasil diperbarui.'
        );
    }
}
