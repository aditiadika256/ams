# Roni-005 - Pemetaan Flow UI dan Logika Bisnis

Dokumen ini memetakan keterhubungan UI Next.js, store Zustand, API `/api/v1`, controller Laravel, dan logika database yang terlihat pada repository saat ini.

Status:
- **TERHUBUNG**: UI memanggil API; API memiliki route, controller, dan model/logika yang jelas.
- **PARSIAL**: UI atau backend tersedia, tetapi alur belum lengkap, belum konsisten, atau masih mengandalkan fallback/mock.
- **BELUM TERHUBUNG**: elemen UI/route ditemukan, tetapi target implementasi belum jelas atau belum ada.

## 1. Akses dan identitas

### 1.1 Registrasi

**Status: TERHUBUNG**

1. UI registrasi mengirim form ke `apiClient.auth.register`.
2. API menerima `POST /api/v1/auth/register`.
3. `AuthController::register` membuat user, lalu mengeluarkan token Sanctum.
4. `useAuthStore.register` menyimpan user dan token, lalu menampilkan notifikasi.
5. UI login/role akan mengarahkan user ke `/admin`, `/dashboard`, atau workspace berdasarkan role.

**Bukti utama:**
- `apps/web/src/app/auth/register/page.tsx`
- `apps/web/src/store/useAuthStore.ts`
- `apps/web/src/lib/api.ts`
- `apps/api/routes/api.php`
- `apps/api/app/Domain/Auth/AuthController.php`

### 1.2 Login email/password

**Status: TERHUBUNG**

1. UI login memakai validasi Zod dan React Hook Form.
2. UI memanggil `apiClient.auth.login`.
3. API memvalidasi kredensial dan mengembalikan user, token, serta masa berlaku.
4. Store menyimpan token di `localStorage`, user di Zustand persist, dan memulai session browser.
5. Role menentukan redirect:
   - role admin/superadmin/manajer/direktur/role admin spesifik → `/admin`;
   - role lain → `/dashboard`, lalu `/workspace` atau dashboard mentor.

**Bukti utama:**
- `apps/web/src/app/auth/login/page.tsx`
- `apps/web/src/store/useAuthStore.ts`
- `apps/web/src/components/ProtectedRoute.tsx`
- `apps/web/src/app/dashboard/page.tsx`

### 1.3 Login Google

**Status: PARSIAL**

1. UI login meminta URL redirect Google.
2. API `GET /auth/google` menghasilkan redirect Google.
3. Callback API mengembalikan token.
4. Halaman callback frontend harus menerima token dan memanggil `handleGoogleCallback`.

**Perlu dicek:**
- callback menyimpan token dan role secara konsisten;
- akun baru Google mengikuti prosedur register/profile yang sama;
- callback aman terhadap redirect dan replay.

**Bukti utama:**
- `apps/web/src/app/auth/login/page.tsx`
- `apps/web/src/app/auth/google/callback/page.tsx`
- `apps/api/routes/api.php`
- `apps/api/app/Domain/Auth/AuthController.php`

### 1.4 Profil, OTP, avatar, dan spesialisasi mentor

**Status: TERHUBUNG**

1. UI profile memanggil endpoint `auth/me`, `auth/profile`, `auth/change-password`, dan `auth/avatar`.
2. Identitas dapat mengubah nama, cabang, nomor telepon, avatar, foto rumah, dan mentor specialization.
3. OTP meminta request lalu melakukan verify.
4. Backend mempertahankan pembaruan melalui user/profile serta permission.

**Bukti utama:**
- `apps/web/src/app/profile/page.tsx`
- `apps/web/src/components/profile/*`
- `apps/web/src/store/useAuthStore.ts`

### 1.5 Logout dan idle timer

**Status: TERHUBUNG**

1. Logout memanggil API `POST /auth/logout`.
2. Store menghapus token, user, auth storage, dan session browser.
3. Axios 401 juga membersihkan session dan mengarahkan ke login dengan `reason=session_expired`.
4. Idle timer memanggil `/auth/me` untuk memastikan sesi masih valid.

**Gap:**
- expired dan 401 terlihat konsisten sebagai client-side cleanup;
- server-side single-session/force logout perlu verifikasi lebih jauh.

