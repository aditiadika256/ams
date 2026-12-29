<?php

namespace Database\Seeders;

use App\Models\CheckoutVoucher;
use App\Models\GamificationBadge;
use App\Models\GamificationMission;
use App\Models\GamificationRank;
use Illuminate\Database\Seeder;

class P0GamificationSeeder extends Seeder
{
    public function run(): void
    {
        $ranks = [
            ['key' => 'beginner', 'title' => 'Pemula', 'min_exp' => 0, 'description' => 'Mulai perjalanan belajar'],
            ['key' => 'explorer', 'title' => 'Penjelajah', 'min_exp' => 100, 'description' => 'Aktif mengeksplorasi materi'],
            ['key' => 'achiever', 'title' => 'Pencapai', 'min_exp' => 300, 'description' => 'Rajin menyelesaikan pembelajaran'],
            ['key' => 'expert', 'title' => 'Ahli', 'min_exp' => 700, 'description' => 'Sudah konsisten dan berprestasi'],
        ];

        foreach ($ranks as $rank) {
            GamificationRank::updateOrCreate(['key' => $rank['key']], $rank);
        }

        foreach ([
            ['key' => 'first_lesson', 'title' => 'Langkah Pertama', 'description' => 'Selesaikan materi pertama', 'icon' => 'BookOpen', 'exp_bonus' => 20],
            ['key' => 'seven_day_streak', 'title' => 'Tujuh Hari Konsisten', 'description' => 'Check-in tujuh hari berturut-turut', 'icon' => 'Flame', 'exp_bonus' => 100],
        ] as $badge) {
            GamificationBadge::updateOrCreate(['key' => $badge['key']], $badge);
        }

        foreach ([
            ['key' => 'daily_checkin', 'title' => 'Check-in Harian', 'description' => 'Buka aplikasi dan check-in hari ini', 'category' => 'daily', 'target' => 1, 'exp_reward' => 10, 'point_reward' => 5],
            ['key' => 'finish_one_lesson', 'title' => 'Selesaikan 1 Materi', 'description' => 'Tuntaskan satu lesson hari ini', 'category' => 'daily', 'target' => 1, 'exp_reward' => 25, 'point_reward' => 10],
        ] as $mission) {
            GamificationMission::updateOrCreate(['key' => $mission['key']], $mission + ['is_active' => true]);
        }

        CheckoutVoucher::updateOrCreate([
            'code' => 'ARKANIN10',
        ], [
            'scope' => 'all',
            'discount_type' => 'percent',
            'discount_value' => 10,
            'minimum_subtotal' => 0,
            'maximum_discount' => 100000,
            'usage_limit' => null,
            'is_active' => true,
        ]);
    }
}
