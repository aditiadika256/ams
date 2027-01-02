<?php

use App\Models\LandingSection;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Page;
use App\Models\Program;
use App\Models\Tag;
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
            [
                'id' => 'features',
                'type' => 'features',
                'name' => 'Keunggulan',
                'enabled' => true,
                'order' => 2,
                'column_span' => 'full',
                'data' => [
                    'items' => [[
                        'title' => 'Kurikulum Teruji',
                        'desc' => 'Materi sesuai standar industri.',
                        'icon' => 'BookOpen',
                        'accent' => 'chart-2',
                    ]],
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
        ->assertJsonPath('data.sections.0.data.headline', 'Belajar Lebih Terstruktur')
        ->assertJsonPath('data.sections.1.data.items.0.title', 'Kurikulum Teruji')
        ->assertJsonPath('data.announcement_bar.text', 'Batch baru dibuka');

    $this->postJson('/api/v1/cms/landing-layout/reset')
        ->assertOk();
});

it('allows a layout-only permission to read the landing editor configuration', function (): void {
    $this->seed(RolesSeeder::class);
    $admin = User::factory()->create();
    $admin->givePermissionTo('manage_landing_layout');
    Sanctum::actingAs($admin);
    $visibleProgram = Program::factory()->published()->create();
    Program::factory()->published()->private()->create();

    $response = $this->getJson('/api/v1/cms/landing-layout')
        ->assertOk()
        ->assertJsonStructure(['data' => ['sections', 'available_pages', 'available_programs', 'reserved_routes']])
        ->assertJsonPath('data.available_programs.0.id', $visibleProgram->id);

    $reservedRoutes = $response->json('data.reserved_routes');
    expect($reservedRoutes)->toBeArray()->not->toBeEmpty();

    foreach ($reservedRoutes as $route) {
        expect($route)->toBeArray()->toHaveKeys(['label', 'url']);
    }

    expect($reservedRoutes[0])->toBe(['label' => 'Beranda', 'url' => '/']);

    $this->getJson('/api/v1/cms/posts')
        ->assertForbidden();
});

it('resolves only published selected pages in public content sections', function (): void {
    $published = Page::create([
        'title' => 'Kebijakan Privasi',
        'slug' => 'privasi-layout',
        'content' => '<p>Privasi</p>',
        'status' => 'published',
        'excerpt' => 'Kebijakan privasi',
    ]);
    $draft = Page::create([
        'title' => 'Draft Internal',
        'slug' => 'draft-internal-layout',
        'content' => '<p>Draft</p>',
        'status' => 'draft',
    ]);

    LandingSection::create([
        'section_key' => 'selected-pages',
        'type' => 'content_showcase',
        'name' => 'Halaman pilihan',
        'data' => [
            'source_mode' => 'manual',
            'page_ids' => [$draft->id, $published->id],
            'limit' => 6,
        ],
    ]);

    $this->getJson('/api/v1/public/landing-layout')
        ->assertOk()
        ->assertJsonPath('data.sections.0.data.pages.0.id', $published->id)
        ->assertJsonMissing(['slug' => 'draft-internal-layout']);
});

it('resolves latest published pages and excludes drafts from public content sections', function (): void {
    $older = Page::create([
        'title' => 'Halaman Lama',
        'slug' => 'halaman-lama-layout',
        'content' => '<p>Lama</p>',
        'status' => 'published',
        'excerpt' => 'Lama',
    ]);
    $newer = Page::create([
        'title' => 'Halaman Baru',
        'slug' => 'halaman-baru-layout',
        'content' => '<p>Baru</p>',
        'status' => 'published',
        'excerpt' => 'Baru',
    ]);
    Page::create([
        'title' => 'Draft Baru',
        'slug' => 'draft-baru-layout',
        'content' => '<p>Draft</p>',
        'status' => 'draft',
    ]);
    $older->update(['updated_at' => now()->subDay()]);

    LandingSection::create([
        'section_key' => 'latest-pages',
        'type' => 'content_showcase',
        'name' => 'Halaman terbaru',
        'data' => ['source_mode' => 'latest', 'limit' => 6],
    ]);

    $this->getJson('/api/v1/public/landing-layout')
        ->assertOk()
        ->assertJsonPath('data.sections.0.data.pages.0.id', $newer->id)
        ->assertJsonMissing(['slug' => 'draft-baru-layout']);
});

