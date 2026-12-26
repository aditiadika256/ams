# Roni-004 - Laporan Error Pengembangan

## Hasil Perbaikan — `migrate:fresh --seed`

- **Waktu uji coba (UTC)**: `2026-12-23 22:32`
- **Lingkungan**: Linux Mint XFCE, PostgreSQL lokal, Laravel 11
- **Perintah**:

```bash
php artisan migrate:fresh --seed
```

- **Status awal**: Terbuka
- **Status akhir**: Terselesaikan
- **Hasil**:
  - Penghapusan tabel lama selesai.
  - Semua migration yang terlihat pada log tercatat berhasil.
  - Seeder `RolesSeeder`, `ComponentDefinitionSeeder`, dan `ProgramSeeder` berhasil.
  - Seeder berhenti di `Database\Seeders\CbtSeeder`.
- **Error utama**:

```text
ValueError: "mcq" is not a valid backing value for enum App\Enums\QuestionType
```

- **Lokasi error**:
  - `database/seeders/CbtSeeder.php:25`
  - Pemanggil: `database/seeders/DatabaseSeeder.php:20`
  - Model penerima: `app/Models/Question.php` dengan cast `type` ke `App\Enums\QuestionType`
- **Nilai yang bermasalah**:
  - `CbtSeeder` membuat `Question` dengan `type => 'mcq'`.
- **Nilai enum yang valid**:
  - `single_choice`
  - `multiple_choice`
  - `true_false`
  - `matching`
  - `short_answer`
- **Analisis penyebab**:
  - `CbtSeeder` masih memakai nilai legacy `mcq`.
  - Migration `2026_09_21_000001_standardize_question_types.php` memang memetakan `mcq` menjadi `single_choice`, tetapi migration itu hanya menormalisasi data yang sudah ada.
  - Seeder membuat data baru setelah seluruh migration selesai, sehingga seeder tetap perlu memakai nilai enum yang baru.
- **Rekomendasi perbaikan**:
  - Ganti `type => 'mcq'` pada `CbtSeeder` menjadi `QuestionType::SingleChoice->value`.
  - Tambahkan import `use App\Enums\QuestionType;`.
  - Tambahkan test atau self-check seeder agar data CBT yang dibuat memakai nilai enum valid.
- **Risiko**:
  - Perintah ini telah dijalankan pada database development yang datanya boleh dibuat ulang.
  - Jangan mengulang `migrate:fresh --seed` pada database dengan data penting.
  - Perbaikan CBT telah dijalankan dan diverifikasi pada database development.

## Perbaikan yang Diterapkan

- `CbtSeeder` sekarang memakai `QuestionType::SingleChoice->value`.
- `CbtSeederTest` ditambahkan dan lulus.
- Fixture `ProgramProgressTest` dialihkan dari `mcq` ke `single_choice`.
- `QuestionScorer::scoreSingleChoice()` menerima jawaban string maupun array satu nilai.
- Test unit CBT ditambahkan untuk bentuk array dan lulus.
- Contoh OpenAPI jawaban CBT diperbarui ke `single_choice`.
- Kolom `required_permission` pada menu diperluas dari 120 menjadi 255 karakter.
- Migrasi peningkatan kolom ditambahkan agar database yang sudah ada ikut diperbarui.
- Test view map menu diperbarui untuk mencerminkan menu `finance-holds`, `monitor-analysis`, `monitor-certificate-validation`, `monitor-proctoring`, dan `monitor-sessions`.

## Verifikasi Hasil

- `php artisan test --compact tests/Feature/CbtSeederTest.php`: lulus, 1 test / 4 assertion.
- `php artisan test --compact tests/Unit/CbtQuestionScorerTest.php`: lulus, 6 test / 30 assertion.
- `php artisan test --compact tests/Feature/ProgramProgressTest.php`: lulus, 5 test / 30 assertion.
- `php artisan test --compact tests/Feature/MenuSeederTest.php`: lulus, 5 test / 20 assertion.
- `php artisan migrate:fresh --seed`: berhasil; seluruh migration, semua seeder, termasuk `CbtSeeder` dan `MenuSeeder`, selesai.
- `npm exec tsc -- --noEmit` pada `apps/web`: lulus.
- `php artisan route:list --path=api/v1 --except-vendor`: berhasil menampilkan route API v1.

