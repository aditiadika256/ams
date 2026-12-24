# Roni-006 - Rancangan Audit dan Perbaikan Sinkronisasi Flow

Dokumen ini menjadi daftar masalah yang dapat dibuktikan dari frontend, backend, route, migration, dan test. Dokumen ini bukan bukti bahwa semua item telah gagal pada runtime; item diberi status **TERBUKTI**, **PARSIAL**, atau **PERLU UJI**.

Urutan perubahan harus dimulai dari kontrak dan otoritas backend, lalu UI, lalu test. Jangan mulai dengan memperbaiki komponen visual sebelum menentukan sumber kebenaran server.

## 1. Ringkasan masalah prioritas

| Prioritas | Masalah | Status | Dampak |
|---|---|---|---|
| Kritis | OTP development mengirim dan menerima fallback universal | TERBUKTI | Pengguna dapat memvalidasi perubahan email/nomor tanpa OTP asli |
| Tinggi | Checkout tidak membawa batch yang dipilih | TERBUKTI | Order dapat memakai snapshot batch yang berbeda atau tidak sesuai pilihan UI |
| Tinggi | Timer CBT memakai 120 menit statis | TERBUKTI | Durasi UI dapat berbeda dari paket backend |
| Tinggi | Auto-submit CBT tetap memakai konfirmasi browser | TERBUKTI | Waktu habis dapat terblokir oleh dialog |
| Tinggi | Instruksi CBT hanya menyebut Pilihan Ganda/MCQ | TERBUKTI | UI tidak sinkron dengan lima tipe soal canonical |
| Tinggi | Contract test iframe mengharapkan sandbox yang tidak sama dengan implementasi | TERBUKTI | Build/test dapat gagal walaupun renderer berfungsi |
| Sedang | Kontrak test komponen menggunakan nama variabel berbeda | PARSIAL | Test rentan salah atau salah positif |
| Sedang | Forgot password ada sebagai link tetapi tidak ada route/page/backend | TERBUKTI | Fitur menampilkan jalan buntu |
| Sedang | Role redirect tidak sinkron antara login dan dashboard | PARSIAL | Beberapa role admin dapat melewati satu redirect tetapi akhirnya masuk dashboard |
| Sedang | View Admin UI lebih luas daripada enum Zustand lama | TERBUKTI | Sinkronisasi tipe dan state tab dapat lemah |
| Sedang | Placeholder settings admin belum memiliki flow implementasi | PARSIAL | Menu terlihat tetapi tidak menghasilkan administrasi nyata |
| Sedang | Google callback belum punya bukti uji end-to-end | PERLU UJI | OAuth dapat gagal pada token, cookie, atau redirect |
| Sedang | Database Manager memberi aksi eksekusi dari UI | PERLU UJI | Risiko audit dan blast radius sangat tinggi |
| Rendah | Beberapa nama legacy/OpenAPI masih memakai MCQ/single | PARSIAL | Dokumentasi dan contoh API dapat membingungkan frontend |

## 2. Temuan kritis

### 2.1 OTP menggunakan fallback universal

**Lokasi bukti:**
- `apps/api/app/Domain/Auth/AuthController.php`
- `apps/api/routes/api.php`

**Masalah:**
1. `requestOtp` mengembalikan `dev_otp` pada respons API.
2. `verifyOtp` menerima OTP dari Cache.
3. Kode fallback `123456` tetap diterima meskipun tidak ada request/Cache.
4. Jika data target tidak ada di Cache, verifier mengambil `value` dari request.

**Risiko:**
- perubahan email atau nomor telepon dapat lolos verifikasi palsu;
- target perubahan dapat dikirim bersama OTP;
- fallback dapat aktif di environment production.

**Mulai perbaikan dari mana:**
1. `apps/api/app/Domain/Auth/AuthController.php`.
2. Tentukan kontrak: OTP hanya boleh diterima bila:
   - request OTP tersimpan untuk user;
   - type sesuai;
   - target value sama dengan request saat verify;
   - OTP belum kadaluarsa;
   - fallback hanya hidup saat `APP_ENV=testing/local`, bukan production.
3. Jangan mengembalikan OTP melalui API selain channel development yang dikontrol.
4. Tambahkan test Feature untuk valid OTP, expired OTP, wrong target, dan produksi.
5. Baru sinkronkan UI profile/OTP.