## 2. Navigasi dan otorisasi

### 2.1 Dashboard dan role routing

**Status: TERHUBUNG**

1. `/dashboard` mengecek role pengguna.
2. Admin dan direktur masuk `/admin`.
3. Mentor mendapat dashboard/Workspace mentor.
4. Student diarahkan ke `/workspace`.

**Bukti utama:**
- `apps/web/src/app/dashboard/page.tsx`
- `apps/web/src/app/admin/page.tsx`
- `apps/web/src/components/admin/layout/AdminLayout.tsx`

### 2.2 Menu publik dan menu admin

**Status: TERHUBUNG**

1. Menu admin dan user mengambil konfigurasi dari `GET /api/v1/menus`.
2. Backend mem-filter menu berdasarkan permission user.
3. Admin Layout memetakan `view key` menu ke komponen React.
4. Admin Store menyimpan tab aktif dan membuka beberapa tab berdasarkan data.
5. Admin menu dapat dibuat/diedit melalui `api/v1/admin/menus`.

**Bukti utama:**
- `apps/web/src/store/useMenuStore.ts`
- `apps/web/src/components/admin/layout/AdminSidebar.tsx`
- `apps/web/src/components/admin/layout/AdminLayout.tsx`
- `apps/web/src/components/admin/views/MenuManagement/view.tsx`
- `apps/api/app/Domain/System/MenuController.php`
- `apps/api/app/Domain/Admin/MenuController.php`
- `apps/api/database/seeders/MenuSeeder.php`

**Gap yang perlu verifikasi:**
- setiap `view key` yang ada di menu terdaftar di `ViewMap`;
- permission frontend dan permission backend memakai nama yang sama;
- perubahan menu langsung membatalkan cache menu.

## 3. Katalog Program, checkout, order, dan enrollment

### 3.1 Katalog publik

**Status: TERHUBUNG**

1. UI katalog memanggil `GET /api/v1/programs`.
2. Store menyimpan daftar Program.
3. UI melakukan pencarian, filter tag, pagination lokal, dan grid/list view.
4. Detail kartu menuju `/programs/{slug}`.

### 3.2 Detail Program dan pilihan batch

**Status: TERHUBUNG**

1. UI memanggil detail publik.
2. UI memilih batch `OPEN`.
3. Harga efektif memakai `price_override` batch jika ada.
4. Komponen yang ditampilkan berasal dari komposisi Program.

### 3.3 Enrollment gratis

**Status: TERHUBUNG**

1. Jika harga efektif nol, UI memanggil `/access/free-enrollments`.
2. Backend memvalidasi Program published, batch, dan status pengguna.
3. Grant service membuat `ProgramAccess`.
4. UI menuju detail `ProgramAccess` di Workspace.

### 3.4 Voucher dan enrollment code

**Status: TERHUBUNG**

1. UI menerima kode di halaman Workspace atau detail Program.
2. UI membuat idempotency key dan menyimpannya di session storage.
3. API memilih `/access/redeem-voucher` atau `/access/redeem-enrollment-code`.
4. Backend memastikan kode valid, belum dipakai, dan Program/batch cocok.
5. Grant service menghasilkan atau memperbarui `ProgramAccess`.

### 3.5 Checkout berbayar

**Status: TERHUBUNG**

1. UI detail mengirim program berbayar ke `/checkout`.
2. Checkout membuat `Order` melalui `POST /api/v1/orders`.
3. Backend membuat snapshot item dan `payment_reference`.
4. UI menerima `snap_token` dan membuka Midtrans Snap.
5. Callback UI dapat merekonsiliasi status di polling singkat.
6. `POST /payments/webhook` adalah otoritas final.
7. Webhook terverifikasi, nominal dicek, dan status/idempotensi diproses.
8. Hanya pembayaran valid yang menerbitkan `ProgramAccess`.

**Gap:**
- checkout saat ini membuat satu item berdasarkan `program_id`, sementara detail mendukung pemilihan `batch_id`;
- batch pilihan perlu dipastikan masuk payload order pada jalur checkout yang aktif;
- UI tidak boleh mengandalkan callback Snap sebagai bukti entitlement.

