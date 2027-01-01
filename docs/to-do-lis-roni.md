# To-Do List Perbaikan & Penyelarasan Dokumentasi (Roni)

Dokumen ini membandingkan klaim pada dokumentasi di folder `docs/` dengan kondisi kode aktual di repositori, lalu merangkum langkah perbaikan prioritas lengkap dengan **daftar path file** dan **prompt siap pakai** untuk AI assistant (Gemini, ChatGPT, Claude, dll.).

## Pembaruan Rencana Terbaru (28 Desember 2026)

Bagian ini menjadi rencana eksekusi terbaru dan melengkapi Task 1–9. Sebelum mengerjakan task lama, verifikasi ulang kondisi kode karena beberapa pernyataan pada versi dokumen sebelumnya sudah tidak persis:

- Route bank soal dan blueprint di `apps/api/routes/api.php` sudah memiliki permission pada sebagian besar endpoint, tetapi route Context, sesi, proctor, laporan, dan analisis perlu diaudit per endpoint; jangan menganggap seluruh prefix `assessment` aman hanya karena route tertentu sudah dilindungi.
- Model `Question` saat ini tidak memiliki `$hidden = ['answer_key']`; tetap perlu dipastikan desain Resource admin vs Resource ujian/siswa dan tidak hanya mengandalkan `$hidden`.
- Dokumen lama menyebut endpoint P0/P1 tertentu belum ada; status aktual wajib dicek dari `Route::get/list`/`route:list`, bukan dari satu dokumen saja.
- Prioritas keamanan/data tetap mendahului fitur planned.

### Urutan eksekusi rekomendasi

1. **P0 — Stabilisasi keamanan/data:** otorisasi route, exposure `answer_key`, financial races, query PostgreSQL, dan test authorization.
2. **P0 — Fungsionalitas kontrak API:** endpoint P0/P1 yang benar-benar hilang menurut route aktual dan kontrak frontend.
3. **P1 — Integritas alur bisnis:** integrasi end-to-end program, pembayaran/cicilan, enrollment, CBT, presensi, dan sertifikat.
4. **P1 — Ketahanan CBT:** PWA/IndexedDB, anti-loss/offline sync, token/session integrity, dan pengujian gangguan jaringan.
5. **P2 — Fitur tertinggal PRD:** point expiry/burn policy, backup/restore, menu Planned/Partial, dan penerapan KPI.
6. **P2 — Maintainability:** pemecahan API client, CI/CD, dokumentasi sinkron, dan performance/load test.

### Dependensi lintas task

- Task otorisasi harus diselesaikan sebelum membuka route P0/P1 pada UI.
- Perbaikan schema/query laporan harus selesai sebelum test dashboard/report dijadikan gate CI.
- State machine order/payment/wallet harus disepakati sebelum implementasi cancel/refund P0.
- Uji alur CBT harus menunggu permission bank soal, blueprint, sesi, proctor, dan resource jawaban selesai.
- Offline sync CBT harus memiliki owner service/backend yang sama dengan perhitungan submit dan tidak boleh menjadi jalur jawaban yang mengejar race/duplication.
- Backup/restore harus memiliki approval, audit, dan prosedur disaster recovery; jangan hanya menampilkan stub sukses.

### Kriteria penerimaan lintas rencana

- Tidak ada endpoint sensitif yang dapat diakses hanya dengan autentikasi tanpa permission/ownership yang tepat.
- Respons siswa tidak memuat `answer_key`, kunci rahasia, jawaban pembuat, atau pembahasan yang seharusnya dibatasi.
- Operasi finansial idempoten dan aman dari request paralel; state transition yang tidak sah ditolak.
- Query backend lulus pada PostgreSQL production dan SQLite/Pest test sesuai database yang digunakan.
- Tidak ada pesan sukses palsu untuk aksi Database Manager atau maintenance.
- Perubahan API selalu memiliki test, dokumentasi Swagger/manual, dan update frontend ketika kontrak berubah.
- Alur prioritas memiliki feature test end-to-end dan tidak hanya unit test/compile pass.

### Implementasi Pengajuan Perubahan Cabang (31 Desember 2026)