**Test wajib:**
- OTP valid berhasil mengubah target.
- OTP salah ditolak.
- OTP kedaluwarsa ditolak.
- OTP target email tidak dapat dipakai untuk WhatsApp.
- fallback `123456` ditolak di environment selain testing.

## 3. Temuan alur pembayaran dan enrollment

### 3.1 Checkout tidak membawa batch pilihan

**Lokasi bukti:**
- `apps/web/src/app/programs/[id]/page.tsx`
- `apps/web/src/app/checkout/page.tsx`
- `apps/web/src/types/sales.ts`
- `apps/api/app/Domain/Sales/OrderController.php`

**Masalah:**
1. Detail Program memilih `selectedBatchId`.
2. Link checkout hanya membawa `program_id`.
3. Checkout membuat order hanya dengan `program_id`.
4. Checkout tidak melihat `batch_id` pada request order aktif.
5. Backend/snapshot dapat memilih batch lain atau membuat item tanpa exact batch target.

**Mulai perbaikan dari mana:**
1. Tentukan kontrak payload order yang benar di `CreateOrderPayload`.
2. Tambahkan `batch_id` pada:
   - types frontend;
   - query parameter checkout;
   - `createOrder`;
   - validation `OrderController::store`;
   - snapshot item server.
3. Tambahkan server rule bahwa batch:
   - milik Program;
   - berstatus OPEN;
   - masih dapat menerima enrollment;
   - price_override cocok dengan harga yang ditentukan backend.
4. Tambahkan test order untuk batch valid, batch lintas Program, batch closed, dan batch penuh.
5. Baru perbaiki UI checkout dan summary harga.

**Backend sebagai otoritas:**
- frontend boleh menampilkan harga;
- backend menentukan final amount;
- webhook tidak boleh memberi entitlement bila batch tidak valid.

### 3.2 Manual settlement dan webhook harus tetap sepenuhnya terpisah

**Lokasi bukti:**
- `apps/web/src/app/orders/[id]/page.tsx`
- `apps/web/src/components/admin/views/FinanceOrders/view.tsx`
- `apps/api/app/Domain/Sales/PaymentWebhookController.php`
- `apps/api/app/Domain/Sales/OrderController.php`

**Masalah potensial:**
- manual confirm admin bisa membayar atau mengaktifkan akses;
- Snap callback UI dapat mencoba reconcile;
- tidak ada bukti audit atau event grant terlihat pada semua jalur UI.

**Mulai perbaikan dari mana:**
1. Tetapkan satu grant service untuk webhook, manual confirm, wallet, gratis, dan voucher.
2. Pastikan semua jalur menulis `grant_key`, audit reason, actor, dan correlation ID.
3. Gunakan webhook sebagai verifikasi provider.
4. UI callback hanya meminta status terbaru, tidak mengubah entitlement.

**Test wajib:**
- webhook paid dua kali hanya menerbitkan satu access;
- amount/order mismatch ditolak;
- manual confirm memerlukan permission dan audit reason;
- pending/failed/expired tidak membuat access.

## 4. Temuan CBT

### 4.1 Timer 120 menit tidak sinkron dengan paket

**Lokasi bukti:**
- `apps/web/src/app/exams/session/[attemptId]/page.tsx`
- `apps/web/src/app/exams/[packageId]/page.tsx`
- `apps/api/app/Domain/CBT/ExamController.php`

**Masalah:**
1. UI memuat soal lalu menjalankan timer 120 menit statis.
2. Paket dapat mempunyai durasi berbeda.
3. Resume attempt dapat menghitung waktu ulang tanpa melihat elapsed time.

**Mulai perbaikan dari mana:**
1. Backend memulai atau meresume attempt dan mengembalikan `started_at`, `duration_minutes`, `ends_at`, dan status.
2. UI menghitung waktu dari `ends_at`, bukan mock 120 menit.
3. Gunakan server time sebagai dasar sinkronisasi, tidak hanya `Date.now()` client.
4. Tambahkan refresh timer saat tab kembali.
5. Uji attempt baru, resume, expired, dan waktu server berbeda timezone.

### 4.2 Auto-submit memanggil window.confirm

**Lokasi bukti:**
- `apps/web/src/app/exams/session/[attemptId]/page.tsx`

**Masalah:**
1. Manual submit memakai `window.confirm`.
2. Auto-submit saat waktu 0 memanggil fungsi yang sama.
3. Browser user-agent atau popup behavior dapat menghentikan submit.