**Bukti utama:**
- `apps/web/src/app/checkout/page.tsx`
- `apps/web/src/app/orders/[id]/page.tsx`
- `apps/web/src/app/orders/page.tsx`
- `apps/web/src/store/useSalesStore.ts`
- `apps/api/app/Domain/Sales/OrderController.php`
- `apps/api/app/Domain/Sales/PaymentWebhookController.php`

## 4. Personal Workspace siswa

**Status: TERHUBUNG**

1. Student membuka `/workspace`.
2. API `GET /workspace` memproyeksikan `ProgramAccess` milik pengguna.
3. UI memperlihatkan status, batch, sesi berikutnya, progress, sertifikat, dan aksi cepat.
4. Filter pencarian/status/archive berjalan ke API.
5. Arsip hanya menyembunyikan kartu; restore mengembalikannya tanpa mengubah entitlement.
6. Detail enrollment memanggil `GET /workspace/accesses/{access}`.
7. Komponen yang tersedia hanya ditampilkan berdasarkan status access dan handler Program.

**Alur komponen:**
- `material` → curriculum + tandai lesson selesai.
- `assessment` → daftar paket ujian sesuai `program_access_id`.
- `meeting` → sesi berikutnya atau pilihan mentor jika tersedia.
- `certificate` → claim/lihat sertifikat.
- component generic → renderer isi + submission/form sesuai handler.

**Bukti utama:**
- `apps/web/src/app/workspace/page.tsx`
- `apps/web/src/app/workspace/accesses/[accessId]/page.tsx`
- `apps/web/src/components/workspace/ComponentContentRenderer.tsx`
- `apps/api/app/Domain/Workspace/*`

**Gap:**
- ProgramAccess yang statusnya bukan aktif tetap dapat mempunyai komponen terbatas; UI harus membaca hasil backend sebagai otoritas.
- progress adalah ledger backend, bukan angka yang dikirim frontend.

## 5. Materi dan progress belajar

**Status: TERHUBUNG**

1. Detail Workspace memanggil curriculum jika component `material` aktif.
2. Backend mengembalikan module dan lesson yang published.
3. Lesson dapat berupa informasi, external link, video, embedded page, atau media asset.
4. Student menekan tandai selesai.
5. API `POST /workspace/accesses/{access}/lessons/{lesson}/complete`.
6. Backend menulis activity idempotent dan menghitung ulang progress.
7. Certificate dapat diterbitkan saat rule completion terpenuhi.

**Bukti utama:**
- `apps/api/app/Domain/Workspace/WorkspaceActivityController.php`
- `apps/api/app/Domain/Workspace/WorkspaceCurriculumController.php`
- `apps/web/src/app/workspace/accesses/[accessId]/page.tsx`

## 6. CBT student

**Status: TERHUBUNG, dengan beberapa detail parsial**

1. Student masuk CBT dari Workspace dengan `program_access_id`.
2. UI meminta paket dari `GET /exams/packages?program_access_id=...`.
3. UI membuka halaman petunjuk dan memanggil detail paket.
4. UI memanggil `POST /exams/start` dengan `package_id` dan `program_access_id`.
5. Backend memvalidasi ownership access, komponen assessment, dan attempt aktif.
6. UI menuju `/exams/session/{attempt}`.
7. UI memuat soal dari `GET /exams/{attempt}/questions`.
8. Jawaban dipilih dan dikirim via `POST /exams/{attempt}/answers`.
9. UI mengirim heartbeat setiap 30 detik dan event proctoring pada visibility/blur/fullscreen/multi-tab.
10. Submit memanggil `POST /exams/{attempt}/submit`.
11. Backend menghitung skor dan menyimpan result.
12. UI menuju `/exams/result/{attempt}`.

**Parsial/risiko:**
- UI memasang timer 2 jam secara statis pada session;
- waktu kebenaran seharusnya berasal dari `started_at`, durasi paket, dan `ends_at` backend;
- jika waktu habis, UI memanggil submit yang tetap meminta `window.confirm`, sehingga auto-submit dapat terhambat;
- nama dan contoh tipe soal lama masih ada pada beberapa dokumentasi, walaupun enum aplikasi sekarang memakai `single_choice`, `multiple_choice`, `true_false`, `matching`, dan `short_answer`.