- [x] Pengajuan perubahan cabang akun dan cabang operasional mentor dengan alasan wajib, riwayat, dan keputusan reviewer berbasis permission serta scope cabang.
- [x] Menutup perubahan langsung melalui profil, Admin Users, dan Admin Mentors; penetapan awal saat pembuatan akun/mentor tetap didukung.
- [x] Jadwal dan sesi baru memakai cabang operasional mentor (fallback ke cabang akun); data jadwal/sesi lama tidak dipindahkan.
- [x] Feature test backend, UI profil dan antrean reviewer, serta kontrak API: [Branch Change Requests API](./api/branch-change-requests.md).

---

## Pemetaan File Alur Bisnis

Tabel ini membantu menelusuri fitur dari UI hingga database. Jalur utama selalu dimulai dari route, lalu controller/action/service, model/migrasi, UI/store, test, dan dokumentasi.

| Alur bisnis | Frontend utama | Backend/route utama | Data/migrasi utama | API/docs/test utama |
| --- | --- | --- | --- | --- |
| Katalog program & pembelian | `apps/web/src/app/**/program*`, `apps/web/src/components/programs/**`, `apps/web/src/store/useSalesStore.ts`, `apps/web/src/lib/api.ts` | `apps/api/routes/api.php`; `app/Domain/Sales/ProgramController.php`; `app/Domain/Sales/OrderController.php`; `app/Domain/Admin/ProgramController.php`; actions `app/Actions/Programs/**` | `Program`, `ProgramTag/Tag`, `Order`, `OrderItem`, migrasi `program*`, `orders*` | `docs/api/ai-studio-ui-api-spec.md`, `docs/program-workspace-api.md`; `tests/Feature/ProgramCatalogTest.php`, `ProgramAcquisitionTest.php`, `StudentEnrollmentFlowTest.php` |
| Program Builder & Workspace | `apps/web/src/components/admin/views/Programs/**`; `apps/web/src/components/programs/ProgramLearningPathView.tsx`; `apps/web/src/store/useWorkspaceStore.ts` | `app/Domain/Admin/Program*Controller.php`; `app/Actions/Programs/**`; `app/Domain/Workspace/**`; `ProgramWorkspaceController`/policy sesuai route | `Program`, `ProgramComponent`, `ProgramModule`, `ProgramLesson`, `ProgramAccess`, `ProgramSection`, `ProgramBatch`, `ProgramSession` | `docs/plans/2026-08-20-PRD-refactor-programs-workspace.md`; `docs/plans/2026-08-20-program-workspace-refactor-implementation.md`; `program-workspace-api.md`; test `Program*`, `Workspace*` |
| Enrollment, entitlement & cicilan | UI Workspace, enrollment/progress dan form cicilan pada view admin; `useWorkspaceStore.ts`, `useSalesStore.ts` | `app/Actions/Access/**`; `app/Domain/Admin/ProgramAccessController.php`; `app/Domain/Access/**`; route `access/*`, `workspace/*`, `admin/program-accesses/*` | `ProgramAccess`, `EnrollmentInstallmentTracker`, `ProgramInstallment`, tabel payment/order | `docs/api/installment-lock.md`, user/dev guide terkait; `CertificateAndEnrollmentLifecycleTest.php`, `ProgramAccess*Test.php`, `StudentEnrollmentFlowTest.php` |
| Wallet, pembayaran & pencairan | `apps/web/src/components/wallet/**`; store/halaman wallet dan finance | `app/Domain/Finance/WalletController.php`, `WalletService.php`, `TransactionController.php`, `WalletHoldController.php`; route `wallet/*`, `finance/*` | `Wallet`, `WalletTransaction`, `Transaction`, `WithdrawalRequest`, `WalletHold` serta migrasi finance/wallet | `docs/api/wallet-holds.md`; `docs/session_management_analysis.md`; `WalletConcurrencyTest.php`, finance feature tests |
| Keuangan/reporting | `apps/web/src/components/admin/views/finance/**`; `useFinanceStore.ts` | `DashboardController.php`, `ReportController.php`, `InvoiceController.php`, `TransactionController.php`, `Finance orders` routes | `Order`, `Invoice`, `Transaction`, finance ledger/holds, audit stamps | `docs/api/database-manager.md`, docs finance/store; test dashboard/report dan finance yang relevan |
| CBT/assessment | admin assessment/blueprint dan exam UI; `useExamStore.ts`; view admin CBT | `apps/api/routes/api.php` prefix `assessment/*` dan `exams/*`; `app/Domain/CBT/**`; `app/Support/CBT/**` | `Question`, `QuestionBank`, `AssessmentContext`, blueprint/package/section tables, attempts/responses, session/proctor/item analysis | `docs/api/master-assessment.md`, `component-assessments.md`, `monitor-proctoring.md`, `assessment-sessions.md`; CBT/Pest tests |
| Jadwal, ruangan, presensi & booking | admin schedule/rooms/views dan workspace schedule/mentor UI | `ScheduleController.php`, `ScheduleComponentController.php`, `PhysicalRoomController.php`, workspace/mentor/admin booking routes | `PhysicalRoom`, `MentorSchedule`, `ProgramSessionDefinition`, `ScheduledClassSession`, `SessionAttendanceRecord` | `docs/api/physical-rooms.md`, `schedule-and-link-components.md`; schedule/workspace tests |
| Store dan gamifikasi | store UI; `apps/web/src/store/useCartStore.ts`; admin Store views | `StoreController.php`, `StoreAdminController.php`, mission/points controller sesuai route; `finance/orders/*` untuk pemisahan domain bila perlu | `StoreProduct`, `StoreOrder`, `StoreOrderItem`, `PointWallet`, `PointTransaction`, mission/streak models bila tersedia | `docs/api/cms-finance-store-admin.md`, `docs/api/ai-studio-ui-api-spec.md`; finance/store/missions tests |
| Otorisasi, role & menu | admin role/menu/profile/auth; `useAuthStore.ts`, `useMenuStore.ts` | `AuthController.php`, `RoleController.php`, `MenuController.php`, permission middleware; seeder role/permission | `users`, `roles`, `permissions`, `menus`, relation/pivot tables | `docs/api/roles-and-permissions.md`, `docs/session_management_analysis.md`; authorization tests |
| Database/system | admin database manager/menu/theme/documentation | `DatabaseManagerController.php`, `MenuController.php`, `ColorPaletteController.php` | database metrics/backup entities sesuai implementasi aktual; audit/log tables | `docs/api/database-manager.md`, `docs/database-standard.md`; DatabaseManager tests |