## Hasil Uji yang Masih Terbuka

- `npm run test:program-contract` belum lulus sepenuhnya.
- Dua subtest gagal:
  - test memastikan admin/workspace tidak mempromosikan aksi komponen yang tidak tersedia;
  - test memastikan konten workspace tidak mengekspos storage path dan memakai sandbox iframe yang tepat.
- Kedua kegagalan belum diperbaiki karena berada di area UI yang terpisah dari masalah enum dan seeding.

## Log Console Asli

roni@roni-VivoBook-ASUSLaptop-E410MAB-E410MA:/media/roni/Local Disk/www/07_github-arkanin-ams-repoadit/apps/api$ php artisan migrate:fresh --seed

  Dropping all tables ...................................................................... 505.73ms DONE

   INFO  Preparing database.  

  Creating migration table .................................................................. 60.64ms DONE

   INFO  Running migrations.  

  0001_01_01_000000_create_users_table ...................................................... 54.79ms DONE
  0001_01_01_000001_create_cache_table ...................................................... 21.64ms DONE
  0001_01_01_000002_create_jobs_table ....................................................... 63.28ms DONE
  2024_01_10_create_color_palettes_table .................................................... 19.82ms DONE
  2024_01_11_add_dark_colors_to_color_palettes ............................................... 2.74ms DONE
  2025_10_23_000000_create_audit_logs_table ................................................. 32.04ms DONE
  2025_10_23_143727_create_permission_tables ................................................ 66.86ms DONE
  2025_10_27_051832_create_personal_access_tokens_table ..................................... 21.90ms DONE
  2025_10_29_000001_create_programs_table ................................................... 29.04ms DONE
  2025_10_29_000002_create_orders_table ..................................................... 24.00ms DONE
  2025_10_29_000003_create_order_items_table ................................................ 24.54ms DONE
  2025_12_20_155834_add_user_stamps_to_tables ............................................... 73.71ms DONE
  2025_12_21_082142_create_cbt_tables ....................................................... 78.86ms DONE
  2025_12_23_151249_create_branches_table ................................................... 12.50ms DONE
  2025_12_23_151254_add_branch_id_to_users_table ............................................. 7.34ms DONE
  2025_12_23_152228_create_pages_table ...................................................... 19.65ms DONE
  2025_12_23_152228_create_posts_table ...................................................... 15.59ms DONE
  2025_12_24_000001_create_mentors_tables ................................................... 49.27ms DONE
  2025_12_24_000002_create_curriculum_tables ................................................ 33.39ms DONE
  2025_12_24_000003_create_finance_tables ................................................... 36.78ms DONE
  2025_12_26_000001_create_menus_table ...................................................... 29.76ms DONE
  2026_02_15_025811_add_social_id_to_users_table ............................................ 11.28ms DONE
  2026_07_31_000005_add_seed_key_to_menus_table .............................................. 6.77ms DONE
  2026_08_20_000001_create_program_classification_tables ................................... 122.60ms DONE
  2026_08_20_000002_create_program_delivery_tables ......................................... 101.53ms DONE
  2026_08_20_000003_create_program_access_tables ........................................... 174.08ms DONE
  2026_08_20_000004_create_access_code_tables ............................................... 73.49ms DONE
  2026_08_21_000001_extend_component_catalog_tables ......................................... 34.29ms DONE
  2026_08_21_000002_create_program_component_content_tables ................................. 74.91ms DONE
  2026_08_21_000003_extend_program_lessons_for_media ........................................ 11.40ms DONE
  2026_08_21_000004_add_permission_to_menus .................................................. 6.51ms DONE
  2026_09_21_000001_standardize_question_types .............................................. 14.09ms DONE
  2026_09_21_000002_create_wallets_and_withdrawals_tables ................................... 58.77ms DONE
  2026_09_21_000003_create_attendances_session_logs_and_mentor_applications ................. 56.07ms DONE
  2026_09_22_000001_create_gamification_and_store_tables .................................... 71.85ms DONE
  2026_09_22_000002_add_branch_id_to_operational_tables ..................................... 68.70ms DONE
  2026_09_22_000003_add_deleted_at_to_program_components_table ............................... 4.50ms DONE
  2026_09_22_010800_create_telescope_entries_table .......................................... 48.05ms DONE
  2026_09_23_000001_create_user_profiles_table .............................................. 16.78ms DONE
  2026_10_26_000001_drop_unique_from_program_components_table ................................ 7.00ms DONE
  2026_10_26_000002_create_assessment_contexts_and_upgrade_questions_table .................. 53.41ms DONE
  2026_10_26_000003_upgrade_exam_packages_and_sections_for_blueprint_builder ................ 70.40ms DONE
  2026_10_26_000004_create_proctoring_and_item_analysis_tables ............................. 126.99ms DONE
  2026_10_26_000005_create_installments_and_physical_rooms_tables ........................... 73.34ms DONE
  2026_10_26_000006_create_wallet_holds_and_database_maintenance_tables ..................... 62.64ms DONE
  2026_10_28_000001_upgrade_media_assets_for_central_library ................................ 27.09ms DONE
  2026_11_15_000001_enhance_questions_review_and_gamification_table ......................... 24.28ms DONE
  2026_11_15_000002_create_exam_room_sessions_and_roster_tables ............................. 93.15ms DONE
  2026_11_15_000003_create_irt_parameter_logs_table ......................................... 41.48ms DONE
  2026_12_07_000001_upgrade_mentor_schedules_for_available_time ............................. 55.73ms DONE
  2026_12_07_000002_create_schedule_components_and_evaluations_tables ...................... 100.77ms DONE
  2026_12_07_000003_create_program_external_links_table ..................................... 35.15ms DONE
  2026_12_07_000004_create_certificate_templates_and_upgrade_certificates ................... 55.75ms DONE
  2026_12_07_000005_align_warm_monochrome_default_palette ................................... 47.91ms DONE


   INFO  Seeding database.  

  Database\Seeders\RolesSeeder ................................................................... RUNNING  
  Database\Seeders\RolesSeeder ............................................................. 3,282 ms DONE  

  Database\Seeders\ComponentDefinitionSeeder ..................................................... RUNNING  
  Database\Seeders\ComponentDefinitionSeeder .................................................. 80 ms DONE  

  Database\Seeders\ProgramSeeder ................................................................. RUNNING  
  Database\Seeders\ProgramSeeder ............................................................. 133 ms DONE  

  Database\Seeders\CbtSeeder ..................................................................... RUNNING  

   ValueError 

  "mcq" is not a valid backing value for enum App\Enums\QuestionType

  at vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasAttributes.php:1253
    1249▕      */
    1250▕     protected function getEnumCaseFromValue($enumClass, $value)
    1251▕     {
    1252▕         return is_subclass_of($enumClass, BackedEnum::class)
  ➜ 1253▕                 ? $enumClass::from($value)
    1254▕                 : constant($enumClass.'::'.$value);
    1255▕     }
    1256▕ 
    1257▕     /**

      +10 vendor frames 

  11  database/seeders/CbtSeeder.php:25
      Illuminate\Database\Eloquent\Model::__callStatic()
      +8 vendor frames 

  20  database/seeders/DatabaseSeeder.php:20
      Illuminate\Database\Seeder::call()

roni@roni-VivoBook-ASUSLaptop-E410MAB-E410MA:/media/roni/Local Disk/www/07_github-arkanin-ams-repoadit/apps/api$ 