**Bukti utama:**
- `apps/web/src/app/exams/page.tsx`
- `apps/web/src/app/exams/[packageId]/page.tsx`
- `apps/web/src/app/exams/session/[attemptId]/page.tsx`
- `apps/web/src/app/exams/result/[attemptId]/page.tsx`
- `apps/web/src/store/useExamStore.ts`
- `apps/api/app/Domain/CBT/ExamController.php`
- `apps/api/app/Support/CBT/QuestionScorer.php`
- `apps/api/app/Domain/CBT/ProctorController.php`

## 7. Assessment dan CBT admin

**Status: TERHUBUNG**

### 7.1 Context dan bank soal

1. Admin membuka Assessment Contexts dan Assessment Questions.
2. Context, question, dan blueprints memakai route `/api/v1/assessment/*`.
3. Question menjalani review: submit review, approve, reject, atau bulk review.
4. Jenis soal harus memakai enum canonical model.

### 7.2 Blueprint dan package

1. Blueprint menyusun struktur assessment.
2. Package dan section menentukan paket ujian, bank soal, jumlah soal, difficulty mix, dan waktu.
3. Hasil blueprint digunakan oleh start exam.

### 7.3 Session ujian

1. Admin membuat assessment session.
2. Admin menetapkan proctor.
3. Admin mengatur roster, generate token, dan check-in.
4. Live proctor memantau attempt aktif.
5. Admin dapat memberi action pada attempt.
6. Proctor incident dan action disimpan sebagai audit/trial.

### 7.4 Laporan dan analysis

1. Export CSV, berita acara, kartu peserta tersedia.
2. Item analysis dapat dihitung, melihat drop-question, dan melihat result.
3. Hasil dual-format mengikuti package dan session.

**Bukti utama:**
- `apps/api/routes/api.php`
- `apps/api/app/Domain/CBT/AssessmentContextController.php`
- `apps/api/app/Domain/CBT/QuestionController.php`
- `apps/api/app/Domain/CBT/ExamBlueprintController.php`
- `apps/api/app/Domain/CBT/AssessmentSessionController.php`
- `apps/api/app/Domain/CBT/LiveProctorController.php`
- `apps/api/app/Domain/CBT/AssessmentReportController.php`
- `apps/api/app/Domain/CBT/ItemAnalysisController.php`

## 8. Administrasi Program

**Status: TERHUBUNG**

1. Admin membuka daftar Program.
2. Program dibuat sebagai draft.
3. Wizard mengeksekusi langkah:
   - Basics;
   - Tags;
   - Components;
   - Collection/relations;
   - Batches;
   - Review/delivery.
4. UI sinkronisasi tags, components, relations, dan batches.
5. Media pending di-upload sebagai media asset.
6. Generic component contents dibuat atau diperbarui.
7. Admin dapat publish, unpublish, archive, atau restore berdasarkan reason.
8. Hanya status PUBLISHED yang masuk katalog publik.

**Server-side guard:**
- lifecycle membership memakai reason/audit;
- permission dipakai pada endpoint admin;
- draft tidak boleh dipublikasikan dengan komposisi yang tidak valid;
- batch tidak boleh digunakan di luar collection/Program yang benar.

**Bukti utama:**
- `apps/web/src/components/admin/views/Programs/view.tsx`
- `apps/web/src/components/admin/views/Programs/form.tsx`
- `apps/web/src/components/admin/views/Programs/ProgramTagsStep.tsx`
- `apps/web/src/components/admin/views/Programs/ProgramComponentsStep.tsx`
- `apps/web/src/components/admin/views/Programs/ProgramDeliveryDialog.tsx`
- `apps/api/app/Domain/Admin/ProgramController.php`
- `apps/api/app/Domain/Admin/ProgramTagController.php`
- `apps/api/app/Domain/Admin/ProgramComponentController.php`
- `apps/api/app/Domain/Admin/ProgramRelationController.php`
- `apps/api/app/Domain/Admin/ProgramBatchController.php`
- `apps/api/app/Domain/Admin/ProgramSessionController.php`

## 9. Materi, media, dan konten Program

