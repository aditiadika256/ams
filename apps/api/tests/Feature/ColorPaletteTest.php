<?php

use App\Models\ColorPalette;
use App\Models\User;
use Database\Seeders\ColorPaletteSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesSeeder::class);
    $this->seed(ColorPaletteSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('superadmin');

    $this->student = User::factory()->create();
    $this->student->assignRole('student');
});

it('serves Warm Monochrome Minimalist as default seeded palette and switches atomically', function () {
    $active = $this->getJson('/api/v1/theme/palettes/active');
    $active->assertStatus(200)
        ->assertJsonPath('name', 'Warm Monochrome Minimalist')
        ->assertJsonPath('isDefault', true)
        ->assertJsonPath('darkColors.primary', '#525252')
        ->assertJsonPath('darkColors.background', '#111113');

    $blue = ColorPalette::where('name', 'Default Blue')->firstOrFail();

    // Student cannot mutate palettes
    Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/admin/theme/palettes/{$blue->id}/default")->assertStatus(403);

    // Admin switches active palette -> active cache immediately reflects new default
    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/theme/palettes/{$blue->id}/default")
        ->assertStatus(200)
        ->assertJsonPath('name', 'Default Blue')
        ->assertJsonPath('isDefault', true);

    $this->getJson('/api/v1/theme/palettes/active')
        ->assertStatus(200)
        ->assertJsonPath('id', $blue->id)
        ->assertJsonPath('name', 'Default Blue');

    // Update darkColors accepting nullable values
    $this->putJson("/api/v1/admin/theme/palettes/{$blue->id}", [
        'darkColors' => [
            'primary' => '#525252',
            'background' => null,
        ],
    ])->assertStatus(200)
      ->assertJsonPath('darkColors.primary', '#525252');

    $this->getJson('/api/v1/theme/palettes/active')
        ->assertStatus(200)
        ->assertJsonPath('darkColors.primary', '#525252');
});
