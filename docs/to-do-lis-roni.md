# To-Do List Perbaikan & Penyelarasan Dokumentasi (Roni)

Dokumen ini membandingkan klaim pada dokumentasi di folder `docs/` dengan kondisi kode aktual di repositori, lalu merangkum langkah perbaikan prioritas lengkap dengan **daftar path file** dan **prompt siap pakai** untuk AI assistant (Gemini, ChatGPT, Claude, dll.).

---

## 1. Ringkasan Perbandingan Dokumentasi (`docs/`) vs Kode Aktual

| Aspek | Klaim di Dokumentasi (`docs/`) | Kondisi Kode Aktual | Status |
| :--- | :--- | :--- | :--- |
| **Status Keseluruhan (`docs/to-do-list.md`)** | Tahap 1–6 (termasuk QA, Concurrency Lock, & Security Hardening) diklaim **100% Selesai**. | Masih ada celah otorisasi admin/CBT, race condition dompet, dan query SQL error di produksi PostgreSQL. | ❌ Belum sesuai |
| **Keamanan CBT & Proctoring (`docs/api/monitor-proctoring.md`)** | Endpoint `/assessment/proctor/live` mensyaratkan permission `manage_global_settings \| manage_learning_content`. | Grup `Route::prefix('assessment')` di `apps/api/routes/api.php` hanya memakai `auth:sanctum` tanpa middleware `permission:`, dan `Question` tidak menyembunyikan `answer_key`. | ❌ Celah Keamanan |
| **Database Manager (`docs/api/database-manager.md`)** | Endpoint `/admin/database/*` mensyaratkan `manage_global_settings` dan menjalankan reindex/vacuum/backup. | Route dipasang di grup `finance` via path relatif `../admin/database/*`, serta `reindex_transactions`, `vacuum_analyze`, dan `backup_snapshot` hanya stub tanpa eksekusi DB nyata. | ❌ Tidak sesuai |
| **Endpoint Porting UI AI Studio (`docs/api/ai-studio-ui-api-spec.md`)** | Sudah memetakan endpoint P0 & P1 yang belum ada di Laravel (`missions`, `checkout`, `programs/tags`, `orders/cancel|refund`, `workspace/booking-requests`, dll.). | `apps/web/src/lib/api.ts` sudah memanggil endpoint tersebut, tetapi route-nya belum ada di `apps/api/routes/api.php` (sehingga 404). | ⚠️ Sesuai spec, perlu implementasi |
| **Mekanisme Sesi (`docs/session_management_analysis.md`)** | Merekomendasikan Sanctum SPA HttpOnly cookie atau konsistensi Bearer token. | `bootstrap/app.php` mengaktifkan `statefulApi()`, tetapi `config/cors.php` set `supports_credentials => false` dan web memakai `localStorage` Bearer token. | ⚠️ Perlu diselaraskan |
| **Standar Database (`docs/database-standard.md`)** | Tabel wajib `id`, `row_status`, `created_at`, `created_by`, `updated_at`, `updated_by` + index. | Sebagian tabel/controller lama (`orders` pakai `total`, `programs` pakai `status`) tidak cocok dengan `DashboardController` & `ReportController` yang memanggil `total_amount` / `active`. | ❌ Bug Runtime |
| **Test Suite (`docs/to-do-list.md` Tahap 6)** | Diklaim selesai untuk audit kualitas, concurrency, dan CBT. | 44 feature test ada, tetapi modul sensitif (`Question`, `LiveProctor`, `Transaction approve/reject`, `Wallet withdrawal`, `MentorApplication`, `PhysicalRoom`, `DashboardController`, `ReportController`) belum punya feature test. | ⚠️ Celah Test |

---

## 2. Daftar Tugas Perbaikan (Urut Prioritas)

### Task 1 — Tutup Celah Otorisasi Route Admin, Keuangan, Rekrutmen & Ruangan
**Prioritas:** Kritis (Keamanan)