**Status: TERHUBUNG**

1. Admin memilih Program dan membuka konten.
2. Curriculum dapat membuat module dan lesson.
3. Lesson memilih INFORMATION, EXTERNAL_LINK, FILE_DOWNLOAD, EMBEDDED_PAGE, VIDEO, atau jenis lain.
4. File di-upload lewat media asset.
5. Publish lesson membuat isi terlihat di Workspace.
6. Generic component dapat mempunyai content draft/published/archive.
7. Media library dapat dipakai ulang lintas content.

**Bukti utama:**
- `apps/web/src/components/admin/views/ProgramContent/view.tsx`
- `apps/web/src/components/admin/views/ProgramContent/MaterialEditor.tsx`
- `apps/web/src/components/admin/views/ProgramContent/GenericContentEditor.tsx`
- `apps/web/src/components/admin/views/MediaLibrary/view.tsx`
- `apps/api/app/Domain/Learning/CurriculumController.php`
- `apps/api/app/Domain/Admin/MediaAssetController.php`
- `apps/api/app/Domain/Admin/ProgramComponentContentController.php`

## 10. Sesi, jadwal, mentor, dan attendance

### 10.1 Mentor assignment

**Status: TERHUBUNG**

1. Admin membuat Batch dan Session.
2. Admin membuka Delivery dan memilih mentor options.
3. Admin menetapkan mentor assignment beserta role/kapasitas.
4. Siswa dapat memilih mentor jika mode assignment adalah STUDENT atau HYBRID.
5. Reservasi dibuat pada enrollment dan session tertentu.
6. Admin dapat mengakhiri assignment dan melepas reservasi aktif.

### 10.2 Jadwal mentor

**Status: TERHUBUNG**

1. Mentor membuka Workspace mode Mengajar.
2. UI memanggil jadwal mentor, log sesi, dan saldo wallet.
3. Mentor dapat membuka sesi, melihat peserta, mencatat attendance, dan menyelesaikan sesi.
4. Complete-and-log menulis log durasi dan siswa.
5. Sistem menampilkan rekap honor dan payslip digital.

### 10.3 Schedule tools siswa/admin

**Status: TERHUBUNG**

1. Admin mengelola available time dan menggenerator jadwal.
2. Admin membuat, memulai, meng-overrides attendance, dan upload documentation pada class session.
3. Student dapat check-in, reschedule, dan submit feedback.
4. Schedule Evaluation memperlihatkan recap evaluasi.

**Bukti utama:**
- `apps/web/src/components/workspace/MentorWorkspaceView.tsx`
- `apps/web/src/components/workspace/MentorSessionModal.tsx`
- `apps/web/src/components/admin/views/Programs/ProgramMentorAssignments.tsx`
- `apps/api/app/Domain/Admin/SessionMentorAssignmentController.php`
- `apps/api/app/Domain/Learning/SessionAttendanceController.php`
- `apps/api/app/Domain/Learning/ScheduleComponentController.php`
- `apps/api/app/Domain/Learning/ScheduleController.php`

## 11. Rekrutmen mentor

**Status: TERHUBUNG**

1. Calon mentor mengisi formulir publik.
2. API menyimpan application.
3. Admin membuka daftar aplikasi mentor.
4. Admin melihat detail dan mengubah status.
5. Status diteruskan ke proses rekrutmen/role akun terkait.

**Bukti utama:**
- `apps/web/src/app/become-mentor/page.tsx`
- `apps/web/src/app/admin/mentor-applications/page.tsx`
- `apps/api/app/Domain/Learning/MentorApplicationController.php`

## 12. Dompet, honor, dan withdrawal

**Status: TERHUBUNG**

1. User membuka `/wallet`.
2. UI memanggil wallet/student balance, mentor balance, pending balance, dan transaksi terbaru.
3. User dapat mengatur atau mengubah PIN 6 digit.
4. Checkout order dapat membayar melalui dompet dengan PIN.
5. Mentor mengajukan withdraw dengan data rekening.
6. Backend membuat withdrawal dengan status menunggu.
7. Admin melihat, menyetujui, atau menolak withdrawal.

