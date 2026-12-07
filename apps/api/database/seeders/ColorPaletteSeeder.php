<?php

namespace Database\Seeders;

use App\Models\ColorPalette;
use Illuminate\Database\Seeder;

class ColorPaletteSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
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

        ColorPalette::updateOrCreate(
            ['name' => 'Default Blue'],
            [
                'is_default' => false,
                'primary' => '#5b61f5',
                'secondary' => '#eaf2fd',
                'destructive' => '#f93a3a',
                'muted' => '#b0b9d1',
                'accent' => '#06b6d4',
                'foreground' => '#0f1419',
                'background' => '#f5fafd',
                'card' => '#ffffff',
                'card_foreground' => '#0f1419',
                'popover' => '#ffffff',
                'popover_foreground' => '#0f1419',
                'border' => '#dce5ed',
                'input' => '#dce5ed',
                'ring' => '#5b61f5',
                'chart_one' => '#5b61f5',
                'chart_two' => '#a855f7',
                'chart_three' => '#ec4899',
                'chart_four' => '#f59e0b',
                'chart_five' => '#10b981',
                'dark_colors' => null,
            ]
        );
    }
}
