<?php

namespace App\Domain\Finance;

use App\Enums\WalletType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\VoucherUpsertRequest;
use App\Models\CheckoutVoucher;
use App\Models\Mentor;
use App\Models\ProgramReferralCommission;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VoucherController extends Controller
{
    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = CheckoutVoucher::query()
            ->with('referralMentor.user:id,name,email')
            ->orderByDesc('id');

        if ($request->filled('search')) {
            $search = mb_strtolower(trim((string) $request->query('search')));
            $query->whereRaw('LOWER(code) LIKE ?', ["%{$search}%"]);
        }

        return response()->json([
            'success' => true,
            'data' => $query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)),
        ]);
    }

    public function activeMentors(): JsonResponse
    {
        $mentors = Mentor::query()
            ->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('status', 'active'))
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get(['id', 'user_id', 'specialization']);

        return response()->json(['success' => true, 'data' => $mentors]);
    }

    public function store(VoucherUpsertRequest $request): JsonResponse
    {
        $voucher = CheckoutVoucher::query()->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Voucher berhasil dibuat.',
            'data' => $voucher->load('referralMentor.user:id,name,email'),
        ], 201);
    }

    public function update(VoucherUpsertRequest $request, CheckoutVoucher $voucher): JsonResponse
    {
        $voucher->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Voucher berhasil diperbarui.',
            'data' => $voucher->fresh('referralMentor.user:id,name,email'),
        ]);
    }

    public function commissions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected'],
        ]);

        $query = ProgramReferralCommission::query()
            ->with([
                'mentor.user:id,name,email',
                'voucherRedemption.voucher:id,code',
                'reviewer:id,name',
            ])
            ->orderByDesc('id');

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        return response()->json([
            'success' => true,
            'data' => $query->paginate(min(max((int) $request->query('per_page', 20), 1), 100)),
        ]);
    }

    public function approve(Request $request, int $commissionId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($request, $commissionId, $validated): JsonResponse {
            $commission = ProgramReferralCommission::query()
                ->lockForUpdate()
                ->findOrFail($commissionId);

            if ($commission->status !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => 'Komisi ini sudah ditinjau.',
                ], 409);
            }

            $mentor = Mentor::query()
                ->with('user')
                ->where('is_active', true)
                ->whereHas('user', fn ($query) => $query->where('status', 'active'))
                ->lockForUpdate()
                ->find($commission->mentor_id);

            if (! ($mentor?->user instanceof User)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Komisi hanya dapat disetujui untuk Mentor yang masih aktif.',
                ], 409);
            }

            $wallet = $this->wallets->getOrCreateWallet($mentor->user, WalletType::Mentor);
            $this->wallets->credit(
                $wallet,
                $commission->commission_amount,
                ProgramReferralCommission::class,
                (string) $commission->id,
                "Komisi referral voucher #{$commission->voucher_redemption_id}",
            );

            $commission->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $validated['reason'] ?? null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Komisi disetujui dan ditambahkan ke saldo Mentor.',
                'data' => $commission->fresh(['mentor.user:id,name,email', 'reviewer:id,name']),
            ]);
        });
    }

    public function reject(Request $request, int $commissionId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return DB::transaction(function () use ($request, $commissionId, $validated): JsonResponse {
            $commission = ProgramReferralCommission::query()
                ->lockForUpdate()
                ->findOrFail($commissionId);

            if ($commission->status !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => 'Komisi ini sudah ditinjau.',
                ], 409);
            }

            $commission->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $validated['reason'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Komisi ditolak.',
                'data' => $commission->fresh(['mentor.user:id,name,email', 'reviewer:id,name']),
            ]);
        });
    }
}