**Langkah Perbaikan:**
1. Tambahkan middleware `permission:` pada route `admin/physical-rooms*` dan `admin/mentor-applications*` di `apps/api/routes/api.php`.
2. Hapus duplikasi route `transactions/{id}/approve|reject` dan `withdrawals*` di prefix `admin` (atau beri middleware `permission:finance-transaction.approve|view_finance_analytics` yang konsisten dengan grup `finance`).
3. Tambahkan pengecekan otorisasi eksplisit di controller terkait sebagai defense-in-depth.
4. Buat feature test yang memastikan user role `user`/`student` mendapat HTTP `403`.

**File yang Diperbaiki / Dibuat:**
- Perbaiki: `apps/api/routes/api.php`
- Perbaiki: `apps/api/app/Domain/Finance/TransactionController.php`
- Perbaiki: `apps/api/app/Domain/Finance/WalletController.php`
- Perbaiki: `apps/api/app/Domain/Learning/MentorApplicationController.php`
- Perbaiki: `apps/api/app/Domain/Admin/PhysicalRoomController.php`
- Buat: `apps/api/tests/Feature/AdminEndpointAuthorizationTest.php`

**Prompt Siap Pakai:**
```text
Kamu adalah senior Laravel engineer. Perbaiki celah otorisasi di project Laravel 11 ini:

Masalah:
Di `apps/api/routes/api.php`, grup `Route::prefix('admin')->middleware(['auth:sanctum'])` memiliki beberapa endpoint tanpa middleware `permission:`:
1. `physical-rooms` (`PhysicalRoomController`)
2. `transactions/{id}/approve` dan `transactions/{id}/reject` (`TransactionController`)
3. `withdrawals`, `withdrawals/{id}/approve`, `withdrawals/{id}/reject` (`WalletController`)
4. `mentor-applications`, `mentor-applications/{id}`, `mentor-applications/{id}/status` (`MentorApplicationController`)

Tugas:
1. Periksa permission yang tersedia di seeder role/permission project (`apps/api/database/seeders/`).
2. Pasang middleware `permission:...` yang tepat pada semua route di atas di `apps/api/routes/api.php` (dan hapus duplikat route finance di grup `admin` jika sudah ada di grup `finance`, atau samakan middleware-nya).
3. Tambahkan test baru di `apps/api/tests/Feature/AdminEndpointAuthorizationTest.php` menggunakan Pest untuk memverifikasi bahwa user biasa (`student`/`user`) ditolak dengan status 403, sedangkan role berwenang diizinkan.
4. Jalankan `composer test` di `apps/api` dan pastikan seluruh test lulus.
```

---

### Task 2 — Amankan Endpoint CBT (`/api/v1/assessment/*`) & Sembunyikan `answer_key`
**Prioritas:** Kritis (Keamanan & Integritas Ujian)

**Langkah Perbaikan:**
1. Tambahkan middleware `permission:` pada grup `Route::prefix('assessment')` di `apps/api/routes/api.php` (pisahkan izin pembuat soal/admin vs proctor jika perlu, sesuai `docs/api/monitor-proctoring.md`).
2. Tambahkan `'answer_key'` ke properti `$hidden` pada model `Question` (atau buat `QuestionAdminResource` khusus untuk endpoint admin/bank soal dan `QuestionExamResource` untuk siswa tanpa `answer_key` & `explanation`).
3. Buat feature test bahwa siswa mendapat `403` saat mengakses `/api/v1/assessment/questions`, `/api/v1/assessment/proctor/live`, dan `/api/v1/assessment/results/{id}/export-csv`.

**File yang Diperbaiki / Dibuat:**
- Perbaiki: `apps/api/routes/api.php`
- Perbaiki: `apps/api/app/Models/Question.php`
- Perbaiki: `apps/api/app/Domain/CBT/QuestionController.php`
- Perbaiki: `apps/api/app/Domain/CBT/LiveProctorController.php`
- Buat: `apps/api/tests/Feature/AssessmentAuthorizationTest.php`