### Catatan pemetaan

- `apps/api/routes/api.php` adalah titik awal untuk memetakan route aktual; jika docs dan route berbeda, route aktual harus diverifikasi dan docs diperbarui.
- Untuk setiap perubahan controller/action, cek seluruh caller frontend pada `apps/web/src/lib/api.ts`, service/store komponen, dan route yang sesuai.
- Untuk tabel baru, cocokkan dengan `docs/database-standard.md`; jangan menyimpulkan compliance hanya dari model karena migrasi aktual dapat berbeda.

---

## 1. Ringkasan Perbandingan Dokumentasi (`docs/`) vs Kode Aktual

### Pembaruan Implementasi PRD Kritis — 29 Desember 2026

Status implementasi pertama dari backlog PRD:

| PRD/Gap | Status sekarang |
| :--- | :--- |
| Penyembunyian `answer_key` | Implementasi: model `Question` menyembunyikan `answer_key` secara default; endpoint admin tetap memakai `makeVisible` |
| Perlindungan route CBT/report/proctor/analysis | Permission middleware ditambahkan pada route proctor, laporan, analisis, dan context; audit 403 perlu dilanjutkan per role |
| PWA/IndexedDB CBT | Service worker dan IndexedDB answer queue tersedia; backend idempotency, reconnect KPI, dan browser restart test masih terbuka |
| Database Manager | Route dipindahkan ke `/api/v1/admin/database/*` dengan permission `manage_global_settings`; aksi fake reindex/vacuum/backup dipastikan tidak mengembalikan success palsu |
| Revenue split / split kas otomatis | Belum diimplementasikan; hold balance/transaction hold tersedia, tetapi ledger allocation mentor/cabang/pusat belum ada |
| Forum link, materials taxonomy, voucher admin, parental portal | Belum diimplementasikan |
| Point burn/expiry/flash sale | Expiry/FIFO infrastructure tersedia; flash sale dan audit UI penuh masih terbuka |

### Pembaruan Implementasi 29 Desember 2026