**Mulai perbaikan dari mana:**
1. Pisahkan:
   - `submitExam({confirmed:false})` untuk waktu habis;
   - `submitExam({confirmed:true})` untuk tombol manual.
2. Backend tetap harus memvalidasi attempt dan submit secara final/idempotent.
3. Setelah submit, UI dapat menuju result tanpa menerima jawaban ganda.

### 4.3 Contoh dan instruksi tipe soal legacy

**Lokasi bukti:**
- `apps/web/src/app/exams/[packageId]/page.tsx`
- `apps/api/app/Domain/CBT/ExamController.php`
- `apps/api/app/Domain/CBT/QuestionController.php`
- `apps/api/app/Enums/QuestionType.php`

**Masalah:**
1. UI instruksi hanya menyebut Pilihan Ganda.
2. Backend memiliki lima enum tipe.
3. Beberapa OpenAPI/example masih memakai `mcq` atau `single`.

**Mulai perbaikan dari mana:**
1. Jadikan `QuestionType` sebagai enum sumber untuk backend.
2. Sinkronkan contoh OpenAPI ke nilai enum canonical.
3. UI session menerima tipe canonical dari API.
4. UI renderer:
   - SingleChoice;
   - MultipleChoice;
   - TrueFalse;
   - Matching;
   - ShortAnswer.
5. Tambahkan test skor dan renderer untuk setiap tipe.

**Nilai canonical:**
- `single_choice`
- `multiple_choice`
- `true_false`
- `matching`
- `short_answer`

### 4.4 State attempt dan jawaban perlu sumber tunggal

**Mulai perbaikan dari mana:**
1. Backend menghasilkan `attempt`, `questions`, dan `saved answer`.
2. UI store menyimpan draft interaksi, bukan final score.
3. Reload halaman mengambil jawaban tersimpan dari server.
4. Submit memakai result server, bukan hitungan client.

## 5. Temuan autentikasi dan profile

### 5.1 Forgot password tidak tersedia

**Lokasi bukti:**
- `apps/web/src/app/auth/login/page.tsx`
- `apps/web/src/app/auth/`
- `apps/api/routes/api.php`

**Masalah:**
1. Login menautkan `/auth/forgot-password`.
2. File route Next.js untuk halaman itu tidak ditemukan.
3. Route backend reset password tidak ditemukan pada route utama.

**Mulai perbaikan dari mana:**
1. Tentukan alur di kontrak API:
   - request reset;
   - verify token/OTP;
   - set password baru;
   - revoke existing token.
2. Buat route backend dan throttle/rate limit.
3. Buat halaman frontend.
4. Tambahkan test request, token valid, token expired, dan password baru.

### 5.2 Role redirect tidak sinkron

**Lokasi bukti:**
- `apps/web/src/app/auth/login/page.tsx`
- `apps/web/src/app/auth/google/callback/page.tsx`
- `apps/web/src/app/dashboard/page.tsx`

**Masalah:**
1. Login dan Google callback memiliki daftar admin role yang panjang.
2. Dashboard hanya mengarahkan subset role.
3. Role lain dapat melalui redirect yang berbeda sesuai urutan useEffect.

**Mulai perbaikan dari mana:**
1. Buat helper/guard role tunggal di frontend.
2. Putuskan jenis role yang masuk admin, mentor, atau student.
3. Gunakan helper yang sama di login, Google callback, dashboard, dan ProtectedRoute.
4. Backend tetap menjadi otoritas permission.

## 6. Temuan admin dan menu

### 6.1 Sinkronisasi ViewMap dan AdminViewKey

**Lokasi bukti:**
- `apps/web/src/components/admin/layout/AdminLayout.tsx`
- `apps/web/src/store/useAdminStore.ts`
- `apps/api/database/seeders/MenuSeeder.php`

**Masalah:**
1. `ViewMap` memiliki view jauh lebih banyak dari union `AdminViewKey`.
2. Menu seeder menghasilkan `view` yang harus sinkron dengan `ViewMap`.
3. View permission frontend bisa berbeda dari permission backend.

**Mulai perbaikan dari mana:**
1. Jadikan daftar view di satu type/shared map.
2. Seed menu harus memakai daftar view valid.
3. Test akan memvalidasi bahwa menu URL/seed_key memiliki ViewMap yang sama.
4. View permission UI boleh menjadi UX guard, tetapi backend permission tetap final.