**Prompt Siap Pakai:**
```text
Kamu adalah senior Laravel engineer. Tutup celah keamanan pada modul CBT di `apps/api`:

Masalah:
1. Di `apps/api/routes/api.php`, grup `Route::prefix('assessment')->middleware('auth:sanctum')` tidak memiliki middleware `permission:`. Siapa pun yang login (termasuk siswa) bisa membaca bank soal, kunci jawaban, data live proctor, dan melakukan aksi proctor.
2. Model `apps/api/app/Models/Question.php` tidak menyembunyikan `answer_key` pada serialisasi default.

Tugas:
1. Cek permission yang sudah ada untuk CBT/Learning/Proctoring di seeder permission (`apps/api/database/seeders/`).
2. Lindungi seluruh route di grup `assessment` pada `apps/api/routes/api.php` dengan middleware `permission:...` yang sesuai (selaraskan dengan `docs/api/monitor-proctoring.md` dan `docs/api/master-assessment.md`).
3. Pastikan `Question` menyembunyikan `answer_key` dari serialisasi publik/siswa, sementara admin/pembuat soal tetap bisa melihatnya di endpoint bank soal melalui Resource atau `makeVisible(['answer_key'])`.
4. Buat Pest feature test di `apps/api/tests/Feature/AssessmentAuthorizationTest.php` yang menguji bahwa siswa mendapat 403 di endpoint bank soal dan live proctor, dan admin/mentor berwenang mendapat 200.
5. Jalankan `composer test` dan pastikan lulus.
```

---

### Task 3 — Perbaiki Bug Query SQL di `DashboardController` dan `ReportController`
**Prioritas:** Kritis (Bug Runtime 500)

**Langkah Perbaikan:**
1. Di `DashboardController::stats`:
   - Ubah `sum('total_amount')` menjadi `sum('total')` (sesuai kolom tabel `orders`).
   - Ubah `$attemptsQuery->whereHas('user', ...)` menjadi `whereHas('session.user', ...)`.
   - Ubah `Program::where('active', true)` menjadi `Program::where('status', 'PUBLISHED')` (atau pakai scope `Program::published()`).
2. Di `ReportController`:
   - Ubah semua `total_amount` pada query `Order` menjadi `total`.
   - Tambahkan dukungan PostgreSQL (`TO_CHAR(created_at, 'YYYY-MM')`) pada method `custom()` dan `dailyRevenue()`.
3. Buat feature test untuk `DashboardController` dan `ReportController`.

**File yang Diperbaiki / Dibuat:**
- Perbaiki: `apps/api/app/Domain/Admin/DashboardController.php`
- Perbaiki: `apps/api/app/Domain/Finance/ReportController.php`
- Buat: `apps/api/tests/Feature/AdminDashboardAndReportTest.php`

**Prompt Siap Pakai:**
```text
Kamu adalah senior Laravel & PostgreSQL engineer. Perbaiki bug query SQL yang menyebabkan error 500 pada `DashboardController` dan `ReportController`:

Masalah terverifikasi:
1. `apps/api/app/Domain/Admin/DashboardController.php`:
   - Baris 52 memanggil `$ordersQuery->sum('total_amount')`, padahal kolom di tabel `orders` adalah `total`.
   - Baris 58 memanggil `$attemptsQuery->whereHas('user', ...)`, padahal `ExamAttempt` berelasi ke `User` lewat `session.user`.
   - Baris 65 memanggil `Program::where('active', true)`, padahal tabel `programs` memakai kolom `status` (mis. `PUBLISHED`), bukan `active`.
2. `apps/api/app/Domain/Finance/ReportController.php`:
   - Memakai `SUM(total_amount)` pada model `Order` di `custom()`, `dailyRevenue()`, dan `summary()` (seharusnya `total`).
   - Method `custom()` hanya menangani SQLite (`strftime`) dan MySQL (`DATE_FORMAT`), tidak menangani PostgreSQL (`TO_CHAR`).

Tugas:
1. Perbaiki semua query di `DashboardController.php` dan `ReportController.php` agar kompatibel dengan schema migrasi aktual dan mendukung SQLite (testing) maupun PostgreSQL (production).
2. Buat Pest feature test di `apps/api/tests/Feature/AdminDashboardAndReportTest.php` untuk menguji `GET /api/v1/admin/dashboard/stats`, `GET /api/v1/finance/reports/custom`, `GET /api/v1/finance/revenue/daily`, dan `GET /api/v1/finance/revenue/summary`.
3. Jalankan `composer test` dan pastikan semua test lulus.
```