it('resolves only visible programs selected by a manual gallery section', function (): void {
    $visible = Program::factory()->published()->create();
    $private = Program::factory()->published()->private()->create();

    LandingSection::create([
        'section_key' => 'manual-programs',
        'type' => 'featured_programs',
        'name' => 'Pilihan manual',
        'data' => [
            'selection_mode' => 'manual',
            'program_ids' => [$private->id, $visible->id],
            'limit' => 4,
        ],
    ]);

    $this->getJson('/api/v1/public/landing-layout')
        ->assertOk()
        ->assertJsonPath('data.sections.0.data.programs.0.id', $visible->id)
        ->assertJsonCount(1, 'data.sections.0.data.programs');
});

it('filters program galleries by active tags and sorts popular paid programs first', function (): void {
    $tag = Tag::create(['code' => 'landing-featured', 'name' => 'Landing Featured']);
    $popular = Program::factory()->published()->create(['name' => 'Popular']);
    $lessPopular = Program::factory()->published()->create(['name' => 'Less popular']);
    $otherTagProgram = Program::factory()->published()->create(['name' => 'Other tag']);
    $popular->tags()->attach($tag);
    $lessPopular->tags()->attach($tag);
    $otherTagProgram->tags()->attach(
        Tag::create(['code' => 'landing-other', 'name' => 'Other'])
    );

    $user = User::factory()->create();
    foreach (range(1, 2) as $index) {
        $order = Order::create([
            'user_id' => $user->id,
            'status' => 'paid',
            'total' => '100.00',
            'currency' => 'IDR',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'program_id' => $popular->id,
            'program_name' => $popular->name,
            'program_slug' => $popular->slug,
            'unit_price' => '100.00',
            'currency' => 'IDR',
            'quantity' => 1,
        ]);
    }

    LandingSection::create([
        'section_key' => 'filtered-programs',
        'type' => 'featured_programs',
        'name' => 'Program populer',
        'data' => [
            'selection_mode' => 'filtered',
            'tag_ids' => [$tag->id],
            'sort_by' => 'popular',
            'limit' => 4,
        ],
    ]);

    $this->getJson('/api/v1/public/landing-layout')
        ->assertOk()
        ->assertJsonPath('data.sections.0.data.programs.0.id', $popular->id)
        ->assertJsonCount(2, 'data.sections.0.data.programs')
        ->assertJsonMissing(['id' => $otherTagProgram->id]);
});

it('rejects unsupported landing section types', function (): void {
    $this->seed(RolesSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->putJson('/api/v1/cms/landing-layout', [
        'sections' => [[
            'id' => 'unknown',
            'type' => 'unknown',
            'name' => 'Unsupported',
            'data' => [],
        ]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['sections.0.type']);
});

it('rejects non-text landing headline values', function (): void {
    $this->seed(RolesSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->putJson('/api/v1/cms/landing-layout', [
        'sections' => [[
            'id' => 'hero',
            'type' => 'hero',
            'name' => 'Hero',
            'data' => ['headline' => ['invalid']],
        ]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['sections.0.data.headline']);
});

it('rejects a non-array landing section list without a server error', function (): void {
    $this->seed(RolesSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->putJson('/api/v1/cms/landing-layout', [
        'sections' => 'invalid',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['sections']);
});

it('rejects program gallery counts outside the supported range', function (): void {
    $this->seed(RolesSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->putJson('/api/v1/cms/landing-layout', [
        'sections' => [[
            'id' => 'featured-programs',
            'type' => 'featured_programs',
            'name' => 'Program',
            'data' => ['selection_mode' => 'latest', 'limit' => 3],
        ]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['sections.0.data.limit']);
});

it('requires at least four programs for a manual gallery', function (): void {
    $this->seed(RolesSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->putJson('/api/v1/cms/landing-layout', [
        'sections' => [[
            'id' => 'featured-programs',
            'type' => 'featured_programs',
            'name' => 'Program pilihan',
            'data' => ['selection_mode' => 'manual', 'program_ids' => [], 'limit' => 4],
        ]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['sections.0.data.program_ids']);
});

it('rejects malformed manual gallery selections without a server error', function (): void {
    $this->seed(RolesSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('superadmin');
    Sanctum::actingAs($admin);

    $this->putJson('/api/v1/cms/landing-layout', [
        'sections' => [[
            'id' => 'featured-programs',
            'type' => 'featured_programs',
            'name' => 'Program pilihan',
            'data' => ['selection_mode' => 'manual', 'program_ids' => 'invalid', 'limit' => 4],
        ]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['sections.0.data.program_ids']);
});
