<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\CertificateTemplate;
use App\Models\Invoice;
use App\Models\Mentor;
use App\Models\MentorSchedule;
use App\Models\Page;
use App\Models\PhysicalRoom;
use App\Models\PointWallet;
use App\Models\Post;
use App\Models\Program;
use App\Models\ProgramExternalLink;
use App\Models\ProgramLesson;
use App\Models\ProgramModule;
use App\Models\StoreProduct;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'akademik@arkanin.com')->first()
            ?? User::query()->where('email', 'superadmin@arkanin.com')->first();
        $branch = Branch::query()->where('code', 'PUSAT')->first();
        $program = Program::query()->where('slug', 'bimbel-tka-premium')->first();

        Page::query()->updateOrCreate(
            ['slug' => 'tentang-ams'],
            [
                'title' => 'Tentang AMS',
                'content' => '<h1>Arkanin Management System</h1><p>Platform pembelajaran terpadu untuk program pendidikan.</p>',
                'status' => 'published',
                'meta_title' => 'Tentang AMS',
                'meta_description' => 'Profil platform Arkanin Management System.',
                'created_by' => $admin?->id,
                'updated_by' => $admin?->id,
            ]
        );

        Post::query()->updateOrCreate(
            ['slug' => 'selamat-datang-di-ams'],
            [
                'title' => 'Selamat Datang di AMS',
                'content' => '<p>Mulai perjalanan belajar melalui program dan workspace yang tersedia.</p>',
                'excerpt' => 'Pengumuman pembuka untuk pengguna AMS.',
                'status' => 'published',
                'featured_image' => null,
                'published_at' => now(),
                'created_by' => $admin?->id,
                'updated_by' => $admin?->id,
            ]
        );

        $mentorUser = User::query()->firstOrCreate(
            ['email' => 'mentor.demo@arkanin.com'],
            [
                'name' => 'Mentor Demo',
                'password' => bcrypt('password'),
                'email_verified_at' => now(),
                'branch_id' => $branch?->id,
            ]
        );
        $mentor = Mentor::query()->updateOrCreate(
            ['user_id' => $mentorUser->id],
            [
                'specialization' => 'TKA & UTBK',
                'bio' => 'Mentor demo untuk materi Penalaran Umum dan persiapan UTBK.',
                'experience_years' => 5,
                'social_links' => ['website' => 'https://example.com'],
                'is_active' => true,
            ]
        );

        $room = PhysicalRoom::query()->updateOrCreate(
            ['branch_id' => $branch?->id, 'room_number' => 'R-101'],
            [
                'room_name' => 'Ruang Pembelajaran 101',
                'capacity' => 30,
                'facilities' => ['AC', 'Projector', 'CCTV', 'WiFi'],
                'is_active' => true,
                'row_status' => 1,
                'created_by' => $admin?->id,
                'updated_by' => $admin?->id,
            ]
        );
        MentorSchedule::query()->updateOrCreate(
            ['mentor_id' => $mentor->id, 'title' => 'Kelas Demo TKA'],
            [
                'branch_id' => $branch?->id,
                'physical_room_id' => $room->id,
                'description' => 'Sesi pembuka dan pendampingan TKA.',
                'subject' => 'Penalaran Umum',
                'location' => 'Ruang Pembelajaran 101',
                'status' => 'scheduled',
                'start_time' => now()->addDays(7)->setTime(9, 0),
                'end_time' => now()->addDays(7)->setTime(11, 0),
                'duration_minutes' => 120,
                'is_active' => true,
                'row_status' => 1,
                'created_by' => $admin?->id,
                'updated_by' => $admin?->id,
            ]
        );

        StoreProduct::query()->updateOrCreate(
            ['slug' => 'ebook-tka-berwarna'],
            [
                'name' => 'Ebook TKA Berwarna',
                'description' => 'Ebook ringkas untuk persiapan Tes Kemampuan Akademik.',
                'price_points' => 500,
                'price_cash' => '49000.00',
                'stock' => 50,
                'is_active' => true,
                'category' => 'book',
                'metadata' => ['format' => 'PDF', 'pages' => 120],
            ]
        );

        $student = User::query()->where('email', 'test@example.com')->first();
        if ($student !== null) {
            $wallet = PointWallet::query()->updateOrCreate(
                ['user_id' => $student->id],
                ['balance' => 500, 'total_earned' => 500, 'total_spent' => 0]
            );
            $wallet->transactions()->updateOrCreate(
                ['source_type' => 'topup', 'source_id' => 'demo-seed'],
                [
                    'type' => 'earn',
                    'amount' => 500,
                    'balance_after' => 500,
                    'description' => 'Saldo poin demo',
                ]
            );
            Wallet::query()->updateOrCreate(
                ['user_id' => $student->id, 'type' => 'student'],
                ['branch_id' => $branch?->id, 'balance' => '0.00', 'pending_balance' => '0.00']
            );
            Invoice::query()->updateOrCreate(
                ['invoice_number' => 'INV-DEMO-001'],
                [
                    'user_id' => $student->id,
                    'issue_date' => now()->toDateString(),
                    'due_date' => now()->addDays(14)->toDateString(),
                    'status' => 'sent',
                    'subtotal' => '799000.00',
                    'tax' => '0.00',
                    'total_amount' => '799000.00',
                    'items' => [['description' => 'Bimbel TKA Premium', 'quantity' => 1, 'unit_price' => 799000, 'total' => 799000]],
                    'notes' => 'Invoice demo.',
                ]
            );
            Transaction::query()->updateOrCreate(
                ['reference_number' => 'TRX-DEMO-001'],
                [
                    'type' => 'income',
                    'category' => 'sales',
                    'amount' => '799000.00',
                    'description' => 'Pendaftaran demo Bimbel TKA Premium',
                    'transaction_date' => now()->toDateString(),
                    'status' => 'completed',
                    'payment_method' => 'bank_transfer',
                    'user_id' => $student->id,
                ]
            );
        }

        if ($program !== null) {
            $module = ProgramModule::query()->updateOrCreate(
                ['program_id' => $program->id, 'title' => 'Pengenalan TKA'],
                ['description' => 'Modul pembuka untuk mengenal format TKA.', 'order' => 1, 'is_published' => true]
            );
            ProgramLesson::query()->updateOrCreate(
                ['module_id' => $module->id, 'slug' => 'pengenalan-tka'],
                [
                    'title' => 'Pengenalan TKA',
                    'content_type' => 'text',
                    'content_body' => '<p>Pelajari tujuan dan struktur Tes Kemampuan Akademik.</p>',
                    'duration_minutes' => 15,
                    'order' => 1,
                    'is_published' => true,
                    'is_preview' => true,
                ]
            );
            CertificateTemplate::query()->updateOrCreate(
                ['program_id' => $program->id, 'name' => 'Sertifikat Bimbel TKA'],
                [
                    'serial_prefix' => 'ARK-TKA',
                    'signer_name' => 'Direktur Akademik',
                    'signer_title' => 'Direktur Akademik',
                    'min_cbt_score' => '60.00',
                    'min_attendance_percentage' => '80.00',
                    'requires_manual_approval' => true,
                    'is_active' => true,
                    'row_status' => 1,
                    'created_by' => $admin?->id,
                    'updated_by' => $admin?->id,
                ]
            );
            ProgramExternalLink::query()->updateOrCreate(
                ['program_id' => $program->id, 'title' => 'Portal Latihan TKA'],
                [
                    'target_url' => 'https://example.com/latihan-tka',
                    'description' => 'Akses latihan tambahan untuk peserta.',
                    'is_open_new_tab' => true,
                    'sort_order' => 1,
                    'is_locked_by_installment' => false,
                    'row_status' => 1,
                    'created_by' => $admin?->id,
                    'updated_by' => $admin?->id,
                ]
            );
        }
    }
}
