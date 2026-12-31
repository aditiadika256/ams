<?php

namespace App\Domain\Gamification;

use App\Http\Controllers\Controller;
use App\Models\GamificationBadge;
use App\Models\GamificationBadgeUnlock;
use App\Models\GamificationMission;
use App\Models\GamificationMissionProgress;
use App\Models\GamificationProfile;
use App\Models\GamificationRank;
use App\Models\GamificationStreakCheckin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MissionController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->ensureDefaults();

        $profile = GamificationProfile::firstOrCreate(
            ['user_id' => $user->id],
            ['exp' => 0, 'study_streak' => 0, 'current_rank_id' => GamificationRank::where('key', 'beginner')->value('id')]
        );

        $profile->update([
            'current_rank_id' => GamificationRank::query()
                ->where('min_exp', '<=', $profile->exp)
                ->orderByDesc('min_exp')
                ->value('id'),
        ]);

        $ranks = GamificationRank::query()->orderBy('min_exp')->get();
        $currentRank = $ranks->firstWhere('id', $profile->current_rank_id);
        $nextRank = $ranks->first(fn ($rank) => $rank->min_exp > $profile->exp);
        $rankProgressPct = 0;
        if ($nextRank && $currentRank) {
            $span = max(1, $nextRank->min_exp - $currentRank->min_exp);
            $rankProgressPct = (int) round((($profile->exp - $currentRank->min_exp) / $span) * 100);
        } elseif (! $nextRank) {
            $rankProgressPct = 100;
        }

        $missions = GamificationMission::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>=', now());
            })
            ->orderByDesc('id')
            ->get();

        $progressRows = GamificationMissionProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('mission_id', $missions->pluck('id'))
            ->get()
            ->keyBy('mission_id');

        $missionPayload = $missions->map(function ($mission) use ($progressRows): array {
            $progress = $progressRows->get($mission->id);
            $current = (int) ($progress?->progress ?? 0);

            return [
                'id' => $mission->id,
                'title' => $mission->title,
                'description' => $mission->description,
                'category' => $mission->category,
                'progress' => min($current, $mission->target),
                'target' => $mission->target,
                'exp_reward' => $mission->exp_reward,
                'point_reward' => $mission->point_reward,
                'can_claim' => $current >= $mission->target && ! $progress?->claimed_at,
                'claimed_at' => $progress?->claimed_at?->toIso8601String(),
            ];
        });

        $unlocks = GamificationBadgeUnlock::query()
            ->where('user_id', $user->id)
            ->with('badge')
            ->get();
        $badges = GamificationBadge::query()->orderBy('id')->get();

        $activeMission = $missionPayload->firstWhere('can_claim', false) ?? null;

        return $this->successResponse([
            'exp' => $profile->exp,
            'current_rank' => $currentRank ? [
                'id' => $currentRank->id,
                'key' => $currentRank->key,
                'title' => $currentRank->title,
                'min_exp' => $currentRank->min_exp,
                'description' => $currentRank->description,
            ] : null,
            'next_rank' => $nextRank ? [
                'id' => $nextRank->id,
                'key' => $nextRank->key,
                'title' => $nextRank->title,
                'min_exp' => $nextRank->min_exp,
                'description' => $nextRank->description,
            ] : null,
            'rank_progress_pct' => max(0, min(100, $rankProgressPct)),
            'study_streak' => $profile->study_streak,
            'badges' => $unlocks->map(fn ($unlock) => [
                'id' => $unlock->badge->id,
                'key' => $unlock->badge->key,
                'title' => $unlock->badge->title,
                'description' => $unlock->badge->description,
                'icon' => $unlock->badge->icon,
                'unlocked_at' => $unlock->unlocked_at->toIso8601String(),
            ]),
            'badges_unlocked_count' => $unlocks->count(),
            'badges_total_count' => $badges->count(),
            'active_mission' => $activeMission,
            'missions' => $missionPayload,
            'claimed_count' => $progressRows->whereNotNull('claimed_at')->count(),
            'claimable_count' => $missionPayload->where('can_claim', true)->count(),
        ], 'Mission state retrieved successfully');
    }

    public function checkIn(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = now()->toDateString();

        $result = DB::transaction(function () use ($user, $today): array {
            $inserted = GamificationStreakCheckin::query()->insertOrIgnore([
                'user_id' => $user->id,
                'checkin_date' => $today,
                'bonus_exp' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (! $inserted) {
                return ['bonus_exp' => 0, 'leveled_up' => false, 'previous_rank' => null];
            }

            $this->ensureDefaults();
            $profile = GamificationProfile::firstOrCreate(
                ['user_id' => $user->id],
                ['exp' => 0, 'study_streak' => 0]
            );

            $yesterday = now()->subDay()->toDateString();
            $profile->study_streak = $profile->last_streak_date?->toDateString() === $yesterday
                ? $profile->study_streak + 1
                : 1;
            $profile->last_streak_date = $today;

            $previousRankId = $profile->current_rank_id;
            $bonusExp = 10;
            $profile->exp += $bonusExp;
            $profile->current_rank_id = GamificationRank::where('min_exp', '<=', $profile->exp)
                ->orderByDesc('min_exp')
                ->value('id');
            $profile->save();
            GamificationStreakCheckin::query()
                ->where('user_id', $user->id)
                ->where('checkin_date', $today)
                ->update(['bonus_exp' => $bonusExp, 'updated_at' => now()]);

            $mission = GamificationMission::where('key', 'daily_checkin')->first();
            if ($mission) {
                GamificationMissionProgress::updateOrCreate(
                    ['user_id' => $user->id, 'mission_id' => $mission->id],
                    ['progress' => 1]
                );
            }

            if ($profile->study_streak >= 7) {
                GamificationBadgeUnlock::firstOrCreate([
                    'user_id' => $user->id,
                    'badge_id' => GamificationBadge::where('key', 'seven_day_streak')->value('id'),
                ], ['unlocked_at' => now()]);
            }

            return [
                'bonus_exp' => $bonusExp,
                'leveled_up' => $previousRankId !== $profile->current_rank_id,
                'previous_rank' => $previousRankId ? GamificationRank::find($previousRankId)?->toArray() : null,
            ];
        });

        $response = $this->me($request)->getData(true);
        $response['data']['bonus_exp'] = $result['bonus_exp'];
        $response['data']['leveled_up'] = $result['leveled_up'];
        $response['data']['previous_rank'] = $result['previous_rank'];

        return response()->json($response);
    }

    public function claim(Request $request, int $missionId): JsonResponse
    {
        $user = $request->user();
        $mission = GamificationMission::findOrFail($missionId);

        $progress = GamificationMissionProgress::firstOrCreate([
            'user_id' => $user->id,
            'mission_id' => $mission->id,
        ], ['progress' => 0]);

        if ($progress->claimed_at) {
            return response()->json([
                'success' => false,
                'message' => 'Misi sudah diklaim.',
                'data' => null,
            ], 409);
        }

        if ($progress->progress < $mission->target) {
            return response()->json([
                'success' => false,
                'message' => 'Progress misi belum memenuhi target.',
                'data' => null,
            ], 422);
        }

        $result = DB::transaction(function () use ($user, $mission, $progress): void {
            $profile = GamificationProfile::firstOrCreate(['user_id' => $user->id], ['exp' => 0]);
            $profile->exp += $mission->exp_reward;
            $profile->current_rank_id = GamificationRank::where('min_exp', '<=', $profile->exp)
                ->orderByDesc('min_exp')
                ->value('id');
            $profile->save();

            $progress->update(['claimed_at' => now()]);

            if ($mission->point_reward > 0) {
                $wallet = app(\App\Domain\Gamification\PointService::class)->getOrCreateWallet($user);
                app(\App\Domain\Gamification\PointService::class)->earn(
                    $wallet,
                    $mission->point_reward,
                    'mission_claim',
                    (string) $mission->id,
                    'Reward klaim misi'
                );
            }
        });

        $response = $this->me($request)->getData(true);
        $response['data']['unlocked_badge'] = null;

        return response()->json($response);
    }

    private function ensureDefaults(): void
    {
        GamificationRank::firstOrCreate(['key' => 'beginner'], [
            'title' => 'Pemula',
            'min_exp' => 0,
            'description' => 'Mulai perjalanan belajar',
        ]);
        GamificationRank::firstOrCreate(['key' => 'explorer'], [
            'title' => 'Penjelajah',
            'min_exp' => 100,
            'description' => 'Aktif mengeksplorasi materi',
        ]);

        GamificationMission::firstOrCreate(['key' => 'daily_checkin'], [
            'title' => 'Check-in Harian',
            'description' => 'Buka aplikasi dan check-in hari ini',
            'category' => 'daily',
            'target' => 1,
            'exp_reward' => 10,
            'point_reward' => 5,
            'is_active' => true,
        ]);
    }
}