### 6.2 Placeholder setting umum

**Lokasi bukti:**
- `apps/web/src/components/admin/layout/AdminLayout.tsx`

**Masalah:**
- view `settings` menggunakan `PlaceholderView`.

**Mulai perbaikan dari mana:**
1. Pilih apakah setting umum benar-benar dibutuhkan.
2. Jika dibutuhkan, petakan ke `ColorPalette`, menu, branches, roles, atau modul lain.
3. Jika belum dibutuhkan, hapus menu setting atau tandai secara eksplisit sebagai belum tersedia.
4. Jangan meninggalkan Placeholder pada flow yang sudah dipromosikan sebagai menu aktif.

## 7. Temuan kontrak UI

### 7.1 Sandbox iframe tidak sinkron

**Lokasi bukti:**
- `apps/web/src/components/workspace/ComponentContentRenderer.tsx`
- `apps/web/tests/program-contract.test.mjs`
- `apps/web/next.config.ts`

**Masalah:**
1. Implementasi memakai sandbox yang ditambah `allow-same-origin`.
2. Test mengharapkan string tanpa `allow-same-origin`.

**Mulai perbaikan dari mana:**
1. Tentukan policy keamanan: iframe eksternal seharusnya tidak memiliki same-origin.
2. Sinkronkan implementasi ke sandbox minimal:
   `allow-forms allow-popups allow-scripts`
3. Pastikan CSP `frame-src` hanya mengizinkan host allowlist.
4. Jalankan test kontrak dan browser test iframe.

### 7.2 Test komponen unavailable memakai nama variabel yang tidak tepat

**Lokasi bukti:**
- `apps/web/tests/program-contract.test.mjs`
- `apps/web/src/components/admin/views/Programs/ProgramComponentsStep.tsx`
- `apps/web/src/app/workspace/accesses/[accessId]/page.tsx`

**Masalah:**
1. Test mencari `/definition\.is_available/`.
2. Implementasi menggunakan variabel `def.is_available`.
3. Workspace menggunakan route/action tetapi test tidak memeriksa hasil backend secara langsung.

**Mulai perbaikan dari mana:**
1. Perbaiki test agar menguji behavior/kontrak yang benar, bukan nama variabel tertentu.
2. Uji bahwa definition unavailable tidak dapat ditambahkan.
3. Uji bahwa Workspace tidak mempromosikan route/native action untuk component unavailable.

### 7.3 Dua hasil kontrak UI yang sebelumnya gagal

**Mulai perbaikan dari mana:**
1. Jalankan test satu subtest pada satu waktu.
2. Untuk komponen unavailable, mulai dari backend `is_available`.
3. Untuk iframe/storage, mulai dari Workspace renderer dan next CSP.
4. Jangan mengubah test hanya agar hijau; ubah test hanya jika kontraknya lama/usang.

## 8. Temuan konten dan media

### 8.1 Storage path tidak boleh dibocorkan

**Aturan:**
- Workspace menerima media ID atau signed download URL dari backend;
- frontend tidak membangun storage path secara manual;
- object key tidak boleh ditampilkan sebagai konten.

**Mulai perbaikan dari mana:**
1. `WorkspaceMediaController`.
2. `WorkspaceComponentContentController`.
3. `MediaAsset` resource.
4. UI download/preview.

**Test wajib:**
- siswa tanpa access ditolak;
- siswa dengan access hanya dapat mengunduh asset milik component yang benar;
- download URL expire;
- object key internal tidak muncul di UI.

## 9. Temuan Google dan OAuth

**Mulai perbaikan dari mana:**
1. `apps/api/app/Domain/Auth/AuthController.php` pada Google redirect/callback.
2. `apps/web/src/app/auth/google/callback/page.tsx`.
3. `useAuthStore.handleGoogleCallback`.
4. Periksa role, token, profile, dan branch.

**Test wajib:**
- callback tanpa token ditolak;
- callback error ditampilkan;
- Strict Mode tidak memproses dua kali;
- Google user baru/lamanya mendapatkan role dan redirect yang benar.

## 10. Temuan database manager

**Mulai perbaikan dari mana:**
1. Route dan permission backend.
2. Allowlist action.
3. Konfirmasi dua tahap.
4. Audit log actor/action/result.
5. Rate limit dan environment guard.
6. Baru UI.

Database manager tidak boleh mempercayai list action yang berasal dari frontend.

