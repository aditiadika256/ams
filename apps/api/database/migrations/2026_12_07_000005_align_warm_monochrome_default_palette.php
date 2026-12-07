<?php

use App\Models\ColorPalette;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            ColorPalette::query()->update(['is_default' => false]);

            ColorPalette::updateOrCreate(
                ['name' => 'Warm Monochrome Minimalist'],
                [
                    'is_default' => true,
                    'primary' => '#111111',
                    'secondary' => '#F4F3F0',
                    'destructive' => '#9F2F2D',
                    'muted' => '#F7F6F3',
                    'accent' => '#EAEAEA',
                    'foreground' => '#111111',
                    'background' => '#FBFBFA',
                    'card' => '#FFFFFF',
                    'card_foreground' => '#111111',
                    'popover' => '#FFFFFF',
                    'popover_foreground' => '#111111',
                    'border' => '#EAEAEA',
                    'input' => '#E5E5E3',
                    'ring' => '#111111',
                    'chart_one' => '#111111',
                    'chart_two' => '#1F6C9F',
                    'chart_three' => '#346538',
                    'chart_four' => '#956400',
                    'chart_five' => '#9F2F2D',
                    'dark_colors' => [
                        'primary' => '#525252',
                        'secondary' => '#27272A',
                        'destructive' => '#E04F44',
                        'muted' => '#27272A',
                        'accent' => '#27272A',
                        'foreground' => '#F4F4F2',
                        'background' => '#111113',
                        'card' => '#18181B',
                        'cardForeground' => '#F4F4F2',
                        'popover' => '#18181B',
                        'popoverForeground' => '#F4F4F2',
                        'border' => '#27272A',
                        'input' => '#27272A',
                        'ring' => '#525252',
                    ],
                ]
            );
        });

        Cache::forget('theme:active_palette');
    }

    public function down(): void
    {
        Cache::forget('theme:active_palette');
    }
};