Status endpoint P0/P1 pada dokumen lama sudah berubah setelah implementasi backend terbaru:

| Area | Status aktual |
| :--- | :--- |
| Frontend full UI overlay ke `apps/web` | Selesai untuk sinkronisasi route/komponen sumber; backend tertentu masih membutuhkan verifikasi |
| Landing/public pages dan CMS landing | Implementasi route dan migration tersedia |
| Mission/gamification P0 | Implementasi tersedia: `/missions/me`, check-in, claim, dan `/points/pin` |
| Checkout dan voucher P0 | Implementasi tersedia: config dan validasi voucher |
| Program/store/order P0 | Implementasi tersedia: public tags, cancel/refund order, cancel/confirm/refund store |
| Wallet P0 | Implementasi tersedia: detail transaksi dengan ownership wallet |
| Workspace schedule/booking P1 | Implementasi tersedia: preferences, note, quota, slots, student/mentor/admin booking |
| Migrasi P0/P1 baru | File migration/seeder tersedia; status database lokal saat ini masih `Pending` |

Status pada bagian Task 6 dan Task 7 di bawah harus dibaca sebagai **sebagian selesai**. Item yang belum memiliki
migration diterapkan, route ownership test lengkap, atau PostgreSQL concurrency test tetap terbuka.

| Aspek | Klaim di Dokumentasi (`docs/`) | Kondisi Kode Aktual | Status |
| :--- | :--- | :--- | :--- |
| **Status Keseluruhan (`docs/to-do-list.md`)** | Tahap 1–6 (termasuk QA, Concurrency Lock, & Security Hardening) diklaim **100% Selesai**. | Masih ada celah otorisasi admin/CBT, race condition dompet, dan query SQL error di produksi PostgreSQL. | ❌ Belum sesuai |
| **Keamanan CBT & Proctoring (`docs/api/monitor-proctoring.md`)** | Endpoint `/assessment/proctor/live` mensyaratkan permission `manage_global_settings \| manage_learning_content`. | Grup `Route::prefix('assessment')` di `apps/api/routes/api.php` hanya memakai `auth:sanctum` tanpa middleware `permission:`, dan `Question` tidak menyembunyikan `answer_key`. | ❌ Celah Keamanan |
| **Database Manager (`docs/api/database-manager.md`)** | Endpoint `/admin/database/*` mensyaratkan `manage_global_settings` dan menjalankan reindex/vacuum/backup. | Route dipasang di grup `finance` via path relatif `../admin/database/*`, serta `reindex_transactions`, `vacuum_analyze`, dan `backup_snapshot` hanya stub tanpa eksekusi DB nyata. | ❌ Tidak sesuai |
| **Endpoint Porting UI AI Studio (`docs/api/ai-studio-ui-api-spec.md`)** | Sudah memetakan endpoint P0 & P1 yang belum ada di Laravel (`missions`, `checkout`, `programs/tags`, `orders/cancel|refund`, `workspace/booking-requests`, dll.). | Route P0/P1 inti telah ditambahkan. Migration/seeder baru masih pending dan beberapa endpoint dan alur perlu pengujian runtime/PostgreSQL penuh. | ⚠️ Sebagian terimplementasi |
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
**Status:** Sebagian selesai — 29 Desember 2026

**Prioritas:** Tinggi (Fungsionalitas Frontend)

**Sudah implementasi:**
- `GET /api/v1/programs/tags`
- `GET /api/v1/wallet/transactions/{id}`
- `POST /api/v1/orders/{id}/cancel`
- `POST /api/v1/orders/{id}/refund`
- `POST /api/v1/store/orders/{id}/cancel`
- `POST /api/v1/store/orders/{id}/confirm-received`
- `POST /api/v1/store/orders/{id}/refund`
- `GET /api/v1/missions/me`
- `POST /api/v1/missions/streak/check-in`
- `POST /api/v1/missions/{missionId}/claim`
- `POST /api/v1/points/pin`
- `GET /api/v1/checkout/config`
- `POST /api/v1/checkout/validate-voucher`