## 11. Panduan perubahan berdasarkan area

### Jika mengubah Auth

Urutan:
1. route dan AuthController;
2. validation/request/OTP;
3. resource user/profile;
4. role/permission;
5. auth store;
6. login/register/callback/profile UI;
7. test API dan E2E.

### Jika mengubah Program atau Batch

Urutan:
1. migration/model;
2. lifecycle/transition action;
3. program/batch controller;
4. grant/acquisition yang memakai batch;
5. frontend types/store;
6. wizard/detail/checkout;
7. test contract, migration, dan seeding.

### Jika mengubah Acquisition atau Payment

Urutan:
1. Grant service dan idempotency key;
2. Order snapshot;
3. webhook verification;
4. wallet/free/voucher grant adapter;
5. frontend order/checkout;
6. reconciliation UI;
7. webhook replay dan paid-twice test.

### Jika mengubah Workspace

Urutan:
1. `ProgramAccess` effective status;
2. component access gate;
3. workspace controllers/resources;
4. progress ledger;
5. frontend store/detail;
6. test ownership/status/component.

### Jika mengubah CBT

Urutan:
1. exam package/session/attempt model;
2. start/resume/ends_at;
3. question enum/scorer;
4. autosave/submit;
5. proctoring result;
6. exam store/UI;
7. unit, feature, and PostgreSQL lock test.

### Jika mengubah Mentor atau Jadwal

Urutan:
1. assignment/session model;
2. reservation/attendance service;
3. mentor controller;
4. session update correlation/audit;
5. Workspace and Mentor UI;
6. overlap/capacity/reschedule test.

### Jika mengubah Sertifikat

Urutan:
1. completion rule;
2. certificate issuance service;
3. approval/revoke/restore;
4. serial verification;
5. Workspace/admin UI;
6. deterministic issuance test.

### Jika mengubah Menu atau Permission

Urutan:
1. permission/role database;
2. route middleware;
3. menu resource/filter;
4. menu seeder;
5. frontend ViewMap;
6. sidebar/tab guard;
7. permission matrix test.

### Jika mengubah Store atau Point

Urutan:
1. stock and point ledger;
2. store order service;
3. payment/fulfillment status;
4. admin shipment action;
5. frontend catalog/detail/order;
6. stock/point idempotency test.

### Jika mengubah Finance

Urutan:
1. ledger/wallet/hold model;
2. amount and PIN validation;
3. transaction/withdrawal approval;
4. report aggregate;
5. frontend store/admin UI;
6. decimal and concurrent balance test.

## 12. Urutan eksekusi perbaikan yang direkomendasikan

1. Pulihkan OTP dan forgot-password.
2. Sinkronkan batch pada checkout dan order.
3. Sinkronkan CBT timer/ends_at, tipe soal, dan submit.
4. Perbaiki iframe sandbox dan kontrak workspace.
5. Sinkronkan role redirect dan AdminViewKey.
6. Selesaikan dua subtest kontrak UI.
7. Tambahkan smoke test Auth, Checkout, Workspace, CBT, Mentor, dan Admin.
8. Jalankan build frontend dan suite backend penuh.
9. Jalankan database test khusus untuk lock/concurrency.
10. Baru bersihkan dokumentasi dan placeholder.

## 13. Bukti yang belum diperoleh

- Test login Google pada browser.
- Test forgot-password karena halaman/backend belum ada.
- Test pembayaran Midtrans sandbox.
- Test batch override end-to-end.
- Test CBT lama dan resume dengan server end time.
- Test permission matrix frontend/backend.
- Test DBeaver dan skema database development.
- Test smoke browser penuh.
- Build Next.js production.
- Suite backend penuh dan PostgreSQL concurrency test.

## 14. Prinsip sebelum perubahan

- Backend adalah otoritas final untuk pembayaran, entitlement, progress, skor, certificate, dan data sensitif.
- Frontend adalah presentation state dan tidak boleh membuat data akun, saldo, atau hak akses.
- Setiap grant/transition memerlukan audit reason dan idempotency.
- Setiap flow perubahan menggunakan tipe payload yang sama dari UI sampai database.
- Setiap test harus reproduksi bug atau behavior, bukan sekadar mencocokkan string.
- Setelah flow berubah, dokumentasi `roni-005-flow.md`, test kontrak, dan `roni-002-to-do.md` harus diperbarui.