---

### Task 4 — Perbaiki Race Condition Dompet, Takeover PIN, & Guard `related_type` Transaksi
**Prioritas:** Kritis (Keamanan Finansial)

**Langkah Perbaikan:**
1. Di `WalletService::payOrderWithWallet`: lakukan `Order::query()->lockForUpdate()->findOrFail($order->id)` dan cek `$lockedOrder->status === 'paid'` di **dalam** `DB::transaction` agar tidak terjadi double-debit.
2. Di `WalletController::setPin` & `WalletService::setPin`: jika `$user->hasPin()` bernilai `true`, wajibkan validasi `current_pin` (atau `password` akun) sebelum mengubah PIN.
3. Di `WalletService::verifyPin`: lakukan `User::query()->lockForUpdate()->findOrFail($user->id)` di dalam transaksi saat mengecek/menaikkan `pin_failed_attempts`.
4. Di `TransactionController::approve` dan `TransactionController::reject`: pastikan `$transaction->related_type === Order::class` sebelum memuat `Order::find($transaction->related_id)`.

**File yang Diperbaiki / Dibuat:**
- Perbaiki: `apps/api/app/Domain/Finance/WalletService.php`
- Perbaiki: `apps/api/app/Domain/Finance/WalletController.php`
- Perbaiki: `apps/api/app/Domain/Finance/TransactionController.php`
- Perbaiki: `apps/api/tests/Feature/WalletConcurrencyTest.php` (tambahkan skenario pay-order idempoten, ganti PIN wajib PIN lama, dan reject transaksi non-order)

**Prompt Siap Pakai:**
```text
Kamu adalah senior Laravel engineer spesialis transaksi finansial. Lakukan hardening pada sistem dompet dan approval transaksi di `apps/api`:

Masalah:
1. `WalletService::payOrderWithWallet` (`apps/api/app/Domain/Finance/WalletService.php`) tidak mengunci (`lockForUpdate`) baris `Order` dan tidak mengecek ulang `status === 'paid'` di dalam `DB::transaction`, sehingga request paralel bisa mendebit saldo dua kali.
2. `WalletController::setPin` (`apps/api/app/Domain/Finance/WalletController.php`) mengizinkan penggantian PIN tanpa memverifikasi PIN lama atau password saat user sudah memiliki PIN.
3. `WalletService::verifyPin` menaikkan `pin_failed_attempts` tanpa row lock.
4. `TransactionController::approve` dan `reject` (`apps/api/app/Domain/Finance/TransactionController.php`) memakai `$transaction->related_id` untuk mencari `Order` tanpa memeriksa `$transaction->related_type === Order::class`.

Tugas:
1. Perbaiki keempat masalah di atas dengan tetap menjaga response JSON dan status error yang konsisten.
2. Pastikan dokumentasi Swagger pada `WalletController` dan `TransactionController` ikut diperbarui jika ada parameter baru (mis. `current_pin`).
3. Tambahkan test kasus di `apps/api/tests/Feature/WalletConcurrencyTest.php` untuk: (a) membayar order yang sudah paid ditolak tanpa debit ulang, (b) ubah PIN tanpa `current_pin` ditolak saat PIN sudah ada, (c) `TransactionController::reject` pada transaksi non-order tidak membatalkan Order dengan ID yang sama.
4. Jalankan `composer test` dan pastikan lulus.
```

---

### Task 5 — Pindahkan & Perbaiki `DatabaseManagerController`
**Prioritas:** Tinggi (Keamanan & Integritas Audit)

**Langkah Perbaikan:**
1. Pindahkan route `database/metrics` dan `database/execute` dari grup `finance` (yang memakai path relatif `../admin/database/*`) ke dalam grup `admin` dengan middleware `permission:manage_global_settings` (sesuai `docs/api/database-manager.md`).
2. Di `DatabaseManagerController::executeAction`: hapus aksi palsu/stub (`reindex_transactions`, `vacuum_analyze`, `backup_snapshot`) atau implementasikan secara nyata khusus PostgreSQL dengan pengecekan driver yang aman; jangan mencatat status `success` jika tidak ada aksi yang dijalankan.
3. Sinkronkan `docs/api/database-manager.md` dengan perilaku aktual.

