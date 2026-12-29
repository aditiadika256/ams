<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\WorkspaceScheduleQuota;
use Illuminate\Database\Seeder;

class P1WorkspaceSeeder extends Seeder
{
    public function run(): void
    {
        foreach (User::query()->whereHas('roles', fn ($query) => $query->whereIn('name', ['student', 'siswa']))->cursor() as $user) {
            WorkspaceScheduleQuota::updateOrCreate(
                ['user_id' => $user->id],
                ['total' => 4, 'used' => 0]
            );
        }
    }
}
