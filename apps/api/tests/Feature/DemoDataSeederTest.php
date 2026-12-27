<?php

use App\Models\CertificateTemplate;
use App\Models\Invoice;
use App\Models\Mentor;
use App\Models\Page;
use App\Models\PhysicalRoom;
use App\Models\PointWallet;
use App\Models\Post;
use App\Models\ProgramExternalLink;
use App\Models\ProgramModule;
use App\Models\StoreProduct;
use App\Models\User;
use Database\Seeders\ComponentDefinitionSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\ProgramSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds demo data across feature domains and reruns safely', function (): void {
    $this->seed(ComponentDefinitionSeeder::class);
    $this->seed(ProgramSeeder::class);
    User::query()->firstOrCreate(
        ['email' => 'test@example.com'],
        ['name' => 'Test User', 'password' => bcrypt('password')]
    );
    $this->seed(DemoDataSeeder::class);
    $this->seed(DemoDataSeeder::class);

    expect(Page::query()->where('slug', 'tentang-ams')->count())->toBe(1)
        ->and(Post::query()->where('slug', 'selamat-datang-di-ams')->count())->toBe(1)
        ->and(Mentor::query()->where('specialization', 'TKA & UTBK')->count())->toBe(1)
        ->and(PhysicalRoom::query()->where('room_number', 'R-101')->count())->toBe(1)
        ->and(StoreProduct::query()->where('slug', 'ebook-tka-berwarna')->count())->toBe(1)
        ->and(CertificateTemplate::query()->where('serial_prefix', 'ARK-TKA')->count())->toBe(1)
        ->and(ProgramExternalLink::query()->where('title', 'Portal Latihan TKA')->count())->toBe(1)
        ->and(ProgramModule::query()->where('title', 'Pengenalan TKA')->count())->toBe(1)
        ->and(PointWallet::query()->count())->toBe(1)
        ->and(Invoice::query()->where('invoice_number', 'INV-DEMO-001')->count())->toBe(1);
});