**File yang Diperbaiki / Dibuat:**
- Perbaiki: `apps/api/routes/api.php`
- Perbaiki: `apps/api/app/Domain/System/DatabaseManagerController.php`
- Perbaiki: `docs/api/database-manager.md`
- Buat: `apps/api/tests/Feature/DatabaseManagerTest.php`

**Prompt Siap Pakai:**
```text
Perbaiki implementasi Database Manager di `apps/api`:

Masalah:
1. Di `apps/api/routes/api.php` (baris 415-416), route `../admin/database/metrics` dan `../admin/database/execute` berada di dalam grup `finance` dan hanya diproteksi permission finance, padahal `docs/api/database-manager.md` mensyaratkan `manage_global_settings` di bawah `/api/v1/admin/database`.
2. Di `apps/api/app/Domain/System/DatabaseManagerController.php`, hanya `clear_cache` yang menjalankan aksi nyata (`Cache::flush()`), sedangkan `reindex_transactions`, `vacuum_analyze`, dan `backup_snapshot` hanya mengembalikan pesan sukses palsu.

Tugas:
1. Pindahkan kedua route tersebut ke grup `admin` di `apps/api/routes/api.php` dengan middleware `permission:manage_global_settings`.
2. Di `DatabaseManagerController::executeAction`, perbaiki agar aksi yang didukung benar-benar mengeksekusi perintah yang valid (mis. `clear_cache` dan `vacuum_analyze` untuk `pgsql`) atau batasi enum hanya pada aksi yang benar-benar diimplementasikan, dan perbarui anotasi OpenAPI serta `docs/api/database-manager.md`.
3. Buat feature test di `apps/api/tests/Feature/DatabaseManagerTest.php` untuk otorisasi (403 untuk non-admin/finance, 200 untuk superadmin) dan eksekusi `clear_cache`.
4. Jalankan `composer test`.
```

---

### Task 6 — Implementasi Endpoint P0 yang Hilang dari Porting UI AI Studio
**Prioritas:** Tinggi (Fungsionalitas Frontend)

**Langkah Perbaikan:**
1. Implementasikan endpoint P0 sesuai kontrak di `docs/api/ai-studio-ui-api-spec.md`:
   - `GET /api/v1/programs/tags` (daftarkan **sebelum** `GET /api/v1/programs/{program}`!).
   - `GET /api/v1/wallet/transactions/{id}` (dengan cek kepemilikan wallet user).
   - `POST /api/v1/orders/{id}/cancel` dan `POST /api/v1/orders/{id}/refund`.
   - `POST /api/v1/store/orders/{id}/cancel`, `confirm-received`, dan `refund`.
   - `GET /api/v1/missions/me`, `POST /api/v1/missions/streak/check-in`, `POST /api/v1/missions/{missionId}/claim`, `POST /api/v1/points/pin`.
   - `GET /api/v1/checkout/config` dan `POST /api/v1/checkout/validate-voucher`.
2. Pastikan setiap tabel baru mematuhi `docs/database-standard.md` (`id`, `row_status`, `created_at`, `created_by`, `updated_at`, `updated_by`, index) dan setiap controller memiliki anotasi Swagger serta dokumentasi `docs/api/*.md`.

**File yang Diperbaiki / Dibuat:**
- Perbaiki: `apps/api/routes/api.php`
- Perbaiki: `apps/api/app/Domain/Sales/ProgramController.php` (atau controller tag publik)
- Perbaiki: `apps/api/app/Domain/Sales/OrderController.php`
- Perbaiki: `apps/api/app/Domain/Store/StoreController.php`
- Perbaiki: `apps/api/app/Domain/Finance/WalletController.php`
- Perbaiki: `apps/api/app/Domain/Gamification/PointController.php`
- Buat: `apps/api/app/Domain/Gamification/MissionController.php` (+ migrasi & model `missions`, `user_missions`, `user_streaks` jika belum ada)
- Buat: `apps/api/app/Domain/Sales/CheckoutController.php`
- Buat: `apps/api/tests/Feature/AiStudioP0EndpointsTest.php`
- Perbaiki/Buat: `docs/api/ai-studio-ui-api-spec.md` (tandai status terimplementasi) & `docs/api/missions.md`

