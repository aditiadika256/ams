<?php

namespace App\Domain\Finance;

use App\Actions\Access\ConfirmPaidOrder;
use App\Exceptions\DomainConflictException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Transaction;
use App\Support\Notification\WhatsAppNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * @OA\Tag(
 *     name="Finance - Transactions",
 *     description="Financial Transaction Management"
 * )
 */
class TransactionController extends Controller
{
    public function __construct(
        private readonly ConfirmPaidOrder $confirmPaidOrder,
        private readonly WalletService $walletService,
        private readonly WhatsAppNotifier $notifier,
    ) {}

    /**
     * @OA\Get(
     *     path="/api/v1/finance/transactions",
     *     tags={"Finance - Transactions"},
     *     summary="List transactions",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="type", in="query", required=false, @OA\Schema(type="string", enum={"income", "expense"})),
     *     @OA\Parameter(name="status", in="query", required=false, @OA\Schema(type="string", enum={"pending", "completed", "cancelled"})),
     *     @OA\Parameter(name="start_date", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="end_date", in="query", required=false, @OA\Schema(type="string", format="date")),
     *     @OA\Response(response=200, description="List of transactions")
     * )
     */
    public function index(Request $request)
    {
        $query = Transaction::query()->with('user:id,name,email');

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }
        
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereBetween('transaction_date', [$request->start_date, $request->end_date]);
        }

        return response()->json($query->latest()->paginate(20));
    }

    /**
     * @OA\Post(
     *     path="/api/v1/finance/transactions",
     *     tags={"Finance - Transactions"},
     *     summary="Create new transaction",
     *     security={{"bearerAuth":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"type", "category", "amount", "transaction_date"},
     *             @OA\Property(property="type", type="string", enum={"income", "expense"}),
     *             @OA\Property(property="category", type="string"),
     *             @OA\Property(property="amount", type="number"),
     *             @OA\Property(property="transaction_date", type="string", format="date"),
     *             @OA\Property(property="description", type="string"),
     *             @OA\Property(property="payment_method", type="string"),
     *             @OA\Property(property="status", type="string", enum={"pending", "completed", "cancelled"})
     *         )
     *     ),
     *     @OA\Response(response=201, description="Transaction created")
     * )
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:income,expense',
            'category' => 'required|string',
            'amount' => 'required|numeric|min:0',
            'transaction_date' => 'required|date',
            'description' => 'nullable|string',
            'payment_method' => 'nullable|string',
            'status' => 'nullable|in:pending,completed,cancelled'
        ]);

        // Generate reference number
        $validated['reference_number'] = 'TRX-' . time() . '-' . rand(100, 999);
        $validated['user_id'] = auth()->id();

        $transaction = Transaction::create($validated);

        return response()->json($transaction, 201);
    }

    /**
     * @OA\Get(
     *     path="/api/v1/finance/transactions/{id}",
     *     tags={"Finance - Transactions"},
     *     summary="Get transaction details",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Transaction details")
     * )
     */
    public function show(Transaction $transaction)
    {
        return response()->json($transaction->load('user'));
    }

    /**
     * @OA\Put(
     *     path="/api/v1/finance/transactions/{id}",
     *     tags={"Finance - Transactions"},
     *     summary="Update transaction",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\RequestBody(
     *         @OA\JsonContent(
     *             @OA\Property(property="category", type="string"),
     *             @OA\Property(property="amount", type="number"),
     *             @OA\Property(property="transaction_date", type="string", format="date"),
     *             @OA\Property(property="description", type="string"),
     *             @OA\Property(property="status", type="string", enum={"pending", "completed", "cancelled"})
     *         )
     *     ),
     *     @OA\Response(response=200, description="Transaction updated"),
     *     @OA\Response(response=409, description="Order-linked transactions must use the approval workflow")
     * )
     */
    public function update(Request $request, Transaction $transaction)
    {
        $this->ensureNotOrderTransaction($transaction);

        $validated = $request->validate([
            'category' => 'sometimes|string',
            'amount' => 'sometimes|numeric|min:0',
            'transaction_date' => 'sometimes|date',
            'description' => 'nullable|string',
            'status' => 'sometimes|in:pending,completed,cancelled'
        ]);

        $transaction->update($validated);

        return response()->json($transaction);
    }

    /**
     * @OA\Delete(
     *     path="/api/v1/finance/transactions/{id}",
     *     tags={"Finance - Transactions"},
     *     summary="Delete transaction",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Transaction deleted"),
     *     @OA\Response(response=409, description="Order-linked transactions cannot be deleted")
     * )
     */
    public function destroy(Transaction $transaction)
    {
        $this->ensureNotOrderTransaction($transaction);

        $transaction->delete();
        return response()->json(['message' => 'Transaction deleted']);
    }

    private function ensureNotOrderTransaction(Transaction $transaction): void
    {
        if ($transaction->related_type === Order::class) {
            throw new DomainConflictException(
                'ORDER_TRANSACTION_REQUIRES_WORKFLOW',
                'Transaksi terkait pesanan hanya dapat diubah melalui workflow persetujuan.'
            );
        }
    }

    /**
     * @OA\Get(
     *     path="/api/v1/finance/transactions/stats/summary",
     *     tags={"Finance - Transactions"},
     *     summary="Get transaction statistics",
     *     security={{"bearerAuth":{}}},
     *     @OA\Response(response=200, description="Transaction statistics")
     * )
     */
    public function stats()
    {
        $income = Transaction::where('type', 'income')->where('status', 'completed')->sum('amount');
        $expense = Transaction::where('type', 'expense')->where('status', 'completed')->sum('amount');
        
        return response()->json([
            'total_income' => $income,
            'total_expense' => $expense,
            'net_profit' => $income - $expense,
            'recent_transactions' => Transaction::latest()->take(5)->get()
        ]);
    }

    /**
     * @OA\Post(
     *     path="/api/v1/admin/transactions/{id}/approve",
     *     tags={"Finance - Transactions"},
     *     summary="Approve transaction by ASD",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Transaction approved and access granted"),
     *     @OA\Response(response=409, description="Order is in a refund state")
     * )
     */
    public function approve(Request $request, int $id)
    {
        $transaction = DB::transaction(function () use ($id): ?Transaction {
            $transaction = Transaction::query()->lockForUpdate()->findOrFail($id);
            if ($transaction->status !== 'pending') {
                return null;
            }

            $order = $this->lockRelatedOrder($transaction);
            if ($order && in_array($order->status, ['paid', 'refund_requested', 'refunded'], true)) {
                throw new DomainConflictException(
                    'ORDER_STATE_CONFLICT',
                    'Transaksi pembayaran tidak dapat disetujui pada status order ini.'
                );
            }

            $transaction->update(['status' => 'completed']);

            if ($order && $order->status !== 'paid') {
                $this->confirmPaidOrder->handle($order, (string) $order->total);
                $this->notifier->sendPaymentReceipt($order);
            }

            return $transaction;
        });

        if ($transaction === null) {
            return response()->json(['message' => 'Transaksi sudah diproses sebelumnya.'], 422);
        }

        $this->notifier->sendTransactionApproval($transaction, true);

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil disetujui dan akses telah aktif.',
            'data' => $transaction->fresh(),
        ]);
    }

    /**
     * @OA\Post(
     *     path="/api/v1/admin/transactions/{id}/reject",
     *     tags={"Finance - Transactions"},
     *     summary="Reject transaction by ASD",
     *     security={{"bearerAuth":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Transaction rejected and refunded if applicable"),
     *     @OA\Response(response=409, description="Order is already paid or in a refund state")
     * )
     */
    public function reject(Request $request, int $id)
    {
        $validated = $request->validate([
            'reason' => 'nullable|string',
        ]);
        $refundToWallet = $request->boolean('refund_to_wallet', true);

        $transaction = DB::transaction(function () use ($id, $validated, $refundToWallet): ?Transaction {
            $transaction = Transaction::query()->lockForUpdate()->findOrFail($id);
            if ($transaction->status !== 'pending') {
                return null;
            }

            $reason = $validated['reason'] ?? 'Ditolak oleh Admin Keuangan';
            $order = $this->lockRelatedOrder($transaction);
            if ($order && in_array($order->status, ['paid', 'refund_requested', 'refunded'], true)) {
                throw new DomainConflictException(
                    'ORDER_STATE_CONFLICT',
                    'Transaksi tidak dapat ditolak setelah order lunas atau refund order diajukan.'
                );
            }

            $transaction->update([
                'status' => 'cancelled',
                'description' => $transaction->description . " (Ditolak: {$reason})",
            ]);

            if ($order) {
                $order->update(['status' => 'cancelled']);
                if ($refundToWallet && (float) $transaction->amount > 0) {
                    $this->walletService->refundOrderToWallet($order, $reason);
                }
            }

            return $transaction;
        });

        if ($transaction === null) {
            return response()->json(['message' => 'Transaksi sudah diproses sebelumnya.'], 422);
        }

        $this->notifier->sendTransactionApproval($transaction, false);

        return response()->json([
            'success' => true,
            'message' => 'Transaksi berhasil ditolak dan dana dikembalikan ke dompet jika relevan.',
            'data' => $transaction->fresh(),
        ]);
    }

    private function lockRelatedOrder(Transaction $transaction): ?Order
    {
        if (! $transaction->related_id || $transaction->related_type !== Order::class) {
            return null;
        }

        $order = Order::query()->lockForUpdate()->find($transaction->related_id);
        if (! $order) {
            throw new DomainConflictException(
                'RELATED_ORDER_NOT_FOUND',
                'Order terkait transaksi tidak ditemukan.'
            );
        }

        return $order;
    }
}

