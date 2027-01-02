<?php

namespace App\Domain\Gamification;

use App\Models\ExamAttempt;
use App\Models\Order;
use App\Models\PointBurnPolicy;
use App\Models\PointTransaction;
use App\Models\PointTransactionAllocation;
use App\Models\PointWallet;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class PointService
{
    /**
     * Get or create the user's point wallet.
     */
    public function getOrCreateWallet(User $user): PointWallet
    {
        return PointWallet::firstOrCreate(
            ['user_id' => $user->id],
            ['balance' => 0, 'total_earned' => 0, 'total_spent' => 0]
        );
    }

    /**
     * Earn points — credits the point wallet with lockForUpdate.
     */
    public function earn(
        PointWallet $wallet,
        int $amount,
        string $sourceType,
        ?string $sourceId = null,
        string $description = 'Poin diterima'
    ): PointTransaction {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Jumlah poin harus lebih besar dari nol.']);
        }

        return DB::transaction(function () use ($wallet, $amount, $sourceType, $sourceId, $description) {
            $locked = PointWallet::query()->lockForUpdate()->findOrFail($wallet->id);
            $this->initializeWalletAllocations($locked);
            $this->expireWalletLocked($locked, now());

            if ($sourceId !== null) {
                $existing = PointTransaction::query()
                    ->where('point_wallet_id', $locked->id)
                    ->where('type', 'earn')
                    ->where('source_type', $sourceType)
                    ->where('source_id', $sourceId)
                    ->first();

                if ($existing) {
                    return $existing;
                }
            }

            $newBalance = $locked->balance + $amount;
            $locked->update([
                'balance' => $newBalance,
                'total_earned' => $locked->total_earned + $amount,
            ]);

            return PointTransaction::create([
                'point_wallet_id' => $locked->id,
                'type' => 'earn',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'description' => $description,
                'expires_at' => now()->addDays(PointBurnPolicy::global()->expiry_days),
            ]);
        });
    }

    /**
     * Spend points — debits the point wallet with lockForUpdate and balance validation.
     */
    public function spend(
        PointWallet $wallet,
        int $amount,
        string $sourceType,
        ?string $sourceId = null,
        string $description = 'Poin digunakan'
    ): PointTransaction {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Jumlah poin harus lebih besar dari nol.']);
        }

        return DB::transaction(function () use ($wallet, $amount, $sourceType, $sourceId, $description) {
            $locked = PointWallet::query()->lockForUpdate()->findOrFail($wallet->id);
            $this->initializeWalletAllocations($locked);
            $now = now();
            $this->expireWalletLocked($locked, $now);

            if ($locked->balance < $amount) {
                throw ValidationException::withMessages([
                    'points' => "Saldo poin tidak mencukupi. Tersedia: {$locked->balance}, dibutuhkan: {$amount}.",
                ]);
            }

            $newBalance = $locked->balance - $amount;
            $locked->update([
                'balance' => $newBalance,
                'total_spent' => $locked->total_spent + $amount,
            ]);

            $transaction = PointTransaction::create([
                'point_wallet_id' => $locked->id,
                'type' => 'spend',
                'amount' => $amount,
                'balance_after' => $newBalance,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'description' => $description,
            ]);

            $unallocated = $amount;
            $earnedTransactions = PointTransaction::query()
                ->where('point_wallet_id', $locked->id)
                ->where('type', 'earn')
                ->where(function ($query) use ($now) {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->withSum('consumptions', 'amount')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();

            foreach ($earnedTransactions as $earnedTransaction) {
                $available = $earnedTransaction->amount - (int) $earnedTransaction->consumptions_sum_amount;
                if ($available <= 0) {
                    continue;
                }

                $allocated = min($available, $unallocated);
                PointTransactionAllocation::create([
                    'transaction_id' => $transaction->id,
                    'earned_transaction_id' => $earnedTransaction->id,
                    'amount' => $allocated,
                ]);
                $unallocated -= $allocated;

                if ($unallocated === 0) {
                    break;
                }
            }

            if ($unallocated > 0) {
                throw new LogicException('Point wallet balance exceeds its unexpired earn lots.');
            }

            return $transaction;
        });
    }

    /**
     * Refund points back to the wallet (e.g., cancelled store order).
     */
    public function refund(
        PointWallet $wallet,
        int $amount,
        string $sourceType,
        ?string $sourceId = null,
        string $description = 'Refund poin'
    ): PointTransaction {
        return $this->earn($wallet, $amount, $sourceType, $sourceId, $description);
    }

    public function refundStorePurchase(
        PointWallet $wallet,
        int $orderId,
        int $amount,
        string $description
    ): void {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Jumlah poin harus lebih besar dari nol.']);
        }

        DB::transaction(function () use ($wallet, $orderId, $amount, $description): void {
            $locked = PointWallet::query()->lockForUpdate()->findOrFail($wallet->id);
            $this->initializeWalletAllocations($locked);
            $sourceId = (string) $orderId;

            if (PointTransaction::query()
                ->where('point_wallet_id', $locked->id)
                ->where('type', 'earn')
                ->where('source_type', 'store_refund')
                ->where('source_id', $sourceId)
                ->exists()) {
                return;
            }

            $spend = PointTransaction::query()
                ->where('point_wallet_id', $locked->id)
                ->where('type', 'spend')
                ->where('source_type', 'store_purchase')
                ->where('source_id', $sourceId)
                ->first();

            if ($spend) {
                $allocations = PointTransactionAllocation::query()
                    ->with('earnedTransaction')
                    ->where('transaction_id', $spend->id)
                    ->get();

                if ($allocations->sum('amount') !== $amount) {
                    throw new LogicException('Store refund amount does not match the original point spend.');
                }

                foreach ($allocations as $allocation) {
                    $this->creditRefundLot(
                        $locked,
                        $allocation->amount,
                        $sourceId,
                        $description,
                        $allocation->earnedTransaction->expires_at
                    );
                }
            } else {
                // Legacy store purchases had no order ID on their spend transaction and no expiry policy.
                $this->creditRefundLot($locked, $amount, $sourceId, $description, null);
            }

            $this->expireWalletLocked($locked, now());
        });
    }

    public function expireDuePointsForWallet(PointWallet $wallet): int
    {
        return DB::transaction(function () use ($wallet): int {
            $locked = PointWallet::query()->lockForUpdate()->findOrFail($wallet->id);
            $this->initializeWalletAllocations($locked);

            return $this->expireWalletLocked($locked, now());
        });
    }

    private function initializeWalletAllocations(PointWallet $wallet): void
    {
        if ($wallet->allocations_initialized_at !== null) {
            return;
        }

        $lots = [];
        $fifoLotIds = [];
        $fifoIndex = 0;
        $pendingAllocations = [];
        $timestamp = now();
        $transactions = PointTransaction::query()
            ->where('point_wallet_id', $wallet->id)
            ->whereIn('type', ['earn', 'spend', 'expire'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->cursor();

        foreach ($transactions as $transaction) {
            if ($transaction->type === 'earn') {
                $lots[$transaction->id] = [
                    'remaining' => $transaction->amount,
                ];
                $fifoLotIds[] = $transaction->id;

                continue;
            }

            if ($transaction->type === 'expire') {
                $earnedId = (int) $transaction->source_id;
                if (! isset($lots[$earnedId]) || $lots[$earnedId]['remaining'] < $transaction->amount) {
                    throw new LogicException('Historical point expiration exceeds its earn lot.');
                }

                $lots[$earnedId]['remaining'] -= $transaction->amount;
                $pendingAllocations[] = [
                    'transaction_id' => $transaction->id,
                    'earned_transaction_id' => $earnedId,
                    'amount' => $transaction->amount,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];

                continue;
            }

            $unallocated = $transaction->amount;
            while ($unallocated > 0) {
                while (isset($fifoLotIds[$fifoIndex]) && $lots[$fifoLotIds[$fifoIndex]]['remaining'] === 0) {
                    $fifoIndex++;
                }

                if (! isset($fifoLotIds[$fifoIndex])) {
                    throw new LogicException('Historical point spending exceeds earned points.');
                }

                $earnedId = $fifoLotIds[$fifoIndex];
                $allocated = min($lots[$earnedId]['remaining'], $unallocated);
                $lots[$earnedId]['remaining'] -= $allocated;
                $unallocated -= $allocated;
                $pendingAllocations[] = [
                    'transaction_id' => $transaction->id,
                    'earned_transaction_id' => $earnedId,
                    'amount' => $allocated,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];

                if (count($pendingAllocations) === 500) {
                    PointTransactionAllocation::query()->insert($pendingAllocations);
                    $pendingAllocations = [];
                }
            }
        }

        if ($pendingAllocations !== []) {
            PointTransactionAllocation::query()->insert($pendingAllocations);
        }

        $wallet->update(['allocations_initialized_at' => $timestamp]);
    }

    private function creditRefundLot(
        PointWallet $wallet,
        int $amount,
        string $orderId,
        string $description,
        ?CarbonInterface $expiresAt
    ): void {
        $newBalance = $wallet->balance + $amount;
        $wallet->update([
            'balance' => $newBalance,
            'total_earned' => $wallet->total_earned + $amount,
        ]);

        PointTransaction::create([
            'point_wallet_id' => $wallet->id,
            'type' => 'earn',
            'amount' => $amount,
            'balance_after' => $newBalance,
            'source_type' => 'store_refund',
            'source_id' => $orderId,
            'description' => $description,
            'expires_at' => $expiresAt,
        ]);
    }

    private function expireWalletLocked(PointWallet $wallet, CarbonInterface $now): int
    {
        $earnedTransactions = PointTransaction::query()
            ->where('point_wallet_id', $wallet->id)
            ->where('type', 'earn')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->withSum('consumptions', 'amount')
            ->orderBy('expires_at')
            ->orderBy('id')
            ->get();
        $expiredTotal = 0;

        foreach ($earnedTransactions as $earnedTransaction) {
            $remaining = $earnedTransaction->amount - (int) $earnedTransaction->consumptions_sum_amount;
            if ($remaining <= 0) {
                continue;
            }

            if ($wallet->balance < $remaining) {
                throw new LogicException('Point wallet balance is lower than its unspent expired lots.');
            }

            $newBalance = $wallet->balance - $remaining;
            $wallet->update(['balance' => $newBalance]);
            $expiration = PointTransaction::create([
                'point_wallet_id' => $wallet->id,
                'type' => 'expire',
                'amount' => $remaining,
                'balance_after' => $newBalance,
                'source_type' => 'point_expiry',
                'source_id' => (string) $earnedTransaction->id,
                'description' => "Poin dari transaksi #{$earnedTransaction->id} telah kedaluwarsa.",
            ]);
            PointTransactionAllocation::create([
                'transaction_id' => $expiration->id,
                'earned_transaction_id' => $earnedTransaction->id,
                'amount' => $remaining,
            ]);
            $expiredTotal += $remaining;
        }

        return $expiredTotal;
    }

    // ──────────────────────────────────────────────────────────────
    // Award hooks — called from existing controllers
    // ──────────────────────────────────────────────────────────────

    /**
     * Award points when a student passes CBT exam.
     * Rule: passing grade met → 50 points per exam.
     */
    public function awardCbtAchievement(User $user, ExamAttempt $attempt): void
    {
        $score = (float) ($attempt->score_total ?? 0);
        $isPassed = ($attempt->is_passed ?? false) || $score >= 60;
        if (! $isPassed) {
            return;
        }

        // Prevent duplicate award for same attempt
        $alreadyAwarded = PointTransaction::whereHas('pointWallet', fn ($q) => $q->where('user_id', $user->id))
            ->where('source_type', 'cbt_achievement')
            ->where('source_id', (string) $attempt->id)
            ->exists();

        if ($alreadyAwarded) {
            return;
        }

        $wallet = $this->getOrCreateWallet($user);
        $points = 50; // Standard CBT pass reward
        $packageName = $attempt->session?->package?->name ?? 'Ujian';

        $this->earn(
            $wallet,
            $points,
            'cbt_achievement',
            (string) $attempt->id,
            "Bonus kelulusan TryOut: {$packageName} (Skor: {$score})"
        );
    }

    /**
     * Award points for perfect attendance on a session.
     * Called after mentor locks attendance — awards to each present student.
     */
    public function awardAttendancePerfect(User $user, int $sessionId): void
    {
        // Prevent duplicate
        $alreadyAwarded = PointTransaction::whereHas('pointWallet', fn ($q) => $q->where('user_id', $user->id))
            ->where('source_type', 'attendance_perfect')
            ->where('source_id', (string) $sessionId)
            ->exists();

        if ($alreadyAwarded) {
            return;
        }

        $wallet = $this->getOrCreateWallet($user);
        $points = 10; // Standard attendance reward

        $this->earn(
            $wallet,
            $points,
            'attendance_perfect',
            (string) $sessionId,
            "Bonus kehadiran sesi kelas #{$sessionId}"
        );
    }

    /**
     * Award cashback points on program purchase.
     * Default: 5% of order total converted to points (1 poin = Rp100).
     */
    public function awardCashbackPurchase(User $user, Order $order): void
    {
        // Prevent duplicate
        $alreadyAwarded = PointTransaction::whereHas('pointWallet', fn ($q) => $q->where('user_id', $user->id))
            ->where('source_type', 'cashback')
            ->where('source_id', (string) $order->id)
            ->exists();

        if ($alreadyAwarded) {
            return;
        }

        $ratio = 100; // 1 poin = Rp100 (default)
        $cashbackPercent = 5; // 5% cashback
        $cashbackAmount = (float) $order->total * ($cashbackPercent / 100);
        $points = max(1, (int) round($cashbackAmount / $ratio));

        $wallet = $this->getOrCreateWallet($user);
        $this->earn(
            $wallet,
            $points,
            'cashback',
            (string) $order->id,
            "Cashback {$cashbackPercent}% pembelian program (Order #{$order->id})"
        );
    }
}
