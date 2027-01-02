<?php

namespace App\Actions\Access;

use App\Exceptions\DomainConflictException;
use App\Models\EnrollmentInstallmentTracker;
use App\Models\OrderItem;
use App\Models\ProgramAccess;
use App\Support\Money;
use Carbon\CarbonInterface;

class ProvisionInstallmentTrackers
{
    public function handle(ProgramAccess $access, OrderItem $item, CarbonInterface $confirmedAt): void
    {
        if (($item->snapshot['payment_mode'] ?? 'full') !== 'installment') {
            return;
        }

        $terms = $item->snapshot['installment_terms'] ?? [];
        if ($terms === [] || Money::normalize((string) ($terms[0]['amount_due'] ?? '0')) !== Money::normalize((string) $item->unit_price)) {
            throw new DomainConflictException(
                'INSTALLMENT_ORDER_SNAPSHOT_INVALID',
                'Snapshot cicilan Order tidak valid.',
                ['order_item_id' => $item->id],
            );
        }

        foreach ($terms as $index => $term) {
            $amountDue = Money::normalize((string) ($term['amount_due'] ?? '0'));
            if ((int) ($term['term_number'] ?? 0) !== $index + 1
                || (int) ($term['program_installment_id'] ?? 0) < 1
                || preg_match('/^(?:0|[1-9]\d*)\.\d{2}$/D', $amountDue) !== 1
                || $amountDue === '0.00') {
                throw new DomainConflictException(
                    'INSTALLMENT_ORDER_SNAPSHOT_INVALID',
                    'Snapshot termin Order tidak lengkap atau tidak berurutan.',
                    ['order_item_id' => $item->id],
                );
            }

            $tracker = EnrollmentInstallmentTracker::query()
                ->where('program_access_id', $access->id)
                ->where('program_installment_id', $term['program_installment_id'])
                ->lockForUpdate()
                ->first();

            if ($tracker !== null) {
                continue;
            }

            $isFirstTerm = $index === 0;
            EnrollmentInstallmentTracker::query()->create([
                'program_access_id' => $access->id,
                'program_installment_id' => $term['program_installment_id'],
                'status' => $isFirstTerm ? 'paid' : 'pending',
                'due_date' => $confirmedAt->copy()->addDays((int) $term['due_days_offset']),
                'paid_at' => $isFirstTerm ? $confirmedAt : null,
                'amount_due' => $amountDue,
                'term_number_snapshot' => $term['term_number'],
                'title_snapshot' => $term['title'] ?? null,
                'amount_paid' => $isFirstTerm ? $amountDue : '0.00',
                'session_quota_unlock' => $term['session_quota_unlock'] ?? 0,
                'row_status' => 1,
            ]);
        }
    }
}