**Bukti utama:**
- `apps/web/src/app/wallet/page.tsx`
- `apps/web/src/components/wallet/PayWithWalletModal.tsx`
- `apps/api/app/Domain/Finance/WalletController.php`
- `apps/api/app/Domain/Finance/WalletService.php`

## 13. Finance, invoice, holds, dan laporan

**Status: TERHUBUNG**

1. Admin melihat transaction, invoice, withdrawal, holds, report, dan order finance.
2. Transaction dapat dibuat/diapprove/reject sesuai permission.
3. Invoice dapat dikelola.
4. Wallet hold dapat dibuat, dilepas, atau diputus forfeit.
5. Finance report memiliki custom, daily revenue, dan summary.
6. Admin dapat melakukan manual confirm atau perubahan status order.

**Bukti utama:**
- `apps/web/src/components/admin/views/finance/*`
- `apps/web/src/components/admin/views/FinanceOrders/view.tsx`
- `apps/web/src/components/admin/views/FinanceHolds/view.tsx`
- `apps/api/app/Domain/Finance/*`
- `apps/api/app/Domain/Sales/OrderController.php`

## 14. Store, poin, dan fulfillment

**Status: TERHUBUNG**

1. UI store memuat katalog produk publik.
2. User melihat saldo poin.
3. Detail produk memilih quantity, point/cash/mixed, dan alamat pengiriman.
4. API membuat StoreOrder.
5. User memantau status `pending`, `confirmed`, `shipped`, `completed`, atau `cancelled`.
6. Admin store mengelola produk dan status pesanan pengiriman.

**Bukti utama:**
- `apps/web/src/app/store/page.tsx`
- `apps/web/src/app/store/[slug]/page.tsx`
- `apps/web/src/app/store/orders/page.tsx`
- `apps/web/src/app/points/page.tsx`
- `apps/web/src/components/admin/views/StoreCatalog/view.tsx`
- `apps/web/src/components/admin/views/StoreShipments/view.tsx`
- `apps/api/app/Domain/Store/*`
- `apps/api/app/Domain/Gamification/*`

## 15. Sertifikat

**Status: TERHUBUNG**

1. Admin mengelola certificate template.
2. Sistem dapat menerbitkan certificate saat completion atau admin menerbitkan manual.
3. Queue/admin certificate dapat approve, revoke, atau restore.
4. Workspace menampilkan certificate yang tersedia.
5. Public verification dapat membuka serial certificate.

**Bukti utama:**
- `apps/web/src/components/admin/views/ComponentCertificates/view.tsx`
- `apps/web/src/components/admin/views/MonitorCertificateValidation/view.tsx`
- `apps/web/src/app/certificates/verify/[serial]/page.tsx`
- `apps/web/src/components/workspace/CertificateModal.tsx`
- `apps/api/app/Domain/Certificate/*`

## 16. CMS, theme, dan pengaturan global

**Status: TERHUBUNG**

1. Admin mengelola post dan page.
2. Admin mengelola menu, palette warna, dan setting global.
3. Public menu dan palette dapat dipakai frontend.
4. Theme initializer menyimpan CSS palette lokal dari backend.

**Bukti utama:**
- `apps/web/src/components/admin/views/CMSPosts/view.tsx`
- `apps/web/src/components/admin/views/ColorPalette/view.tsx`
- `apps/web/src/components/admin/views/MenuManagement/view.tsx`
- `apps/web/src/components/ThemeInitializer.tsx`
- `apps/api/app/Domain/CMS/*`
- `apps/api/app/Domain/System/ColorPaletteController.php`
- `apps/api/app/Domain/Admin/MenuController.php`

## 17. User, role, branch, dan permissions

**Status: TERHUBUNG**

1. Superadmin/admin membuka Users.
2. UI membuat atau mengubah user dan role.
3. Role Permission view mengelola role dan daftar permission.
4. Branch view mengelola cabang dan consolidation.
5. Backend memvalidasi permission pada route.

**Bukti utama:**
- `apps/web/src/components/admin/views/Users/view.tsx`
- `apps/web/src/components/admin/views/RolesPermissions/view.tsx`
- `apps/web/src/components/admin/views/Consolidation/view.tsx`
- `apps/api/app/Domain/Admin/UserController.php`
- `apps/api/app/Domain/Admin/RoleController.php`