**Prompt Siap Pakai:**
```text
Kamu adalah senior Laravel engineer. Implementasikan endpoint P0 yang saat ini dipanggil oleh frontend `apps/web/src/lib/api.ts` tetapi belum ada di `apps/api/routes/api.php`.

Rujukan kontrak wajib:
- `docs/api/ai-studio-ui-api-spec.md`
- `docs/plans/2026-12-27-ai-studio-next16-api-port.md`
- `docs/database-standard.md` (wajib kolom `id`, `row_status`, `created_at`, `created_by`, `updated_at`, `updated_by` + trait `UserStamps` untuk tabel baru)
- `.agent/rules/standard-code.md` (wajib anotasi Swagger/OpenAPI dan update docs)

Tugas (kerjakan bertahap per modul):
1. Daftarkan `GET /api/v1/programs/tags` SEBELUM `GET /api/v1/programs/{program}` di `apps/api/routes/api.php`.
2. Implementasikan `GET /api/v1/wallet/transactions/{id}` (wajib cek kepemilikan user), `POST /api/v1/orders/{id}/cancel`, `POST /api/v1/orders/{id}/refund`, `POST /api/v1/store/orders/{id}/cancel`, `POST /api/v1/store/orders/{id}/confirm-received`, `POST /api/v1/store/orders/{id}/refund` dengan `DB::transaction` dan validasi state transition.
3. Implementasikan `GET /api/v1/missions/me`, `POST /api/v1/missions/streak/check-in`, `POST /api/v1/missions/{missionId}/claim`, `POST /api/v1/points/pin`, `GET /api/v1/checkout/config`, dan `POST /api/v1/checkout/validate-voucher` sesuai payload pada `docs/api/ai-studio-ui-api-spec.md`.
4. Tambahkan anotasi Swagger di setiap controller dan tulis Pest feature test di `apps/api/tests/Feature/AiStudioP0EndpointsTest.php` (uji 401, 403 kepemilikan, 422 state invalid, dan 200 happy path).
5. Jalankan `composer test` dan pastikan semua lulus.
```

---

### Task 7 — Implementasi Endpoint P1 Penjadwalan Workspace & Booking Request
**Prioritas:** Sedang (Fungsionalitas Lanjutan)

**Langkah Perbaikan:**
1. Implementasikan endpoint P1 sesuai `docs/api/ai-studio-ui-api-spec.md`:
   - Student: `GET /workspace/schedules`, `GET/PUT /workspace/schedule-preferences`, `GET/PUT /workspace/schedule-note`, `GET /workspace/schedule-quotas`, `GET /workspace/available-mentor-slots`, `GET/POST /workspace/booking-requests`, `POST /workspace/booking-requests/{id}/cancel`.
   - Mentor: `GET/POST/PATCH/DELETE /mentor/available-times`, `GET /mentor/booking-requests`, `POST /mentor/booking-requests/{id}/respond`.
   - Admin: `GET /admin/booking-requests`, `POST /admin/booking-requests/{id}/review`.
2. Tambahkan validasi FormRequest ketat, otorisasi kepemilikan/role, dan `UserStamps`.

**File yang Diperbaiki / Dibuat:**
- Perbaiki: `apps/api/routes/api.php`
- Buat: `apps/api/app/Domain/Workspace/WorkspaceScheduleController.php` (atau pecah per resource)
- Buat: `apps/api/app/Domain/Workspace/WorkspaceBookingRequestController.php`
- Perbaiki/Buat: Controller mentor & admin booking requests di `apps/api/app/Domain/Learning/` dan `apps/api/app/Domain/Admin/`
- Buat: Migrasi & Model untuk `workspace_schedule_preferences`, `workspace_schedule_notes`, `mentor_booking_requests` (dengan `UserStamps` & `row_status`)
- Buat: `apps/api/tests/Feature/WorkspaceBookingFlowTest.php`
- Buat: `docs/api/workspace-booking.md`, `docs/user-guide/workspace-booking.md`, `docs/dev-guide/workspace-booking.md`