**Masih terbuka:**
- Jalankan seluruh migration pending pada database development/test.
- Jalankan dan verifikasi seeder P0.
- Tambahkan feature test kepemilikan, 401/403/422/409 yang lebih lengkap.
- Tambahkan Swagger/manual docs khusus missions dan checkout jika belum tersedia.
- Uji transaksi Store/Order secara PostgreSQL untuk race/concurrency.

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
**Status:** Sebagian selesai — 29 Desember 2026

**Prioritas:** Sedang (Fungsionalitas Lanjutan)

**Sudah implementasi:**
- `GET|PUT /api/v1/workspace/schedule-preferences`
- `GET|PUT /api/v1/workspace/schedule-note`
- `GET /api/v1/workspace/schedule-quotas`
- `GET /api/v1/workspace/available-mentor-slots`
- `GET|POST /api/v1/workspace/booking-requests`
- `POST /api/v1/workspace/booking-requests/{id}/cancel`
- `GET /api/v1/mentor/booking-requests`
- `POST /api/v1/mentor/booking-requests/{id}/respond`
- `GET /api/v1/admin/booking-requests`
- `POST /api/v1/admin/booking-requests/{id}/review`

**Masih terbuka:**
- Endpoint `GET /workspace/schedules` jika perlu dipisahkan dari source schedule lain.
- Mentor CRUD available-time UI/API yang membutuhkan kontrak tambahan.
- Race test kapasitas slot dan booking duplicate.
- Migration `workspace_*` belum diterapkan pada database target.

**Selesai setelah 31 Desember 2026:**
- [x] Admin booking queue/review dibatasi ke permission yang sama dengan menu UI; endpoint mentor dibatasi ke role mentor.
- [x] Booking request hanya dapat ditujukan ke pengguna ber-role `mentor_utama`.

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

---

## 3. Rencana Perubahan Terbaru yang Belum Tercakup Task 1–9

### Task 10 — Selesaikan Ketahanan CBT PWA/IndexedDB Tanpa Membuka Jalur Jawaban Baru

**Prioritas:** P1 (Integritas ujian)

**Tujuan:** menjaga jawaban peserta tidak hilang saat koneksi putus dan tetap sinkron atomik saat koneksi pulih.

**Langkah Perbaikan:**
1. Definisikan sumber kebenaran untuk paket soal, attempt, jawaban, submit, dan replay offline; larang IndexedDB menjadi database penilaian resmi.
2. Implementasikan cache paket soal/media dengan versioning dan invalidasi attempt yang sudah berakhir.
3. Simpan response lokal dengan attempt_id, question_id, sequence/revision, timestamp, dan status sync; hindari payload bebas yang tidak tervalidasi backend.
4. Bangun queue sync idempoten serta conflict policy (last-write wins hanya bila spesifikasi membolehkan; submit final menang atas draft).
5. Integrasikan integrity protection yang sesuai arsitektur; jangan mengandalkan HMAC client-only sebagai keamanan mutlak. Jika HMAC dipakai, secret server/session dan replay/window policy harus dirancang di backend.
6. Tambahkan recovery pada reconnect, tab duplicate, browser restart, stale cache, dan partial sync.
7. Uji `<=2 detik` setelah reconnect sebagai KPI target dan laporkan P95/P99, bukan hanya test happy path.

**File Terkait:**
- Perbaiki: `apps/web/src/store/useExamStore.ts`
- Perbaiki/Buat: modul PWA/offline CBT di `apps/web/src/**` dan service worker/config Next.js yang sudah dipakai proyek
- Perbaiki: `apps/api/app/Domain/CBT/ExamController.php`, `ProctorController.php`
- Perbaiki: route `exams/*` di `apps/api/routes/api.php`
- Perbaiki/Buat: migrasi/model untuk attempt answer revision jika belum tersedia
- Buat: test CBT disconnect/reconnect dan backend idempotency
- Perbarui: `docs/plans/TODO-ams-admin-menus.md`, docs CBT/proctoring yang relevan

**Acceptance Criteria:**
- Browser restart saat offline tidak kehilangan draft/answer yang sudah tersimpan.
- Sync ulang response yang sama tidak membuat duplikasi atau score ganda.
- Jawaban tidak dapat dikirim untuk attempt milik user lain atau attempt yang sudah expired/submitted.
- Pemutusan koneksi mendadak memiliki test yang membuktikan jawaban lokal tetap tersedia.
- Data final diselaraskan dari endpoint backend yang sah, bukan dari manipulasi localStorage/IndexedDB.

