<?php

use App\Domain\Gamification\PointService;
use App\Models\PointTransaction;
use App\Models\PointWallet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('points:expire', function (PointService $pointService): void {
    $expired = 0;

    PointWallet::query()
        ->whereIn('id', PointTransaction::query()
            ->select('point_wallet_id')
            ->where('type', 'earn')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now()))
        ->orderBy('id')
        ->chunkById(100, function ($wallets) use ($pointService, &$expired): void {
            foreach ($wallets as $wallet) {
                $expired += $pointService->expireDuePointsForWallet($wallet);
            }
        });

    $this->info("Expired {$expired} points.");
})->purpose('Expire due point lots');

Schedule::command('points:expire')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('telescope:prune --hours=48')->daily();