**Prompt Siap Pakai:**
```text
Implementasikan endpoint P1 Workspace Scheduling & Mentor Booking Request sesuai `docs/api/ai-studio-ui-api-spec.md` dan `apps/web/src/lib/api.ts`:

Endpoints yang harus dibuat di `apps/api/routes/api.php`:
- Student (`workspace/*`): `GET /workspace/schedules`, `GET|PUT /workspace/schedule-preferences`, `GET|PUT /workspace/schedule-note`, `GET /workspace/schedule-quotas`, `GET /workspace/available-mentor-slots`, `GET|POST /workspace/booking-requests`, `POST /workspace/booking-requests/{id}/cancel`.
- Mentor (`mentor/*`): `GET|POST|PATCH|DELETE /mentor/available-times`, `GET /mentor/booking-requests`, `POST /mentor/booking-requests/{id}/respond`.
- Admin (`admin/*`): `GET /admin/booking-requests`, `POST /admin/booking-requests/{id}/review` (dengan middleware `permission:` yang sesuai).

Aturan wajib:
- Ikuti `docs/database-standard.md` (kolom `id`, `row_status`, `created_at`, `created_by`, `updated_at`, `updated_by` + index) dan gunakan trait `UserStamps`.
- Gunakan FormRequest untuk validasi ketat, `DB::transaction` untuk perubahan status booking, dan pastikan siswa/mentor hanya bisa mengakses data miliknya.
- Tambahkan anotasi Swagger dan buat dokumentasi di `docs/api/workspace-booking.md`, `docs/user-guide/workspace-booking.md`, serta `docs/dev-guide/workspace-booking.md`.
- Buat Pest feature test alur booking end-to-end (student request -> mentor respond -> admin review) di `apps/api/tests/Feature/WorkspaceBookingFlowTest.php` dan jalankan `composer test`.
```

---

### Task 8 — Bersihkan File Sampah, Rapikan Dependensi, & Standarisasi Role/CORS
**Prioritas:** Sedang (Kebersihan Repo & Konsistensi)

**Langkah Perbaikan:**
1. Hapus file sampah ter-commit di `apps/api/`: `edutech`, `admin`, `analytics`, `branch`, `finance`, `test_boot.php`, lalu perbarui `apps/api/.gitignore`.
2. Hapus `shadcn-ui` dari `dependencies` di `apps/web/package.json` dan evaluasi penghapusan `package.json` + `package-lock.json` duplikat di root repo.
3. Pindahkan `barryvdh/laravel-debugbar` & `laravel/telescope` ke `require-dev` di `apps/api/composer.json` (jika tidak sengaja dipakai di production).
4. Standarisasi role `superadmin` (hapus variasi `super_admin`) di `AmsConsolidationController.php` dan `useAuthStore.ts`.
5. Hapus fungsi global `StrSlug()` di `AssessmentReportController.php` dan ganti dengan `Str::slug()`.
6. Selaraskan `bootstrap/app.php` (`statefulApi()`) dengan `config/cors.php` (`supports_credentials`).

**File yang Diperbaiki / Dihapus:**
- Hapus: `apps/api/edutech`, `apps/api/admin`, `apps/api/analytics`, `apps/api/branch`, `apps/api/finance`, `apps/api/test_boot.php`
- Perbaiki: `apps/api/.gitignore`
- Perbaiki: `apps/web/package.json`
- Hapus (opsional setelah cek): `package.json`, `package-lock.json` (root)
- Perbaiki: `apps/api/composer.json`
- Perbaiki: `apps/api/app/Domain/Admin/AmsConsolidationController.php`
- Perbaiki: `apps/web/src/store/useAuthStore.ts`
- Perbaiki: `apps/api/app/Domain/CBT/AssessmentReportController.php`
- Perbaiki: `apps/api/bootstrap/app.php` atau `apps/api/config/cors.php`

**Prompt Siap Pakai:**
```text
Lakukan pembersihan dan standarisasi konfigurasi pada monorepo ini:

1. Hapus file sampah yang ter-commit di `apps/api/`: `edutech`, `admin`, `analytics`, `branch`, `finance`, dan `test_boot.php`, lalu pastikan `*.sqlite` dan file DB lokal masuk `.gitignore`.
2. Hapus `"shadcn-ui"` dari `dependencies` di `apps/web/package.json` (itu adalah package CLI, bukan runtime library). Cek apakah `package.json` di root repo dipakai; jika hanya duplikat dependensi `apps/web`, hapus `package.json` dan `package-lock.json` di root.
3. Standarisasi pengecekan role `superadmin` di `apps/api/app/Domain/Admin/AmsConsolidationController.php` dan `apps/web/src/store/useAuthStore.ts` agar konsisten dengan `CheckPermission.php` (hanya `superadmin`).
4. Ganti pemanggilan `StrSlug(...)` di `apps/api/app/Domain/CBT/AssessmentReportController.php` dengan `Illuminate\Support\Str::slug(...)` dan hapus fungsi `StrSlug()`.
5. Selaraskan konfigurasi Sanctum/CORS (`apps/api/bootstrap/app.php` dan `apps/api/config/cors.php`) untuk auth Bearer token.
6. Verifikasi dengan menjalankan `composer test` di `apps/api` serta `npm exec tsc -- --noEmit` dan `npm run test:program-contract` di `apps/web`.
```

---

### Task 9 — Pecah Monolit `apps/web/src/lib/api.ts` & Tambahkan CI/CD GitHub Actions
**Prioritas:** Rendah–Sedang (Maintainability & Otomasi)

**Langkah Perbaikan:**
1. Pecah `apps/web/src/lib/api.ts` (2.203 baris) menjadi modul per domain di `apps/web/src/lib/api/` (`client.ts`, `auth.ts`, `sales.ts`, `workspace.ts`, `cbt.ts`, `wallet.ts`, `learning.ts`, `admin.ts`, `missions.ts`, `store.ts`) dan tetap ekspor `api` serta `apiClient` dari `apps/web/src/lib/api.ts` agar backward-compatible.
2. Buat `.github/workflows/ci.yml` untuk menjalankan `composer test`, `npx tsc --noEmit`, dan `npm run test:program-contract` pada setiap PR/push ke `main`.
3. Perbarui tautan path lokal Windows (`file:///d:/...`) dan status progres di `docs/to-do-list.md`, `docs/README.md`, dan `docs/plans/TODO-ams-admin-menus.md` agar akurat dan portabel.

**File yang Diperbaiki / Dibuat:**
- Perbaiki: `apps/web/src/lib/api.ts`
- Buat: `apps/web/src/lib/api/*.ts`
- Buat: `.github/workflows/ci.yml`
- Perbaiki: `docs/to-do-list.md`, `docs/README.md`, `docs/plans/TODO-ams-admin-menus.md`

**Prompt Siap Pakai:**
```text
Lakukan refactoring modularisasi API client frontend dan setup CI minimal:

1. Pecah `apps/web/src/lib/api.ts` (2.203 baris) menjadi modul per domain di folder `apps/web/src/lib/api/` (mis. `axios.ts`, `auth.ts`, `sales.ts`, `workspace.ts`, `cbt.ts`, `wallet.ts`, `learning.ts`, `admin.ts`, `store.ts`, `missions.ts`).
2. Pertahankan `export { api, apiClient, deduplicatedGet }` di `apps/web/src/lib/api.ts` agar tidak ada import komponen yang rusak.
3. Buat `.github/workflows/ci.yml` yang menjalankan:
   - Backend (`apps/api`): setup PHP 8.2+, `composer install`, `composer test`
   - Frontend (`apps/web`): setup Node 20, `npm ci`, `npm exec tsc -- --noEmit`, `npm run test:program-contract`
4. Verifikasi di lokal dengan `npm exec tsc -- --noEmit` dan `npm run test:program-contract` di `apps/web`.
```
