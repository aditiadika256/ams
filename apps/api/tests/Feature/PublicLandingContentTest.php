<?php

use App\Models\Page;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('exposes only published pages through public routes', function (): void {
    $published = Page::create([
        'title' => 'Tentang Kami',
        'slug' => 'tentang-kami',
        'content' => '<h1>Tentang Kami</h1>',
        'status' => 'published',
        'excerpt' => 'Profil platform',
        'editor_mode' => 'visual',
        'content_format' => 'html',
        'template' => 'centered',
        'show_in_footer' => true,
    ]);

    Page::create([
        'title' => 'Rahasia',
        'slug' => 'rahasia',
        'content' => '<p>Draft</p>',
        'status' => 'draft',
    ]);

    $this->getJson('/api/v1/public/pages')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'tentang-kami');

    $this->getJson('/api/v1/public/pages/tentang-kami')
        ->assertOk()
        ->assertJsonPath('data.slug', 'tentang-kami')
        ->assertJsonPath('data.content_format', 'html');

    $this->getJson('/api/v1/public/pages/rahasia')
        ->assertNotFound();

    expect($published->slug)->toBe('tentang-kami');
});

it('returns safe public landing layout with active schedule filters', function (): void {
    $this->getJson('/api/v1/public/landing-layout')
        ->assertOk()
        ->assertJsonStructure([
            'success',
            'data' => [
                'sections',
                'announcement_bar',
                'popups',
                'branding',
                'footer',
            ],
        ]);
});

it('allows an authorized admin to update and reset landing layout', function (): void {
    $this->seed(RolesSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->putJson('/api/v1/cms/landing-layout', [
        'sections' => [
            [
                'id' => 'hero',
                'type' => 'hero',
                'name' => 'Hero',
                'enabled' => true,
                'order' => 1,
                'column_span' => 'full',
                'data' => [
                    'headline' => 'Belajar Lebih Terstruktur',
                ],
            ],
        ],
        'announcement_bar' => [
            'enabled' => true,
            'text' => 'Batch baru dibuka',
            'accent' => 'chart-4',
            'cta' => null,
            'dismissible' => true,
            'starts_at' => '',
            'ends_at' => '',
        ],
        'popups' => [],
        'branding' => [
            'site_name' => 'Arkanin',
            'tagline' => 'Belajar',
            'logo_url' => '/logo.png',
            'favicon_url' => '/favicon.ico',
            'show_icon_bg' => true,
        ],
        'footer' => [
            'show_cta_banner' => true,
        ],
    ])
        ->assertOk()
        ->assertJsonPath('data.sections.0.id', 'hero');

    $this->getJson('/api/v1/public/landing-layout')
        ->assertOk()
        ->assertJsonPath('data.sections.0.id', 'hero')
        ->assertJsonPath('data.announcement_bar.text', 'Batch baru dibuka');

    $this->postJson('/api/v1/cms/landing-layout/reset')
        ->assertOk();
});