**Prompt Siap Pakai:**
```text
Implementasikan ketahanan CBT offline untuk proyek AMS dengan cakupan terkecil yang aman. Audit useExamStore, ExamController, ProctorController, route exams/*, dan model attempt/answer terlebih dahulu. Tambahkan IndexedDB cache/queue untuk response dengan idempotency dan state transition backend. Jangan mengirim answer_key ke siswa. Jangan percaya HMAC atau timestamp browser sebagai satu-satunya validasi integritas; definisikan validasi server/replay/session. Buat test disconnect/reconnect, browser restart, duplicate sync, expired attempt, dan unauthorized attempt. Ukur sync P95/P99 dan perbarui dokumentasi CBT.
```

### Task 11 — Lengkapi Siklus Hidup Poin, Burn/Expiry, dan Store Points

**Prioritas:** P1–P2 (Gamifikasi)

**Langkah Perbaikan:**
1. Audit model/migrasi poin aktual dan jalur reward dari CBT, mission, referral, dan penukaran Store.
2. Tentukan policy expiry (6 bulan atau aturan lain), timezone, FIFO/LIFO/ledger policy, dan perilaku poin yang sudah expired/reserved/spent.
3. Buat `point_burn_policies` hanya jika policy benar-benar perlu dikonfigurasi; hindari tabel konfig tanpa scheduler dan UI.
4. Implementasikan scheduled command untuk expiry dan test berdasarkan ledger serta batas waktu yang deterministik.
5. Pastikan Store redemption atomic terhadap stok, poin, dan order; hindari saldo negatif pada transaksi paralel.
6. Lengkapi `admin://view/store-points` untuk policy, masa berlaku, flash sale, audit, dan status scheduled job.

**File Terkait:**
- Periksa: `apps/api/app/Models/PointWallet.php`, `PointTransaction.php`, Store controllers, mission/points controllers
- Perbaiki/Buat: migration/model/scheduler `point_burn_policies` dan point expiry
- Perbaiki/Buat: Store Points UI dan API client/store
- Perbarui: `docs/api/cms-finance-store-admin.md`, `docs/api/ai-studio-ui-api-spec.md`
- Buat: test expiry boundary, redeem concurrency, audit, dan negative balance

**Acceptance Criteria:**
- Expiry tidak mengubah/menghapus poin secara silent tanpa ledger/audit.
- Redeem dan expiry konsisten dalam transaksi yang aman.
- Flash sale dan burn policy tidak bisa membuat saldo negatif.
- UI menampilkan saldo tersedia, reserved, expired, dan kebijakan efektif.

### Task 12 — Validasi End-to-End 4-Layer CBT & Integrasi Program

**Prioritas:** P1 (Kebutuhan inti PRD)

**Flow:** Context/Question Bank → Blueprint/Scoring → Program/Enrollment/Cicilan → Attempt/Proctor → Hasil/IRT/sertifikat.

**Langkah Perbaikan:**
1. Tetapkan permission dan ownership pada context, question bank, question, blueprint, session, proctor, analysis, dan result.
2. Pastikan Resource siswa ujian membedakan data bank/admin dari data exam dan tidak pernah mengekspos answer_key/explanation sesuai kebijakan.
3. Uji state soal Draft/Under Review/Revision Needed/Approved dan review permission.
4. Uji blueprint perubahan atomik, seksi, urutan soal, approved-only selection, intermission, dan drop soal lama.
5. Uji binding blueprint ke program/enrollment, cicilan, drips, passing grade, dan certificate blocking.
6. Uji submit, publish nilai, drop/recalculate IRT, dan audit log.

**File Terkait:**
- `apps/api/routes/api.php`
- `apps/api/app/Domain/CBT/**`
- `apps/api/app/Models/Question.php`, Question/Blueprint/Exam/Attempt models
- `apps/api/app/Domain/Workspace/**`, program/access/installment controllers/actions
- Frontend admin assessment, blueprint, monitor, workspace/program, exam/student
- `docs/plans/PRD-ams-admin-menus.md`, `TODO-ams-admin-menus.md`, docs CBT dan installment
- `apps/api/tests/Feature/**` dan CBT unit tests

