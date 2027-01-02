<?php

namespace App\Domain\Workspace;

use App\Domain\Finance\WalletService;
use App\Enums\WalletTransactionType;
use App\Enums\WalletType;
use App\Exceptions\DomainConflictException;
use App\Models\EnrollmentInstallmentTracker;
use App\Models\Mentor;
use App\Models\MentorSchedule;
use App\Models\PlatformWallet;
use App\Models\PlatformWalletTransaction;
use App\Models\ProgramAccess;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletHold;
use App\Models\WalletTransaction;
use App\Models\WorkspaceBookingRequest;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkspaceBookingService
{
    private const ACTIVE_STATUSES = [
        'PENDING_ADMIN_REVIEW',
        'PENDING_MENTOR_CONFIRMATION',
        'BOOKED',
    ];

    public function __construct(
        private readonly WalletService $walletService,
    ) {}

    public function quotaSummaries(User $student): Collection
    {
        $accesses = ProgramAccess::query()
            ->active()
            ->notArchived()
            ->where('user_id', $student->id)
            ->with([
                'program:id,name,slug',
                'program.programComponents.definition:id,code',
                'installmentTrackers.installment:id,term_number,title,amount',
                'batch.sessions:id,program_batch_id,status',
            ])
            ->latest()
            ->get();

        $bookingCounts = WorkspaceBookingRequest::query()
            ->whereIn('program_access_id', $accesses->pluck('id'))
            ->selectRaw(
                'program_access_id, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS used_sessions, SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END) AS reserved_sessions',
                ['COMPLETED', ...self::ACTIVE_STATUSES]
            )
            ->groupBy('program_access_id')
            ->get()
            ->keyBy('program_access_id');

        return $accesses->map(
            fn (ProgramAccess $access): array => $this->quotaSummary($access, $bookingCounts->get($access->id))
        );
    }

    public function create(User $student, array $data): WorkspaceBookingRequest
    {
        $this->walletService->verifyPin($student, $data['pin']);
        $this->walletService->getOrCreateWallet($student, WalletType::Student);

        return DB::transaction(function () use ($student, $data): WorkspaceBookingRequest {
            User::query()->lockForUpdate()->findOrFail($student->id);
            $access = ProgramAccess::query()
                ->active()
                ->notArchived()
                ->where('user_id', $student->id)
                ->whereKey($data['program_access_id'])
                ->lockForUpdate()
                ->with([
                    'program:id,name,slug',
                    'program.programComponents.definition:id,code',
                    'installmentTrackers.installment:id,term_number,title,amount',
                    'batch.sessions:id,program_batch_id,status',
                ])
                ->firstOrFail();
            $quota = $this->quotaSummary($access, $this->bookingCountsForAccess($access->id));

            if (! $quota['has_schedule_component']) {
                throw ValidationException::withMessages([
                    'program_access_id' => 'Program ini tidak memiliki komponen jadwal mentoring.',
                ]);
            }
            if ($quota['remaining_unlocked'] < 1) {
                throw new DomainConflictException(
                    'BOOKING_QUOTA_EXHAUSTED',
                    'Kuota sesi yang sudah terbuka tidak mencukupi untuk pengajuan ini.'
                );
            }

            $slot = null;
            if ($data['source_flow'] === 'MENTOR_SLOT') {
                $slot = MentorSchedule::query()
                    ->where('row_status', 1)
                    ->whereKey($data['available_time_id'])
                    ->lockForUpdate()
                    ->with(['mentor.user:id,name', 'physicalRoom:id,room_name'])
                    ->firstOrFail();

                if ($slot->slot_status !== 'available' || $slot->start_time->lte(now())) {
                    throw new DomainConflictException('MENTOR_SLOT_UNAVAILABLE', 'Slot mentor sudah tidak tersedia.');
                }

                if (! $slot->mentor || ! $slot->mentor->is_active || ! $slot->mentor->user) {
                    throw new DomainConflictException('MENTOR_NOT_AVAILABLE', 'Mentor untuk slot ini tidak aktif.');
                }
            }

            $mentorId = $slot?->mentor?->user_id ?? ($data['mentor_id'] ?? null);
            if ($mentorId !== null) {
                $mentor = Mentor::query()
                    ->where('user_id', $mentorId)
                    ->lockForUpdate()
                    ->first();
                if (! $mentor?->is_active) {
                    throw ValidationException::withMessages(['mentor_id' => 'Mentor yang dipilih tidak aktif.']);
                }
            }

            [$startsAt, $endsAt, $schedule] = $this->bookingSchedule($data, $slot);
            $this->assertNoScheduleOverlap($student->id, $mentorId, $startsAt, $endsAt);
            $fee = round((float) $data['student_offered_fee'], 2);

            $booking = WorkspaceBookingRequest::create([
                'user_id' => $student->id,
                'mentor_id' => $mentorId,
                'source_flow' => $data['source_flow'],
                'program_access_id' => $access->id,
                'available_time_id' => $slot?->id,
                'subject' => $data['topic'],
                'topic' => $data['topic'],
                'notes' => $data['student_note'] ?? null,
                'student_note' => $data['student_note'] ?? null,
                'status' => 'PENDING_ADMIN_REVIEW',
                'requested_date' => $schedule['date'],
                'start_time' => $schedule['start_time'],
                'end_time' => $schedule['end_time'],
                'mode' => $schedule['mode'],
                'location' => $schedule['location'],
                'student_offered_fee' => $fee,
                'scheduled_start' => $startsAt,
                'scheduled_end' => $endsAt,
            ]);

            $wallet = Wallet::query()
                ->where('user_id', $student->id)
                ->where('type', WalletType::Student->value)
                ->lockForUpdate()
                ->firstOrFail();
            $balance = (float) $wallet->balance;

            if ($balance < $fee) {
                throw new DomainConflictException(
                    'INSUFFICIENT_WALLET_BALANCE',
                    'Saldo dompet tidak mencukupi untuk menahan biaya booking.'
                );
            }

            $newBalance = round($balance - $fee, 2);
            $wallet->update([
                'balance' => $newBalance,
                'pending_balance' => round((float) $wallet->pending_balance + $fee, 2),
            ]);

            $hold = WalletHold::create([
                'user_id' => $student->id,
                'wallet_id' => $wallet->id,
                'amount' => $fee,
                'reason' => "Escrow booking #{$booking->id}",
                'release_condition' => 'Dilepas saat ditolak/dibatalkan atau diselesaikan setelah sesi selesai',
                'status' => 'held',
                'row_status' => 1,
            ]);

            WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'type' => WalletTransactionType::Debit,
                'amount' => $fee,
                'balance_after' => $newBalance,
                'reference_type' => WorkspaceBookingRequest::class,
                'reference_id' => (string) $booking->id,
                'description' => "Penahanan escrow booking #{$booking->id}",
            ]);

            $booking->update(['wallet_hold_id' => $hold->id]);
            $slot?->update(['slot_status' => 'booked']);

            return $this->loadBooking($booking);
        });
    }

    public function cancel(User $student, int $id): WorkspaceBookingRequest
    {
        return DB::transaction(function () use ($student, $id): WorkspaceBookingRequest {
            $booking = WorkspaceBookingRequest::query()
                ->where('user_id', $student->id)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($booking->status === 'pending') {
                $booking->update(['status' => 'cancelled', 'cancelled_at' => now()]);

                return $this->loadBooking($booking);
            }

            if (! in_array($booking->status, ['PENDING_ADMIN_REVIEW', 'PENDING_MENTOR_CONFIRMATION'], true)) {
                throw new DomainConflictException('BOOKING_NOT_CANCELLABLE', 'Booking tidak dapat dibatalkan pada status ini.');
            }

            $this->releaseEscrow($booking);
            $this->releaseSlot($booking);
            $booking->update(['status' => 'CANCELLED', 'cancelled_at' => now()]);

            return $this->loadBooking($booking);
        });
    }

    public function review(User $admin, int $id, array $data): WorkspaceBookingRequest
    {
        return DB::transaction(function () use ($admin, $id, $data): WorkspaceBookingRequest {
            $booking = WorkspaceBookingRequest::query()->lockForUpdate()->findOrFail($id);

            if ($booking->status === 'pending') {
                $payload = $booking->payload ?? [];
                $payload['mentor_fee'] = $data['mentor_fee'] ?? null;
                $booking->update([
                    'mentor_id' => $data['mentor_id'] ?? $booking->mentor_id,
                    'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                    'admin_note' => $data['admin_note'] ?? null,
                    'admin_reviewed_by' => $admin->id,
                    'payload' => $payload,
                    'reviewed_at' => now(),
                ]);

                return $booking->fresh(['user:id,name,email', 'mentor:id,name,email']);
            }

            if ($booking->status !== 'PENDING_ADMIN_REVIEW') {
                throw new DomainConflictException('BOOKING_ALREADY_REVIEWED', 'Pengajuan booking sudah ditinjau.');
            }

            if ($data['decision'] === 'reject') {
                $this->releaseEscrow($booking);
                $this->releaseSlot($booking);
                $booking->update([
                    'status' => 'REJECTED_BY_ADMIN',
                    'admin_note' => $data['admin_note'] ?? null,
                    'admin_reviewed_by' => $admin->id,
                    'reviewed_at' => now(),
                ]);

                return $this->loadBooking($booking);
            }

            $mentorId = $data['mentor_id'] ?? null;
            if ($mentorId === null) {
                throw ValidationException::withMessages([
                    'mentor_id' => 'Pilih mentor aktif untuk menyetujui booking.',
                ]);
            }

            $mentor = Mentor::query()
                ->where('user_id', $mentorId)
                ->lockForUpdate()
                ->first();
            if (! $mentor?->is_active) {
                throw ValidationException::withMessages(['mentor_id' => 'Pilih mentor aktif untuk menyetujui booking.']);
            }
            if ($booking->source_flow === 'MENTOR_SLOT' && $booking->mentor_id !== $mentorId) {
                throw ValidationException::withMessages([
                    'mentor_id' => 'Slot mentor yang dipilih tidak dapat dialihkan ke mentor lain.',
                ]);
            }
            $this->assertNoScheduleOverlap(
                $booking->user_id,
                $mentor->user_id,
                $booking->scheduled_start,
                $booking->scheduled_end,
                $booking->id
            );

            $studentFee = round((float) ($data['student_fee'] ?? $booking->student_offered_fee), 2);
            $mentorFee = round((float) ($data['mentor_fee'] ?? 0), 2);
            if ($studentFee <= 0 || $studentFee > (float) $booking->student_offered_fee) {
                throw ValidationException::withMessages([
                    'student_fee' => 'Biaya final harus positif dan tidak boleh melebihi tawaran Student.',
                ]);
            }
            if ($mentorFee < 0 || $mentorFee > $studentFee) {
                throw ValidationException::withMessages([
                    'mentor_fee' => 'Honor Mentor tidak boleh melebihi biaya final Student.',
                ]);
            }

            $this->adjustEscrow($booking, $studentFee);
            $booking->update([
                'mentor_id' => $mentor->user_id,
                'admin_approved_student_fee' => $studentFee,
                'mentor_fee' => $mentorFee,
                'platform_margin' => round($studentFee - $mentorFee, 2),
                'status' => 'PENDING_MENTOR_CONFIRMATION',
                'admin_note' => $data['admin_note'] ?? null,
                'admin_reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            return $this->loadBooking($booking);
        });
    }

    public function respond(User $mentorUser, int $id, array $data): WorkspaceBookingRequest
    {
        return DB::transaction(function () use ($mentorUser, $id, $data): WorkspaceBookingRequest {
            $booking = WorkspaceBookingRequest::query()
                ->where('mentor_id', $mentorUser->id)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($booking->status === 'pending') {
                $booking->update([
                    'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                    'mentor_note' => $data['mentor_note'] ?? null,
                    'reviewed_at' => now(),
                ]);

                return $this->loadBooking($booking);
            }

            if ($booking->status !== 'PENDING_MENTOR_CONFIRMATION') {
                throw new DomainConflictException('BOOKING_ALREADY_REVIEWED', 'Pengajuan booking sudah diproses.');
            }

            if ($data['decision'] === 'reject') {
                $this->releaseEscrow($booking);
                $this->releaseSlot($booking);
            }

            $booking->update([
                'status' => $data['decision'] === 'approve' ? 'BOOKED' : 'REJECTED_BY_MENTOR',
                'mentor_note' => $data['mentor_note'] ?? null,
                'mentor_responded_at' => now(),
            ]);

            return $this->loadBooking($booking);
        });
    }

    public function complete(User $mentorUser, int $id): WorkspaceBookingRequest
    {
        return DB::transaction(function () use ($mentorUser, $id): WorkspaceBookingRequest {
            $booking = WorkspaceBookingRequest::query()
                ->where('mentor_id', $mentorUser->id)
                ->lockForUpdate()
                ->findOrFail($id);

            if ($booking->status !== 'BOOKED') {
                throw new DomainConflictException('BOOKING_NOT_COMPLETABLE', 'Booking belum dapat diselesaikan.');
            }
            if ($booking->scheduled_end && $booking->scheduled_end->isFuture()) {
                throw new DomainConflictException('BOOKING_SESSION_NOT_ENDED', 'Sesi belum mencapai waktu selesai.');
            }

            $hold = WalletHold::query()
                ->whereKey($booking->wallet_hold_id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($hold->status !== 'held') {
                throw new DomainConflictException('BOOKING_ESCROW_NOT_HELD', 'Escrow booking tidak lagi tertahan.');
            }

            $studentWallet = Wallet::query()->lockForUpdate()->findOrFail($hold->wallet_id);
            $pendingBalance = (float) $studentWallet->pending_balance;
            if ($pendingBalance < (float) $hold->amount) {
                throw new DomainConflictException('BOOKING_ESCROW_BALANCE_INVALID', 'Saldo escrow tidak sesuai dengan booking.');
            }
            $studentWallet->update([
                'pending_balance' => round($pendingBalance - (float) $hold->amount, 2),
            ]);
            $hold->update(['status' => 'settled', 'released_at' => now()]);

            $mentor = User::query()->findOrFail($mentorUser->id);
            $mentorWallet = $this->walletService->getOrCreateWallet($mentor, WalletType::Mentor);
            $mentorFee = round((float) $booking->mentor_fee, 2);
            if ($mentorFee > 0) {
                $this->walletService->credit(
                    $mentorWallet,
                    $mentorFee,
                    WorkspaceBookingRequest::class,
                    (string) $booking->id,
                    "Honor booking #{$booking->id}"
                );
            }

            $margin = round((float) $booking->platform_margin, 2);
            if ($margin > 0) {
                $this->creditPlatformWallet($booking, $margin);
            }

            $booking->update([
                'status' => 'COMPLETED',
                'completed_at' => now(),
                'completed_by' => $mentorUser->id,
            ]);

            return $this->loadBooking($booking);
        });
    }

    private function quotaSummary(ProgramAccess $access, ?object $bookingCounts): array
    {
        $trackers = $access->installmentTrackers->where('row_status', 1);
        $hasScheduleComponent = $access->program?->programComponents
            ->contains(fn ($component): bool => $component->is_enabled && $component->definition?->code === 'meeting') ?? false;
        $scheduleSessions = $access->batch?->sessions
            ->filter(function ($session): bool {
                $status = $session->status instanceof \BackedEnum ? $session->status->value : $session->status;

                return $status !== 'CANCELLED';
            })
            ->count() ?? 0;
        $totalSessions = $trackers->isEmpty()
            ? $scheduleSessions
            : $trackers->sum('session_quota_unlock');
        $unlockedSessions = $trackers->isEmpty()
            ? $scheduleSessions
            : $trackers->filter(fn ($tracker): bool => in_array($tracker->status, ['paid', 'bypassed'], true))
                ->sum('session_quota_unlock');
        $used = (int) ($bookingCounts->used_sessions ?? 0);
        $reserved = (int) ($bookingCounts->reserved_sessions ?? 0);
        $hasOverdue = $trackers->contains(
            fn (EnrollmentInstallmentTracker $tracker): bool => $tracker->status === 'overdue'
                || ($tracker->status === 'pending' && $tracker->due_date?->isPast())
        );
        $allPaid = $trackers->isNotEmpty()
            && $trackers->every(fn (EnrollmentInstallmentTracker $tracker): bool => $tracker->status === 'paid');
        $paymentStatus = $trackers->isEmpty()
            ? 'REGULAR_ACCESS'
            : ($hasOverdue ? 'OVERDUE_LOCKED' : ($allPaid ? 'FULL_PAID' : 'PARTIAL_ACTIVE'));

        if (! $hasScheduleComponent) {
            $totalSessions = 0;
            $unlockedSessions = 0;
        }

        return [
            'program_access_id' => $access->id,
            'program_id' => $access->program_id,
            'program_name' => $access->program?->name ?? '',
            'overall_payment_status' => $paymentStatus,
            'has_schedule_component' => $hasScheduleComponent,
            'total_sessions' => (int) $totalSessions,
            'unlocked_sessions' => (int) $unlockedSessions,
            'used_sessions' => $used,
            'reserved_sessions' => $reserved,
            'remaining_unlocked' => max(0, (int) $unlockedSessions - $used - $reserved),
            'trackers' => $trackers->map(fn (EnrollmentInstallmentTracker $tracker): array => [
                'id' => $tracker->id,
                'term_number' => $tracker->term_number_snapshot ?? $tracker->installment?->term_number,
                'title' => $tracker->title_snapshot ?? $tracker->installment?->title ?? 'Termin '.($tracker->term_number_snapshot ?? $tracker->installment?->term_number),
                'amount' => (float) ($tracker->amount_due ?? $tracker->installment?->amount ?? 0),
                'amount_paid' => (float) $tracker->amount_paid,
                'due_date' => $tracker->due_date?->toIso8601String(),
                'paid_at' => $tracker->paid_at?->toIso8601String(),
                'status' => $tracker->status === 'pending' && $tracker->due_date?->isPast()
                    ? 'overdue'
                    : $tracker->status,
                'session_quota_unlock' => (int) $tracker->session_quota_unlock,
                'is_unlocked' => in_array($tracker->status, ['paid', 'bypassed'], true),
            ])->values()->all(),
        ];
    }

    private function bookingSchedule(array $data, ?MentorSchedule $slot): array
    {
        if ($slot) {
            $start = $slot->start_time;
            $end = $slot->end_time;

            return [
                $start,
                $end,
                [
                    'date' => $start->toDateString(),
                    'start_time' => $start->format('H:i'),
                    'end_time' => $end->format('H:i'),
                    'mode' => $slot->physical_room_id ? 'OFFLINE' : 'ONLINE',
                    'location' => $slot->location ?? $slot->physicalRoom?->room_name,
                ],
            ];
        }

        $start = Carbon::parse($data['requested_date'].' '.$data['start_time']);
        $end = Carbon::parse($data['requested_date'].' '.$data['end_time']);
        if ($end->lte($start)) {
            throw ValidationException::withMessages(['end_time' => 'Waktu selesai harus setelah waktu mulai.']);
        }
        if ($start->isPast()) {
            throw ValidationException::withMessages(['requested_date' => 'Waktu booking harus berada di masa depan.']);
        }

        return [
            $start,
            $end,
            [
                'date' => $start->toDateString(),
                'start_time' => $start->format('H:i'),
                'end_time' => $end->format('H:i'),
                'mode' => $data['mode'],
                'location' => $data['location'] ?? null,
            ],
        ];
    }

    private function releaseEscrow(WorkspaceBookingRequest $booking): void
    {
        $hold = WalletHold::query()->whereKey($booking->wallet_hold_id)->lockForUpdate()->firstOrFail();
        if ($hold->status !== 'held') {
            throw new DomainConflictException('BOOKING_ESCROW_NOT_HELD', 'Escrow booking tidak lagi tertahan.');
        }

        $wallet = Wallet::query()->lockForUpdate()->findOrFail($hold->wallet_id);
        $amount = (float) $hold->amount;
        $newBalance = round((float) $wallet->balance + $amount, 2);
        $pending = (float) $wallet->pending_balance;
        if ($pending < $amount) {
            throw new DomainConflictException('BOOKING_ESCROW_BALANCE_INVALID', 'Saldo escrow tidak sesuai dengan booking.');
        }
        $wallet->update([
            'balance' => $newBalance,
            'pending_balance' => round($pending - $amount, 2),
        ]);
        $hold->update(['status' => 'released', 'released_at' => now()]);

        WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::Credit,
            'amount' => $amount,
            'balance_after' => $newBalance,
            'reference_type' => WorkspaceBookingRequest::class,
            'reference_id' => (string) $booking->id,
            'description' => "Pengembalian escrow booking #{$booking->id}",
        ]);
    }

    private function adjustEscrow(WorkspaceBookingRequest $booking, float $amount): void
    {
        $hold = WalletHold::query()->whereKey($booking->wallet_hold_id)->lockForUpdate()->firstOrFail();
        if ($hold->status !== 'held' || $amount > (float) $hold->amount) {
            throw new DomainConflictException('BOOKING_ESCROW_ADJUSTMENT_INVALID', 'Biaya booking tidak dapat disesuaikan.');
        }

        $refund = round((float) $hold->amount - $amount, 2);
        if ($refund === 0.0) {
            return;
        }

        $wallet = Wallet::query()->lockForUpdate()->findOrFail($hold->wallet_id);
        $newBalance = round((float) $wallet->balance + $refund, 2);
        $pending = (float) $wallet->pending_balance;
        if ($pending < $refund) {
            throw new DomainConflictException('BOOKING_ESCROW_BALANCE_INVALID', 'Saldo escrow tidak sesuai dengan booking.');
        }
        $wallet->update([
            'balance' => $newBalance,
            'pending_balance' => round($pending - $refund, 2),
        ]);
        $hold->update(['amount' => $amount]);

        WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'type' => WalletTransactionType::Credit,
            'amount' => $refund,
            'balance_after' => $newBalance,
            'reference_type' => WorkspaceBookingRequest::class,
            'reference_id' => (string) $booking->id,
            'description' => "Penyesuaian escrow booking #{$booking->id}",
        ]);
    }

    private function releaseSlot(WorkspaceBookingRequest $booking): void
    {
        if (! $booking->available_time_id) {
            return;
        }

        $slot = MentorSchedule::query()->lockForUpdate()->find($booking->available_time_id);
        if ($slot?->slot_status === 'booked') {
            $slot->update(['slot_status' => 'available']);
        }
    }

    private function creditPlatformWallet(WorkspaceBookingRequest $booking, float $amount): void
    {
        $account = PlatformWallet::query()->firstOrCreate(
            ['account_key' => 'main'],
            ['balance' => 0]
        );
        $account = PlatformWallet::query()->lockForUpdate()->findOrFail($account->id);
        $balance = round((float) $account->balance + $amount, 2);
        $account->update(['balance' => $balance]);
        PlatformWalletTransaction::create([
            'platform_wallet_id' => $account->id,
            'type' => 'credit',
            'amount' => $amount,
            'balance_after' => $balance,
            'reference_type' => WorkspaceBookingRequest::class,
            'reference_id' => (string) $booking->id,
            'description' => "Margin platform booking #{$booking->id}",
        ]);
    }

    private function assertNoScheduleOverlap(
        int $studentId,
        ?int $mentorId,
        Carbon $startsAt,
        Carbon $endsAt,
        ?int $ignoreBookingId = null,
    ): void {
        $query = WorkspaceBookingRequest::query()
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->where('scheduled_start', '<', $endsAt)
            ->where('scheduled_end', '>', $startsAt)
            ->where(function ($participants) use ($studentId, $mentorId): void {
                $participants->where('user_id', $studentId);
                if ($mentorId !== null) {
                    $participants->orWhere('mentor_id', $mentorId);
                }
            });

        if ($ignoreBookingId !== null) {
            $query->where('id', '!=', $ignoreBookingId);
        }

        if ($query->exists()) {
            throw new DomainConflictException(
                'BOOKING_TIME_OVERLAP',
                'Waktu booking bertabrakan dengan pengajuan lain yang masih aktif.'
            );
        }
    }

    private function loadBooking(WorkspaceBookingRequest $booking): WorkspaceBookingRequest
    {
        return $booking->fresh([
            'user:id,name,email',
            'mentor:id,name,email',
            'mentorProfile:user_id,specialization,is_active',
            'programAccess.program:id,name,slug',
            'walletHold:id,amount,status,reason',
        ]);
    }

    private function bookingCountsForAccess(int $accessId): ?object
    {
        return WorkspaceBookingRequest::query()
            ->where('program_access_id', $accessId)
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS used_sessions, SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END) AS reserved_sessions',
                ['COMPLETED', ...self::ACTIVE_STATUSES]
            )
            ->first();
    }
}