## 18. Monitor, physical room, dan database manager

**Status: TERHUBUNG**

1. Monitor live menampilkan attempt/proctor, incident, dan action.
2. Monitor sessions/analysis/result menampilkan sesi dan analytics.
3. Physical room mengelola ruangan cabang.
4. Database Manager memanggil metric dan execute action terbatas.

**Gap:**
- database action harus diberi audit, allowlist, confirmation, dan blast-radius guard;
- UI belum boleh menebak permission backend.

**Bukti utama:**
- `apps/web/src/components/admin/views/Monitor*`
- `apps/web/src/components/admin/views/SchedulePhysicalRoom/view.tsx`
- `apps/web/src/components/admin/views/DatabaseManager/view.tsx`
- `apps/api/app/Domain/System/DatabaseManagerController.php`

## 19. Gap lintas aplikasi

### 19.1 Halaman atau link yang belum ditemukan

1. Login memiliki tautan `/auth/forgot-password`, tetapi halaman tidak terlihat pada daftar App Router.
2. Beberapa tab admin memakai `PlaceholderView` untuk setting umum.
3. `ViewMap` pada `AdminLayout` melampaui enum `AdminViewKey` lama pada Zustand; sinkronisasi tipe perlu dipastikan.
4. `CurriculumBuilderView` terdaftar tetapi menu aktif tidak membuatnya? Konten bisa memakai `ProgramContent` dan learning curriculum sebagai jalur baru.

### 19.2 Gap CBT

1. Timer soal memakai 120 menit statis.
2. Status attempt dan jawaban final belum sepenuhnya diturunkan dari server `ends_at`.
3. Auto-submit memanggil `window.confirm`, sehingga perlu mode submit force tanpa konfirmasi saat waktu habis.
4. Beberapa endpoint/event proctor sudah ada, tetapi event bukan bukti preventif 100%.

### 19.3 Gap checkout

1. Detail batch boleh dipilih dan harga override dihitung, tetapi checkout perlu memasukkan `batch_id` ke order payload.
2. Grant hanya boleh dibuat server oleh webhook atau acquisition service.
3. UI callback Midtrans tidak boleh menjadi sumber tunggal status.

### 19.4 Gap konten

1. Uji kontrak UI belum lulus untuk aksi komponen unavailable dan sandbox/storage workspace.
2. Jangan mengandalkan test kontrak lama tanpa memperiksa implementasi aktual.

### 19.5 Gap operasional

1. DBeaver belum digunakan pada flow verifikasi.
2. Build frontend dan suite backend penuh belum menjadi bukti readiness.
3. Smoke test browser untuk login, checkout, CBT, workspace, admin, wallet, dan store belum selesai.

## 20. Urutan verifikasi flow yang direkomendasikan

1. Auth:
   register/login/logout/401/role redirect.
2. Katalog dan enrollment:
   gratis, voucher, paid webhook, dan batch.
3. Workspace:
   access, curriculum, progress, certificate, archive/restore.
4. CBT:
   start, autosave, heartbeat, submit, result, proctor.
5. Admin Program:
   draft, tag, component, batch, session, publish.
6. Mentor:
   assignment, schedule, attendance, log, payslip.
7. Finance:
   wallet PIN, withdrawal approve/reject, hold, invoice, report.
8. Store:
   catalog, point/cash checkout, fulfillment.
9. CMS/theme/menu/role:
   permission dan cache behavior.
10. Certificate:
   issue, approve, revoke, restore, public verify.

## 21. Ringkasan keputusan arsitektur

- User entitlement authoritative adalah `ProgramAccess`.
- Order adalah riwayat transaksi; order paid bukan bukti tunggal enrollment.
- Progress authoritative berasal dari activity ledger backend.
- CBT result authoritative dihitung dari server saat submit.
- Workspace menampilkan komponen berdasarkan status access dan komponen active.
- Admin Program memakai lifecycle dengan audit reason.
- Pembayaran, grant, reschedule, dan certificate memakai transaksi serta idempotensi server.
- Frontend harus menganggap API sebagai otoritas dan tidak memperbarui entitlement/progress secara lokal.