**Acceptance Criteria:**
- Satu feature test atau beberapa test terhubung mencakup happy path dari pembuatan soal sampai publish nilai.
- Soal tidak approved tidak dapat dipakai pada blueprint aktif.
- Siswa hanya menerima field yang diperlukan oleh exam.
- Nilai final tidak dipublish sebelum aturan payment/certificate/approval dipenuhi.
- Perubahan blueprint tidak menghapus riwayat sesi atau menyebabkan referensi orphan.

### Task 13 — Susun Backlog Implementasi Menu Planned/Partial

**Prioritas:** P2

Menu yang perlu diprioritaskan dari PRD dan status aktualnya:

| Menu | Keputusan awal |
| --- | --- |
| Landing Page Layout | PRD belum jelas apakah composer satu sumber konten atau duplikasi CMS; tentukan data model, preview, publish, dan rollback |
| Forum Link | tentukan provider, authorization invite, dan lifecycle cohort |
| Participant Rules | defenisikan cohort/quota/rule engine dan conflict resolution |
| Learning Topic/Classification/Topic Support/Educational Content | putuskan shared taxonomy/content model sebelum membuat view terpisah |
| Voucher Discount | sinkronkan dengan order/checkout/voucher rules, stackability, audit, dan refund |
| Database Backup & Snapshot | pisahkan backup, restore, retention, encryption, approval, dan audit |
| Store Points | masuk Task 11 |

**Langkah:** buat PRD mini + user story + acceptance criteria + data model + route/permission + test untuk masing-masing menu sebelum implementasi.

### Task 14 — Aktifkan Database Backup/Restore Secara Aman

**Prioritas:** P1/P2 (Integritas & recovery)

**Langkah Perbaikan:**
1. Hentikan klaim `ready` untuk backup/snapshot selama hanya stub/UI.
2. Tentukan PostgreSQL tooling yang didukung (pg_dump/restore), penyimpanan, encryption, credential handling, retention, dan environment restrictions.
3. Pisahkan aksi metrics, maintenance, backup, restore, dan disaster recovery; jangan gabungkan pada satu enum.
4. Implementasikan approval/audit, status job asinkron, checksum/verifikasi, serta restore ke environment terkontrol.
5. Tambahkan backup dry-run/test restore tanpa mempresentasikan snapshot sebagai verified bila belum ditest.
6. Sinkronkan docs, route permission, dan UI status dengan aksi yang benar-benar tersedia.

**File Terkait:**
- `apps/api/app/Domain/System/DatabaseManagerController.php`
- `apps/api/routes/api.php`
- Database Manager UI/store
- `docs/api/database-manager.md`, docs user/dev database
- deployment/config dan secret/backup storage yang digunakan environment
- test authorization dan maintenance action

### Task 15 — KPI, Load/Concurrency, Observability, dan CI Gate

**Prioritas:** P1/P2

**Target yang perlu dikonfirmasi/diukur, bukan dianggap selesai hanya berdasarkan checklist:**
- Proctoring anomaly detection dan live grid latency.
- CBT offline sync target `<=2 detik` dan zero loss pada skenario yang ditentukan.
- IRT/Classical 1.000 peserta x 100 soal dengan target PRD `<15 detik`.
- Navigation/render target admin `<200 ms`.
- Dataset 10.000 entitas untuk pagination/search/filter dan regression.
- Dashboard/report PostgreSQL query execution dan error rate.

**Langkah:**
1. Tetapkan environment, hardware, dataset, percentile, dan proses warm-up/cold-start untuk setiap benchmark.
2. Tambahkan monitoring/log trace untuk route sensitif, queue IRT, sync CBT, dan transaksi finansial.
3. Tambahkan smoke/e2e contract dan test database yang relevan ke CI.
4. Tambahkan load/concurrency test terjadwal atau job khusus; jangan menjadikan flaky benchmark sebagai required PR gate kecuali sudah stabil.
5. Laporkan hasil aktual dan gap terhadap PRD secara terpisah dari status “implemented”.

**File Terkait:**
- `.github/workflows/ci.yml`
- backend/frontend test suites
- observability/config/logging yang dipakai proyek
- `docs/to-do-list.md`, `docs/README.md`, `docs/plans/TODO-ams-admin-menus.md`

