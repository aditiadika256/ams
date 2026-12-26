# Audit Flow Aktual — Roni 007

### Promt Ai 

```text
Baca `roni-005-flow.md` sebagai baseline, lalu audit seluruh kode aktual di workspace untuk membuat file `roni-007-flow2.md` yang jauh lebih mendalam, jelas, dan berbasis bukti kode.

Aturan ketat:
1. Abaikan folder/file: `.agent/`, `.agents/`, `skills/`, `node_modules/`, `vendor/`, `.git/`, `storage/`, `public/build/`, `.next/`.
2. Jangan mengarang route, controller, tabel, atau komponen. Setiap langkah wajib mencantumkan path file/simbol yang diverifikasi di workspace. Jika tidak ditemukan di kode, beri label `[BELUM TERVERIFIKASI / GAP]`.
3. Gaya penulisan WAJIB naratif berbasis skenario end-to-end (seperti: "User login sebagai admin, membuat program, lalu dipecah ke skenario-skenario yang memungkinkan"), bukan sekadar ringkasan per controller atau endpoint.
4. Awali dokumen dengan **Daftar Isi** (anchor link Markdown) yang mencakup Bagian 0 hingga Bagian 5.

Struktur wajib `roni-007-flow2.md`:

- **Daftar Isi** (lengkap dengan tautan anchor ke semua bagian & skenario).

- **Bagian 0: Flow Awal & Orkestrasi Lintas Peran**
  - **Masuk & Redirect:** alur auth (registrasi, email/password, Google callback, logout/401/idle timer) + tandai gap `/auth/forgot-password` dan sinkronisasi `ViewMap`/permission.
  - **Peta Skenario Awal (Admin → Student → Mentor):** ringkas dalam diagram teks/tabel bagaimana 1 program yang dibuat admin bercabang ke skenario gratis, voucher/enrollment code, berbayar + batch (termasuk risiko `batch_id` di payload order), lalu memicu komponen workspace & reservasi mentor.
  - **Kontrak Kebenaran Data (State Authority):** tabel singkat *UI/Trigger* vs *Otoritas Server* (`ProgramAccess`, webhook pembayaran, progress ledger, `ends_at`/skor CBT, wallet hold).

- **Bagian 1: Skenario Student**
  - Registrasi/login/Google callback & redirect peran.
  - Katalog publik, pilih batch `OPEN`, dan percabangan ambil program (gratis, voucher/enrollment code idempoten, berbayar + batch, gagal bayar/webhook pending).
  - Personal Workspace (filter/arsip/restore, komponen aktif vs terbatas saat status non-aktif).
  - Materi & progress belajar (module/lesson, tandai selesai idempoten, pemicu sertifikat).
  - CBT & proctoring (normal, refresh/putus koneksi, heartbeat 30s, waktu habis/auto-submit dengan catatan bug `window.confirm` & timer statis 2 jam).
  - Jadwal (check-in, pilih mentor jika `STUDENT`/`HYBRID`, reschedule, feedback).
  - Store & poin (cash/point/mixed), dompet & PIN 6 digit, sertifikat & verifikasi publik.

- **Bagian 2: Skenario Mentor**
  - Rekrutmen/aplikasi calon mentor hingga perubahan status akun/role.
  - Assignment admin vs reservasi siswa (`STUDENT`/`HYBRID`) dan kapasitas sesi.
  - Sesi berjalan (jadwal, attendance, complete-and-log durasi & siswa).
  - Honor, saldo tertahan (*pending balance*), payslip digital.
  - Withdrawal (pengajuan rekening, status menunggu, disetujui/ditolak/hold) dan pelepasan assignment saat ada reservasi aktif.

- **Bagian 3: Skenario Admin**
  - Dashboard, `MenuManagement`, `ViewMap`, dan sinkronisasi permission frontend-backend.
  - User, Role, Branch, dan Consolidation.
  - Program Wizard (`DRAFT` → Basics, Tags, Components, Relations, Batches, Sessions → valid vs tidak valid → `PUBLISHED`, unpublish, archive, restore dengan reason/audit).
  - Konten & media (curriculum, generic component content, media library).
  - CBT admin (context, bank soal & enum canonical, review/approve/reject, blueprint/package, session/roster/token/check-in, live proctor incident/action, export & item analysis).
  - Finance (transaction approve/reject, invoice, wallet hold/forfeit, manual confirm order, laporan).
  - Store catalog & shipments, sertifikat (template, issue manual, approve, revoke, restore), CMS/palette/theme, serta Monitor & DatabaseManager (audit, allowlist, blast-radius guard).

- **Bagian 4: Analisis Keterkaitan, Inkonsistensi, & Gap**
  - Bandingkan klaim `roni-005-flow.md` dengan kode aktual.
  - Kelompokkan jelas menjadi: *Terhubung Penuh*, *Terhubung Parsial / Berisiko*, *Seharusnya Terkait tapi Belum/Tidak Terkait*, dan *Dead Code / Orphaned UI atau Route*.
  - Sertakan dampak bisnis dan prioritas perbaikan.

- **Bagian 5: Checklist Verifikasi End-to-End**
  - Urutan uji smoke test lintas peran (auth → katalog/batch/webhook → workspace → CBT → admin program → mentor → finance → store → CMS/role → sertifikat).

Format setiap skenario wajib memuat:
- **Precondition**
- **Langkah Skenario**
- **Percabangan / Edge Case**
- **Dampak Lintas Peran**
- **Bukti File / Simbol**
- **Status (`TERHUBUNG` / `PARSIAL` / `BELUM TERHUBUNG` / `BELUM TERVERIFIKASI`)**

Eksekusi:
- Tulis hasil langsung ke `roni-007-flow2.md`.
- Jika terlalu panjang untuk satu kali tulis, selesaikan **Daftar Isi + Bagian 0–1** terlebih dahulu, lalu lanjutkan **Bagian 2–5** ke file yang sama tanpa menghapus bagian sebelumnya."
```

### Pengantar Hasil

```text
Dokumen audit end-to-end berbahasa Indonesia telah dibuat di roni-007-flow2.md. Isinya mencakup Daftar Isi Bagian 0–5, 26 skenario berformat wajib, bukti file/simbol, status, perbandingan baseline, temuan berprioritas, dan checklist smoke test. Validasi menemukan seluruh tautan file dan anchor TOC valid, semua skenario memiliki keenam field, dan tidak ada trailing whitespace. Smoke test runtime tidak dijalankan; checklist di dokumen adalah rencana verifikasi.
```

Dokumen ini menelusuri alur dari layar pengguna ke API, otoritas server, dan dampak ke peran lain. Status **TERHUBUNG** berarti jalur terkait ditemukan di UI dan backend (sebagian jalur juga memiliki test); status itu bukan klaim bahwa semua integrasi eksternal sudah diuji runtime. **PARSIAL** berarti kontrak atau sebagian langkah ada, tetapi ditemukan celah/ketidakselarasan. **BELUM TERHUBUNG** berarti tidak ditemukan sambungan UI/API yang diperlukan. **BELUM TERVERIFIKASI** berarti bukti workspace belum cukup untuk menyimpulkan.

## Daftar Isi

- [Bagian 0: Flow Awal & Orkestrasi Lintas Peran](#bagian-0)
  - [0.1 Masuk, redirect, dan sesi](#s0-1-masuk-redirect)
  - [0.2 Peta skenario Admin → Student → Mentor](#s0-2-peta-skenario)
  - [0.3 Kontrak kebenaran data](#s0-3-kontrak-data)
- [Bagian 1: Skenario Student](#bagian-1)
  - [1.1 Registrasi, login, Google callback, dan redirect](#s1-1-auth-student)
  - [1.2 Katalog publik dan pilihan batch OPEN](#s1-2-katalog-batch)
  - [1.3 Akses gratis, voucher, dan enrollment code](#s1-3-akses-gratis-kode)
  - [1.4 Checkout berbayar, batch, dan webhook](#s1-4-checkout-berbayar)
  - [1.5 Personal Workspace, filter, arsip, dan restore](#s1-5-workspace)
  - [1.6 Materi, progress, dan penyelesaian program](#s1-6-materi-progress)
  - [1.7 CBT dan proctoring](#s1-7-cbt)
  - [1.8 Jadwal, check-in, reschedule, dan feedback](#s1-8-jadwal)
  - [1.9 Store, poin, wallet, dan PIN](#s1-9-store-wallet)
  - [1.10 Sertifikat dan verifikasi publik](#s1-10-sertifikat)
- [Bagian 2: Skenario Mentor](#bagian-2)
  - [2.1 Rekrutmen mentor dan perubahan status](#s2-1-rekrutmen)
  - [2.2 Assignment admin, reservasi siswa, dan kapasitas](#s2-2-assignment-reservasi)
  - [2.3 Sesi berjalan, attendance, dan log](#s2-3-sesi-attendance)
  - [2.4 Honor, saldo tertahan, payslip, dan withdrawal](#s2-4-honor-withdrawal)
- [Bagian 3: Skenario Admin](#bagian-3)
  - [3.1 Dashboard, MenuManagement, ViewMap, dan permission](#s3-1-dashboard-menu)
  - [3.2 User, Role, Branch, dan Consolidation](#s3-2-user-role-branch)
  - [3.3 Program Wizard dan transisi publikasi](#s3-3-program-wizard)
  - [3.4 Konten, curriculum, dan media](#s3-4-konten-media)
  - [3.5 CBT admin sampai analisis item](#s3-5-cbt-admin)
  - [3.6 Finance: transaksi, invoice, wallet hold, order, laporan](#s3-6-finance)
  - [3.7 Store catalog, order, dan shipment](#s3-7-store)
  - [3.8 Sertifikat: template, issue, approval, revoke, restore](#s3-8-certificate-admin)
  - [3.9 CMS, palette/theme, Monitor, dan DatabaseManager](#s3-9-cms-system)
- [Bagian 4: Analisis Keterkaitan, Inkonsistensi, & Gap](#bagian-4)
  - [Perbandingan ringkas dengan baseline](#s4-baseline)
  - [4.1 Terhubung Penuh](#s4-1-terhubung-penuh)
  - [4.2 Terhubung Parsial / Berisiko](#s4-2-parsial)
  - [4.3 Seharusnya Terkait tapi Belum/Tidak Terkait](#s4-3-belum-terkait)
  - [4.4 Dead Code / Orphaned UI atau Route](#s4-4-orphaned)
- [Bagian 5: Checklist Verifikasi End-to-End](#bagian-5)

---

<a id="bagian-0"></a>
## Bagian 0: Flow Awal & Orkestrasi Lintas Peran

<a id="s0-1-masuk-redirect"></a>
### 0.1 Masuk, redirect, dan sesi

**Precondition:** Pengguna memiliki akun lokal atau akun Google, browser membuka aplikasi web, dan konfigurasi OAuth tersedia.

**Langkah Skenario:**
1. Pengguna mendaftar atau mengirim email/password melalui halaman auth. API menyediakan `POST auth/register` dan `POST auth/login`; autentikasi dibatasi throttle.
2. Untuk Google, UI meminta URL dari `GET auth/google`, browser mengikuti OAuth, lalu `AuthController::googleCallback` mencari/membuat akun dan mengarahkan token/error ke halaman callback frontend.
3. Callback frontend menyimpan sesi dan meneruskan pengguna sesuai role/tujuan yang tersedia. Pengguna dapat logout dari UI; store memanggil API logout dan membersihkan sesi lokal.
4. Jika API mengembalikan 401, client membersihkan token dan mengarahkan ulang ke login. `IdleTimerProvider` memberi peringatan idle lalu melakukan logout senyap dan redirect.
5. Tautan lupa password ada di halaman login, tetapi route halaman maupun endpoint reset password tidak ditemukan pada daftar route yang ditelusuri.

**Percabangan / Edge Case:** Google callback mengirim token dalam query redirect; keamanan redirect/replay harus divalidasi saat uji runtime. `/auth/forgot-password` adalah **[BELUM TERVERIFIKASI / GAP]**. `ViewMap`, `AdminViewKey`, `ViewPermissions`, menu seeder, permission backend, serta daftar permission yang dikirim API tidak membentuk satu kontrak yang terbukti sinkron.

**Dampak Lintas Peran:** Role dan permission menentukan halaman admin/mentor yang tampil, sementara otorisasi API tetap ditentukan middleware backend. Perbedaan tampilan dan izin server dapat membuat menu hilang, placeholder muncul, atau API menolak aksi.

**Bukti File / Simbol:** [api.php](apps/api/routes/api.php) (`auth/register`, `auth/login`, `auth/google`, `auth/google/callback`, `auth/logout`); [AuthController.php](apps/api/app/Domain/Auth/AuthController.php) (`register`, `login`, `googleRedirect`, `googleCallback`, `logout`); [callback/page.tsx](<apps/web/src/app/auth/google/callback/page.tsx>); [useAuthStore.ts](apps/web/src/store/useAuthStore.ts); [api.ts](apps/web/src/lib/api.ts) (handler 401); [IdleTimerProvider.tsx](apps/web/src/components/auth/IdleTimerProvider.tsx); [login/page.tsx](apps/web/src/app/auth/login/page.tsx); [AdminLayout.tsx](apps/web/src/components/admin/layout/AdminLayout.tsx); [useAdminStore.ts](apps/web/src/store/useAdminStore.ts).

**Status:** **PARSIAL**

<a id="s0-2-peta-skenario"></a>
### 0.2 Peta skenario Admin → Student → Mentor

**Precondition:** Admin membuat program dengan komponen yang tersedia dan memilih apakah program memerlukan batch, pembayaran, assessment, atau sesi mentor.

**Langkah Skenario:**

```text
Admin: Program DRAFT → komponen/aturan selesai → PUBLISHED
  ├─ gratis → student free-enroll → ProgramAccess → Workspace
  ├─ voucher/enrollment code → student redeem → ProgramAccess → Workspace
  └─ berbayar → checkout → Order → webhook/konfirmasi → ProgramAccess → Workspace
       └─ bila ada batch: batch_id harus ikut payload order (UI checkout saat ini tidak mengirimnya)

Workspace aktif
  ├─ materi/lesson → progress ledger → completion rule → sertifikat
  ├─ assessment → sesi/attempt CBT → skor server → progress/completion
  └─ sesi mentor → reservasi student (mode STUDENT/HYBRID)
       └─ assignment mentor → kapasitas/reserved_count → sesi/attendance/log → honor
```

**Percabangan / Edge Case:** Jenis program, harga, batch, dan komponen memengaruhi jalur akses. Jalur batch pada detail katalog ada, tetapi checkout kehilangan `batch_id`; order backend memang menerima `programs.*.batch_id`. Jika pembayaran tertunda, entitlement bergantung pada konfirmasi server/webhook, bukan tampilan Snap. Kapasitas reservasi harus dibedakan dari assignment manual admin.

**Dampak Lintas Peran:** Kesalahan checkout berpengaruh ke cohort siswa dan laporan admin. Sesi mentor yang telah direservasi memengaruhi slot mentor, honor, dan kemungkinan admin menghapus assignment.

**Bukti File / Simbol:** [program detail](<apps/web/src/app/programs/[id]/page.tsx>); [checkout/page.tsx](apps/web/src/app/checkout/page.tsx); [OrderStoreRequest.php](apps/api/app/Http/Requests/Sales/OrderStoreRequest.php); [CreateOrder.php](apps/api/app/Actions/Orders/CreateOrder.php); [PaymentWebhookController.php](apps/api/app/Domain/Sales/PaymentWebhookController.php); [ProgramAccess](apps/api/app/Models/ProgramAccess.php); [ProgramProgressTest.php](apps/api/tests/Feature/ProgramProgressTest.php); [WorkspaceMentorReservationController.php](apps/api/app/Domain/Workspace/WorkspaceMentorReservationController.php); [ReserveSessionMentor.php](apps/api/app/Actions/Programs/ReserveSessionMentor.php); [AssignSessionMentor.php](apps/api/app/Actions/Programs/AssignSessionMentor.php).

**Status:** **PARSIAL**

<a id="s0-3-kontrak-data"></a>
### 0.3 Kontrak kebenaran data (State Authority)

**Precondition:** Pengguna membaca data yang sama dari UI, API, dan penyimpanan server.

**Langkah Skenario:** Anggap browser sebagai pemicu/peraga; keputusan akses, pembayaran, progress, nilai ujian, dan hold uang harus berasal dari server.

| UI / Trigger | Otoritas Server | Batasan yang diverifikasi |
|---|---|---|
| Tombol beli / callback Snap | `Order`, konfirmasi pembayaran dan `ProgramAccess` | Callback UI bukan entitlement. `ConfirmPaidOrder` memeriksa nominal; webhook punya handler sendiri. |
| Kartu Workspace, status aktif/arsip | `ProgramAccess` dan event/activity ledger | Arsip hanya memengaruhi daftar; completion dan progress disimpan server. |
| Klik lesson selesai | `ProgramAccessActivity` dan `EvaluateProgramCompletion` | Endpoint completion menggunakan key idempotensi; test membuktikan retry lesson tidak menggandakan progress. |
| Timer/submit CBT | `ExamAttempt`, `ExamSession`, skor dihitung `ExamController` | UI timer statis 2 jam; pemeriksaan `ends_at` pada authorizer yang ditelusuri belum ditemukan, sehingga batas waktu authoritative **[BELUM TERVERIFIKASI / GAP]**. |
| Klaim sertifikat | `CertificateController` dan `ProgramCertificate` | Ada dua jalur evaluasi kelulusan yang berpotensi tidak sinkron dengan template/approval. |
| Reservasi/withdrawal mentor | assignment/session, `Wallet`, `WalletHold`, dan withdrawal | `pending_balance` terpisah dari saldo tersedia; detail pelepasan hold/withdrawal perlu diuji lintas status. |

**Percabangan / Edge Case:** Jika UI menampilkan sukses sebelum otoritas server menetapkan state final, refresh/retry bisa mengubah hasil yang terlihat. Tabel ini bukan klaim bahwa semua provider pembayaran atau rekonsiliasi eksternal telah diuji.

**Dampak Lintas Peran:** Menentukan apakah student benar-benar memperoleh akses, apakah admin melihat status finansial final, dan apakah mentor dapat menarik honor.

**Bukti File / Simbol:** [ConfirmPaidOrder.php](apps/api/app/Actions/Access/ConfirmPaidOrder.php); [EvaluateProgramCompletion.php](apps/api/app/Actions/Access/EvaluateProgramCompletion.php); [ExamController.php](apps/api/app/Domain/CBT/ExamController.php); [Wallet.php](apps/api/app/Models/Wallet.php); [ProgramProgressTest.php](apps/api/tests/Feature/ProgramProgressTest.php).

**Status:** **TERHUBUNG** untuk otoritas inti yang disebutkan; sinkronisasi seluruh edge case tetap **PARSIAL**.

---

<a id="bagian-1"></a>
## Bagian 1: Skenario Student

<a id="s1-1-auth-student"></a>
### 1.1 Registrasi, login, Google callback, dan redirect peran

**Precondition:** Student belum login atau membuka sesi yang kedaluwarsa; akun bisa dibuat lokal atau melalui Google.

**Langkah Skenario:** Student mengisi registrasi/login, atau memilih Google. Backend membuat/mengautentikasi akun dan frontend menyimpan token. Callback menentukan navigasi berikutnya; dashboard mengarahkan student ke `/workspace`. Logout manual atau idle menutup sesi, sedangkan 401 membersihkan sesi lokal.

**Percabangan / Edge Case:** Role yang tidak dikenali atau callback dengan error perlu diuji. Forgot password hanya berupa tautan; **[BELUM TERVERIFIKASI / GAP]** tidak ada route UI/API yang ditemukan. Redirect peran tidak boleh dianggap aman hanya dari state frontend.

**Dampak Lintas Peran:** Role hasil auth mengontrol tampilan student/mentor/admin; backend tetap harus menolak role tanpa izin.

**Bukti File / Simbol:** [AuthController.php](apps/api/app/Domain/Auth/AuthController.php); [api.php](apps/api/routes/api.php); [callback/page.tsx](<apps/web/src/app/auth/google/callback/page.tsx>); [dashboard/page.tsx](apps/web/src/app/dashboard/page.tsx); [api.ts](apps/web/src/lib/api.ts); [IdleTimerProvider.tsx](apps/web/src/components/auth/IdleTimerProvider.tsx).

**Status:** **PARSIAL**

<a id="s1-2-katalog-batch"></a>
### 1.2 Katalog publik dan pilihan batch OPEN

**Precondition:** Program telah `PUBLISHED`, batch memiliki status `OPEN`, dan student dapat mengakses katalog publik.

**Langkah Skenario:** Student menelusuri katalog/detail program, membaca harga dan batch, lalu memilih batch yang terbuka. UI detail menyertakan `batch_id` pada link checkout dan dapat menampilkan `price_override`.

**Percabangan / Edge Case:** Batch yang sudah penuh/tidak `OPEN`, bukan milik program, atau harga override harus ditolak/ditampilkan benar oleh server. Pemilihan batch belum efektif sampai batch ikut order.

**Dampak Lintas Peran:** Pilihan batch mengikat siswa ke cohort, jadwal, kapasitas mentor, dan laporan program.

**Bukti File / Simbol:** [api.php](apps/api/routes/api.php) (`GET programs`, `GET programs/{program}`); [ProgramController.php](apps/api/app/Domain/Sales/ProgramController.php); [program detail](<apps/web/src/app/programs/[id]/page.tsx>); [ProgramBatchController.php](apps/api/app/Domain/Admin/ProgramBatchController.php).

**Status:** **PARSIAL**

<a id="s1-3-akses-gratis-kode"></a>
### 1.3 Akses gratis, voucher, dan enrollment code

**Precondition:** Program gratis atau kode voucher/enrollment valid, belum kedaluwarsa, serta terikat ke program/batch yang sesuai.

**Langkah Skenario:** Student meminta free enrollment atau mengirim kode. Backend membuat `ProgramAccess`; Workspace kemudian menampilkan akses. Di Workspace, key idempotensi disimpan di `sessionStorage` untuk mencoba ulang permintaan yang sama.

**Percabangan / Edge Case:** Backend mendukung redeem voucher dan enrollment code. Namun `EnrollmentCodeModal` membuat UUID baru setiap klik, sedangkan halaman Workspace mempertahankan key per jenis+kode; bila respons hilang sesudah server berhasil, percobaan ulang dari modal dapat memakai key baru dan tidak mengulang operasi secara idempoten. Kode salah/dipakai orang lain/kedaluwarsa harus menghasilkan error, bukan sukses palsu.

**Dampak Lintas Peran:** Grant menjadi entitlement yang terlihat di Workspace dan dapat dipantau admin; double-submit berisiko membingungkan student bila alur modal dan Workspace memberi hasil berbeda.

**Bukti File / Simbol:** [api.php](apps/api/routes/api.php) (`free-enrollments`, `redeem-voucher`, `redeem-enrollment-code`); [FreeEnrollmentController.php](apps/api/app/Domain/Access/FreeEnrollmentController.php); [RedeemAccessCode.php](apps/api/app/Actions/Access/RedeemAccessCode.php); [workspace/page.tsx](apps/web/src/app/workspace/page.tsx) (`redeemCode`); [EnrollmentCodeModal.tsx](apps/web/src/components/programs/EnrollmentCodeModal.tsx); [ProgramAcquisitionTest.php](apps/api/tests/Feature/ProgramAcquisitionTest.php).

**Status:** **PARSIAL**

<a id="s1-4-checkout-berbayar"></a>
### 1.4 Checkout berbayar, batch, dan webhook

**Precondition:** Student login, program berbayar aktif, dan provider pembayaran siap. Jika program menggunakan batch, student sebelumnya memilih batch `OPEN`.

**Langkah Skenario:** Student masuk halaman checkout, UI membuat order, server menghitung total dan membuat item. Provider memproses pembayaran; webhook/konfirmasi server mengubah status order dan memberi akses. Siswa baru seharusnya mengandalkan status order/ProgramAccess dari server, bukan sekadar callback browser.

**Percabangan / Edge Case:** Detail program meneruskan `batch_id` melalui query, tetapi checkout membuat payload `{ id, quantity }` tanpa `batch_id`. `OrderStoreRequest` dan `CreateOrder` menerima/validasi batch, namun kemampuan server itu tidak menutup hilangnya nilai di UI. Jika batch wajib, pesanan berpotensi dibuat tanpa cohort. Pembayaran pending/gagal harus tetap tanpa akses sampai server mengonfirmasi; webhook duplikat juga harus aman.

**Dampak Lintas Peran:** Akses tanpa batch dapat mengacaukan roster, penjadwalan, reservasi mentor, dan rekonsiliasi penjualan.

**Bukti File / Simbol:** [program detail](<apps/web/src/app/programs/[id]/page.tsx>); [checkout/page.tsx](apps/web/src/app/checkout/page.tsx) (`createOrder`); [OrderStoreRequest.php](apps/api/app/Http/Requests/Sales/OrderStoreRequest.php); [CreateOrder.php](apps/api/app/Actions/Orders/CreateOrder.php); [PaymentWebhookController.php](apps/api/app/Domain/Sales/PaymentWebhookController.php); [ConfirmPaidOrder.php](apps/api/app/Actions/Access/ConfirmPaidOrder.php).

**Status:** **PARSIAL**

<a id="s1-5-workspace"></a>
### 1.5 Personal Workspace, filter, arsip, dan restore

**Precondition:** Student memiliki satu atau lebih `ProgramAccess`; status dapat aktif, selesai, disuspend, atau diarsipkan.

**Langkah Skenario:** Student membuka Workspace, mencari/filter status, melihat batch dan sesi berikutnya, lalu mengarsipkan kartu yang tidak ingin ditampilkan. Restore mengembalikan kartu tanpa membuat ulang entitlement. Student membuka detail access untuk curriculum, component content, sesi, dan sertifikat.

**Percabangan / Edge Case:** Archive adalah tampilan, bukan pencabutan akses. Access nonaktif/suspend tidak boleh dianggap aktif hanya karena kartu tersimpan. Halaman workspace membedakan student dan mentor melalui tab/role, sementara query Workspace mengembalikan state dari backend.

**Batas komponen:** Tombol tandai lesson selesai hanya tampil saat `access.status === 'ACTIVE'`; komponen native yang belum punya aktivitas (mis. meeting tanpa sesi berikutnya) ditampilkan tanpa aksi. Akses konten/asset juga melalui endpoint yang mengotorisasi ProgramAccess.

**Dampak Lintas Peran:** Status access menjadi dasar admin memantau enrollment; mentor reservation dan akses assessment ikut bergantung pada entitlement yang sama.

**Bukti File / Simbol:** [WorkspaceController.php](apps/api/app/Domain/Workspace/WorkspaceController.php); [WorkspaceQuery.php](apps/api/app/Queries/WorkspaceQuery.php); [ProgramAccess.php](apps/api/app/Models/ProgramAccess.php); [workspace/page.tsx](apps/web/src/app/workspace/page.tsx); [useWorkspaceStore.ts](apps/web/src/store/useWorkspaceStore.ts); [ProgramProgressTest.php](apps/api/tests/Feature/ProgramProgressTest.php).

**Status:** **TERHUBUNG**

<a id="s1-6-materi-progress"></a>
### 1.6 Materi, progress, dan penyelesaian program

**Precondition:** Student memiliki access aktif; program berisi komponen material yang aktif/tersedia, module dan lesson terpublikasi.

**Langkah Skenario:** Student membuka curriculum/content dari Workspace, membaca materi dan menandai lesson selesai. Server memvalidasi lesson termasuk program yang benar, mencatat aktivitas progress, menghitung persentase, lalu mengevaluasi completion rule. Saat rule terpenuhi, access dapat menjadi `COMPLETED` dan sertifikat dapat terbentuk.

**Percabangan / Edge Case:** Pengulangan request completion idempoten; akses user lain atau lesson dari program lain ditolak. `ProgramProgressTest` membuktikan progress 50%→100%, satu event completion, dan satu sertifikat untuk kasus lesson; assessment juga dicatat setelah submit.

**Dampak Lintas Peran:** Progress menjadi dasar dashboard belajar, kelulusan, penerbitan sertifikat, dan analitik.

**Bukti File / Simbol:** [WorkspaceActivityController.php](apps/api/app/Domain/Workspace/WorkspaceActivityController.php); [EvaluateProgramCompletion.php](apps/api/app/Actions/Access/EvaluateProgramCompletion.php); [CompletionRuleValidator.php](apps/api/app/Support/Components/CompletionRuleValidator.php); [workspace detail](<apps/web/src/app/workspace/accesses/[accessId]/page.tsx>); [ProgramProgressTest.php](apps/api/tests/Feature/ProgramProgressTest.php).

**Status:** **TERHUBUNG**

<a id="s1-7-cbt"></a>
### 1.7 CBT dan proctoring

**Precondition:** Assessment/package terhubung dengan program/access dan jadwal memungkinkan attempt dimulai.

**Langkah Skenario:** Student memulai attempt, mengambil soal, menyimpan jawaban, dan submit. UI mengirim heartbeat setiap 30 detik serta event proctoring pada perubahan visibility/blur/fullscreen/multi-tab. Server menyimpan jawaban, menilai, memfinalisasi attempt/session, dan memasukkan aktivitas assessment ke progress.

**Percabangan / Edge Case:** Refresh/putus koneksi membutuhkan pemulihan jawaban/attempt; ini perlu diuji runtime. UI menginisialisasi timer `120 * 60` (mock 2 jam), tidak membaca durasi server sebagai timer yang authoritative. Ketika waktu habis, `window.confirm` tetap dapat menghalangi auto-submit; heartbeat error ditelan. Otorisasi assessment memeriksa jadwal, tetapi batas attempt berbasis `ends_at` tidak ditemukan pada authorizer yang ditelusuri.

**Dampak Lintas Peran:** Skor server memengaruhi completion/sertifikat; proctor event dan incident memengaruhi tindak lanjut admin.

**Bukti File / Simbol:** [exam session page](<apps/web/src/app/exams/session/[attemptId]/page.tsx>); [ExamController.php](apps/api/app/Domain/CBT/ExamController.php); [ProctorController.php](apps/api/app/Domain/CBT/ProctorController.php); [AssessmentAccessAuthorizer.php](apps/api/app/Support/Access/AssessmentAccessAuthorizer.php); [ProgramProgressTest.php](apps/api/tests/Feature/ProgramProgressTest.php).

**Status:** **PARSIAL**

<a id="s1-8-jadwal"></a>
### 1.8 Jadwal, check-in, reschedule, dan feedback

**Precondition:** Student punya access dengan sesi; bila penetapan mentor `STUDENT`/`HYBRID`, tersedia assignment dan kapasitas.

**Langkah Skenario:** Student memilih mentor untuk sesi yang mendukung pemilihan, lalu melakukan check-in, mengajukan reschedule, dan setelah sesi memberi feedback. Backend menyimpan attendance/reschedule/feedback. Namun reservasi dalam program memakai `ProgramSession`, sementara fitur check-in/reschedule/feedback memakai `ScheduledClassSession`.

**Percabangan / Edge Case:** API endpoint untuk check-in/reschedule/feedback ada dan client memiliki wrapper, tetapi pencarian Workspace student tidak menemukan UI pemanggil untuk fitur `ScheduledClassSession`; UI terkait yang ditemukan berada pada area admin/monitor. Jangan menganggap reservasi program otomatis menghasilkan `ScheduledClassSession`. Sinkronisasi dua subsistem jadwal adalah **[BELUM TERVERIFIKASI / GAP]**.

**Dampak Lintas Peran:** Absensi dan feedback menentukan rekam sesi/honor; ketidakselarasan dua jenis session dapat membuat student tidak dapat menyelesaikan aksi yang disebut di Workspace.

**Bukti File / Simbol:** [WorkspaceMentorReservationController.php](apps/api/app/Domain/Workspace/WorkspaceMentorReservationController.php); [ReserveSessionMentor.php](apps/api/app/Actions/Programs/ReserveSessionMentor.php); [ScheduleComponentController.php](apps/api/app/Domain/Learning/ScheduleComponentController.php) (`checkIn`, `reschedule`, `submitFeedback`); [api.php](apps/api/routes/api.php); [api.ts](apps/web/src/lib/api.ts); [workspace detail](<apps/web/src/app/workspace/accesses/[accessId]/page.tsx>); [MonitorScheduleEvaluations view](apps/web/src/components/admin/views/MonitorScheduleEvaluations/view.tsx).

**Status:** **PARSIAL**

<a id="s1-9-store-wallet"></a>
### 1.9 Store, poin, wallet, dan PIN

**Precondition:** Student login, produk tersedia, dan saldo poin/tunai mencukupi. PIN wallet 6 digit telah disetel bila transaksi memerlukannya.

**Langkah Skenario:** Student memilih produk dan metode `cash`, `points`, atau `mixed`, membuat order, lalu memantau status pesanan. Wallet menyediakan pembayaran order/withdrawal; operasi sensitif melewati validasi PIN. Poin didapat/dipakai melalui API points dan wallet.

**Percabangan / Edge Case:** UI detail produk menawarkan pilihan `cash`/`points`, sedangkan backend mengenal `mixed`. Pada pembatalan order admin, poin dikembalikan berdasarkan `total_points` tanpa pemeriksaan metode pembayaran; ini berisiko memberi poin kembali pada order yang tidak mengurangi poin. `WalletConcurrencyTest` tersedia, tetapi tidak membuktikan seluruh alur UI/payment.

**Dampak Lintas Peran:** Kesalahan saldo memengaruhi student, ledger keuangan admin, dan stok/order pemenuhan store.

**Bukti File / Simbol:** [StoreController.php](apps/api/app/Domain/Store/StoreController.php) (`createOrder`); [StoreAdminController.php](apps/api/app/Domain/Store/StoreAdminController.php) (`orderUpdateStatus`); [api.ts](apps/web/src/lib/api.ts); [store detail page](<apps/web/src/app/store/[slug]/page.tsx>); [WalletController.php](apps/api/app/Domain/Finance/WalletController.php); [WalletConcurrencyTest.php](apps/api/tests/Feature/WalletConcurrencyTest.php).

**Status:** **PARSIAL**

<a id="s1-10-sertifikat"></a>
### 1.10 Sertifikat dan verifikasi publik

**Precondition:** Student menyelesaikan rule program atau memenuhi syarat template sertifikat.

**Langkah Skenario:** Student melihat atau mengklaim sertifikat dari Workspace. Endpoint publik memverifikasi nomor serial dan menyatakan valid/pending/revoked. Admin dapat menyetujui, mencabut, atau memulihkan sertifikat.

**Percabangan / Edge Case:** Template dapat mensyaratkan CBT score, attendance, dan manual approval. Jalur completion otomatis `EvaluateProgramCompletion` membuat sertifikat tanpa menetapkan template/approval secara eksplisit; migration memberi default `approved`. Sebaliknya, `CertificateController::showOrClaim` menghitung eligibility dan dapat membuat status `pending`. Kombinasi auto-completion + template manual approval belum terbukti konsisten.

**Dampak Lintas Peran:** Student dapat melihat sertifikat yang belum memenuhi kebijakan template; verifikasi publik akan menyebarkan status tersebut ke pihak eksternal.

**Bukti File / Simbol:** [EvaluateProgramCompletion.php](apps/api/app/Actions/Access/EvaluateProgramCompletion.php); [CertificateController.php](apps/api/app/Domain/Certificate/CertificateController.php); [AdminCertificateController.php](apps/api/app/Domain/Certificate/AdminCertificateController.php); [CertificateAndEnrollmentLifecycleTest.php](apps/api/tests/Feature/CertificateAndEnrollmentLifecycleTest.php); [ProgramProgressTest.php](apps/api/tests/Feature/ProgramProgressTest.php); migrations sertifikat di `apps/api/database/migrations/`.

**Status:** **PARSIAL**

---

<a id="bagian-2"></a>
## Bagian 2: Skenario Mentor

<a id="s2-1-rekrutmen"></a>
### 2.1 Rekrutmen mentor dan perubahan status

**Precondition:** Calon mentor membuka halaman pendaftaran dan mengirim data profil/spesialisasi.

**Langkah Skenario:** Form `become-mentor` mengirim aplikasi ke `POST mentor-applications`. Admin meninjau daftar/detail dan mengubah status. Perubahan role/status akun setelah keputusan admin menentukan apakah calon tampil sebagai mentor aktif.

**Percabangan / Edge Case:** Route aplikasi dan admin status ditemukan, tetapi transisi status aplikasi → role user yang aktif secara otomatis tidak dianggap terbukti hanya dari adanya endpoint; verifikasi perilaku dan notifikasi perlu test.

**Dampak Lintas Peran:** Mentor yang disetujui dapat menjadi kandidat assignment; status yang salah membuat kapasitas pengajaran tidak akurat.

**Bukti File / Simbol:** [become-mentor/page.tsx](apps/web/src/app/become-mentor/page.tsx); [api.php](apps/api/routes/api.php) (`mentor-applications`); [MentorApplicationController.php](apps/api/app/Domain/Learning/MentorApplicationController.php); [MentorController.php](apps/api/app/Domain/Learning/MentorController.php).

**Status:** **PARSIAL**

<a id="s2-2-assignment-reservasi"></a>
### 2.2 Assignment admin, reservasi siswa, dan kapasitas

**Precondition:** Mentor aktif tersedia; program/batch/sesi sudah dibuat. Sesi dapat memakai penetapan oleh admin atau pilihan student (`STUDENT`/`HYBRID`).

**Langkah Skenario:** Admin menetapkan mentor ke sesi melalui assignment. Student pada Workspace dapat memilih mentor untuk sesi yang mengizinkan pilihan. Backend memeriksa assignment/capacity dan mengubah `reserved_count`; ketika assignment diakhiri, reservasi aktif dilepas dan hitungan diperbarui.

**Percabangan / Edge Case:** Slot penuh, assignment berakhir, atau permintaan ganda harus konsisten. Penghapusan assignment aktif memiliki jalur pelepasan reservasi yang spesifik; race antara dua reservasi harus diuji pada beban bersamaan.

**Dampak Lintas Peran:** Reservasi student memblokir kapasitas mentor dan menjadi input jadwal serta honor.

**Bukti File / Simbol:** [ProgramDeliveryDialog.tsx](apps/web/src/components/admin/views/Programs/ProgramDeliveryDialog.tsx); [workspace detail](<apps/web/src/app/workspace/accesses/[accessId]/page.tsx>); [ProgramSessionController.php](apps/api/app/Domain/Admin/ProgramSessionController.php); [SessionMentorAssignmentController.php](apps/api/app/Domain/Admin/SessionMentorAssignmentController.php); [ReserveSessionMentor.php](apps/api/app/Actions/Programs/ReserveSessionMentor.php); [AssignSessionMentor.php](apps/api/app/Actions/Programs/AssignSessionMentor.php); [SessionMentorAssignment.php](apps/api/app/Models/SessionMentorAssignment.php).

**Status:** **TERHUBUNG**, dengan validasi race/load **[BELUM TERVERIFIKASI / GAP]**.

<a id="s2-3-sesi-attendance"></a>
### 2.3 Sesi berjalan, attendance, dan log

**Precondition:** Sesi mentor terjadwal dan ada siswa/assignment yang sesuai.

**Langkah Skenario:** Mentor membuka jadwal, memulai/mencatat pelaksanaan, melakukan attendance, lalu menyelesaikan sesi. Backend mencatat durasi dan siswa pada attendance/session log; monitor admin dapat melihat sesi dan evaluasi.

**Percabangan / Edge Case:** Alur memakai `ScheduledClassSession`/attendance sementara reservasi program memakai `ProgramSession`; relasi dan sinkronisasi keduanya tidak ditemukan sebagai satu jalur end-to-end yang menyeluruh. API check-in siswa tersedia, tetapi UI student yang memanggilnya belum ditemukan.

**Dampak Lintas Peran:** Log attendance adalah dasar rekap sesi, payslip, dan penghitungan honor.

**Bukti File / Simbol:** [SessionAttendanceController.php](apps/api/app/Domain/Learning/SessionAttendanceController.php); [ScheduleComponentController.php](apps/api/app/Domain/Learning/ScheduleComponentController.php); [ScheduledClassSession.php](apps/api/app/Models/ScheduledClassSession.php); [SessionAttendanceRecord.php](apps/api/app/Models/SessionAttendanceRecord.php); [MentorWorkspaceView.tsx](apps/web/src/components/workspace/MentorWorkspaceView.tsx); [MonitorScheduleEvaluations view](apps/web/src/components/admin/views/MonitorScheduleEvaluations/view.tsx).

**Status:** **PARSIAL**

<a id="s2-4-honor-withdrawal"></a>
### 2.4 Honor, saldo tertahan, payslip, dan withdrawal

**Precondition:** Sesi selesai dan memiliki log attendance yang dapat dihitung sebagai honor; mentor memiliki wallet serta rekening penarikan yang valid.

**Langkah Skenario:** Sistem menampilkan saldo tersedia dan `pending_balance`; mentor melihat payslip digital dari log sesi. Mentor menambahkan/memilih rekening dan mengajukan withdrawal. Admin melihat permintaan lalu menyetujui atau menolak; hold dapat diterapkan/dilepas melalui jalur finance.

**Percabangan / Edge Case:** Status pending, approved, rejected, atau hold memengaruhi saldo yang bisa ditarik. Lepas assignment ketika reservasi aktif harus melepas kapasitas; interaksi pelepasan assignment dengan honor sesi yang sudah berjalan perlu diverifikasi. Tidak ditemukan bukti satu test yang menguji seluruh lifecycle withdrawal+payslip+hold.

**Dampak Lintas Peran:** Salah transisi dapat menyebabkan mentor menarik dana belum jatuh tempo atau kehilangan honor yang sudah diperoleh; admin finance menanggung rekonsiliasi.

**Bukti File / Simbol:** [WalletController.php](apps/api/app/Domain/Finance/WalletController.php); [WalletHoldController.php](apps/api/app/Domain/Finance/WalletHoldController.php); [api.php](apps/api/routes/api.php) (`withdraw`, `payslips`, admin approve/reject); [MentorWorkspaceView.tsx](apps/web/src/components/workspace/MentorWorkspaceView.tsx); [Wallet.php](apps/api/app/Models/Wallet.php); [WalletConcurrencyTest.php](apps/api/tests/Feature/WalletConcurrencyTest.php).

**Status:** **PARSIAL**

---

<a id="bagian-3"></a>
## Bagian 3: Skenario Admin

<a id="s3-1-dashboard-menu"></a>
### 3.1 Dashboard, MenuManagement, ViewMap, dan permission

**Precondition:** Admin login dan memperoleh menu/permission dari backend.

**Langkah Skenario:** Dashboard meminta statistik berdasarkan izin. MenuManagement mengelola menu database; `AdminSidebar` menampilkan menu, `useAdminStore` menyimpan active view, dan `AdminLayout::ViewMap` memilih komponen. Backend memproteksi API dengan role/permission middleware.

**Percabangan / Edge Case:** Seeder berisi URI menu yang tidak tercakup oleh semua key `ViewMap`/`ViewPermissions`; key tidak dikenal dapat jatuh ke `PlaceholderView`. `AdminViewKey`, daftar permission frontend, menu seeder, dan permission backend belum terbukti sinkron. Perlu cek menu yang tampil tidak sama dengan otorisasi API.

**Dampak Lintas Peran:** Admin bisa melihat link yang hanya membuka placeholder atau tidak punya permission API; fitur operasional tersembunyi dapat disangka tersedia.

**Bukti File / Simbol:** [AdminLayout.tsx](apps/web/src/components/admin/layout/AdminLayout.tsx) (`ViewMap`, `ViewPermissions`, `PlaceholderView`); [useAdminStore.ts](apps/web/src/store/useAdminStore.ts) (`AdminViewKey`); [AdminSidebar.tsx](apps/web/src/components/admin/layout/AdminSidebar.tsx); [MenuSeeder.php](apps/api/database/seeders/MenuSeeder.php); [MenuController.php](apps/api/app/Domain/Admin/MenuController.php); [CheckPermission.php](apps/api/app/Http/Middleware/CheckPermission.php).

**Status:** **PARSIAL**

<a id="s3-2-user-role-branch"></a>
### 3.2 User, Role, Branch, dan Consolidation

**Precondition:** Admin punya permission global atau terbatas cabang.

**Langkah Skenario:** Admin mencari/mengelola user, menetapkan role, mengelola izin melalui RoleController, memilih branch, dan membuka consolidation untuk rekap lintas cabang.

**Percabangan / Edge Case:** Backend `UserController` membatasi akses silang cabang. Ditemukan route `GET branches` dan daftar branch untuk pilihan, tetapi CRUD Branch terpisah tidak ditemukan pada route yang ditelusuri; perubahan branch organisasi adalah **[BELUM TERVERIFIKASI / GAP]**. Role assignment harus mematuhi izin server, bukan sekadar selector UI.

**Dampak Lintas Peran:** Kesalahan role/branch dapat memberi akses admin berlebih atau memutus akses user; consolidation dapat menjadi tidak lengkap bila cakupan cabang salah.

**Bukti File / Simbol:** [api.php](apps/api/routes/api.php) (`admin/users`, `admin/roles`, `admin/permissions`, `admin/branches`, `admin/ams/consolidation`); [UserController.php](apps/api/app/Domain/Admin/UserController.php); [RoleController.php](apps/api/app/Domain/Admin/RoleController.php); [AmsConsolidationController.php](apps/api/app/Domain/Admin/AmsConsolidationController.php); [MenuSeeder.php](apps/api/database/seeders/MenuSeeder.php).

**Status:** **PARSIAL**

<a id="s3-3-program-wizard"></a>
### 3.3 Program Wizard dan transisi publikasi

**Precondition:** Admin memiliki izin program dan membuat program baru berstatus `DRAFT`.

**Langkah Skenario:** Admin mengisi wizard dalam urutan UI: Basics → Components → Collection/Relations → Batch → Tags → Review. Delivery/sesi mentor dikelola melalui `ProgramDeliveryDialog` terpisah. Admin meninjau rule dan komponen, lalu publish; server memvalidasi completion rule dan status komponen. Program dapat di-unpublish/archive/restore dengan reason/audit.

**Percabangan / Edge Case:** Simpan wizard memanggil beberapa API terpisah, bukan satu transaksi menyeluruh; kegagalan di tengah dapat meninggalkan state parsial. Kesalahan validasi menahan publish. Batch harus tetap milik program/collection yang tepat. Restore perlu reason/audit sesuai jalur transition yang dipakai.

**Dampak Lintas Peran:** Hanya komposisi terpublikasi yang dapat dibeli/dimasuki; perubahan batch dan delivery berdampak pada student/mentor aktif.

**Bukti File / Simbol:** [Programs view](apps/web/src/components/admin/views/Programs/view.tsx); [Programs form](apps/web/src/components/admin/views/Programs/form.tsx); [ProgramComponentsStep.tsx](apps/web/src/components/admin/views/Programs/ProgramComponentsStep.tsx); [ProgramDeliveryDialog.tsx](apps/web/src/components/admin/views/Programs/ProgramDeliveryDialog.tsx); [ProgramController.php](apps/api/app/Domain/Admin/ProgramController.php); [TransitionProgram.php](apps/api/app/Actions/Programs/TransitionProgram.php); [CompletionRuleValidator.php](apps/api/app/Support/Components/CompletionRuleValidator.php); [ProgramCompositionTest.php](apps/api/tests/Feature/ProgramCompositionTest.php); [AdminProgramManagementTest.php](apps/api/tests/Feature/AdminProgramManagementTest.php).

**Status:** **TERHUBUNG**, dengan atomicity penyimpanan wizard **PARSIAL**.

<a id="s3-4-konten-media"></a>
### 3.4 Konten, curriculum, dan media

**Precondition:** Program ada; admin berizin mengelola konten dan upload media.

**Langkah Skenario:** Admin mengelola module/lesson curriculum dan generic component content secara kontekstual dari program. Media diunggah ke media library atau program; workspace menyajikan konten terpublikasi melalui renderer sesuai handler seperti VIDEO, FORM, FILE_DOWNLOAD, atau EMBEDDED_PAGE.

**Percabangan / Edge Case:** Handler yang tidak tersedia harus ditampilkan sebagai unavailable. Sebagian error upload/penyimpanan pada UI ditangkap dan dicatat ke console lalu proses komposisi dapat berlanjut; sukses parsial perlu dibedakan dari konten yang benar-benar tersimpan. Iframe dibatasi konfigurasi host dan sandbox.

**Dampak Lintas Peran:** Admin dapat mengira materi sudah tersimpan, sementara student mendapat konten kosong/versi lama. Media yang tidak terkait aman dari penghapusan bila scope binding berjalan.

**Bukti File / Simbol:** [ProgramContent view](apps/web/src/components/admin/views/ProgramContent/view.tsx); [GenericContentEditor.tsx](apps/web/src/components/admin/views/ProgramContent/GenericContentEditor.tsx); [MaterialEditor.tsx](apps/web/src/components/admin/views/ProgramContent/MaterialEditor.tsx); [ContentForm.tsx](apps/web/src/components/admin/views/ProgramContent/ContentForm.tsx); [CurriculumController.php](apps/api/app/Domain/Learning/CurriculumController.php); [MediaAssetController.php](apps/api/app/Domain/Admin/MediaAssetController.php); [WorkspaceComponentContentController.php](apps/api/app/Domain/Workspace/WorkspaceComponentContentController.php); [ComponentContentRenderer.tsx](apps/web/src/components/workspace/ComponentContentRenderer.tsx); [ProgramComponentContentTest.php](apps/api/tests/Feature/ProgramComponentContentTest.php).

**Status:** **PARSIAL**

<a id="s3-5-cbt-admin"></a>
### 3.5 CBT admin sampai analisis item

**Precondition:** Admin/author memiliki izin CBT dan context/program/package tersedia.

**Langkah Skenario:** Admin memilih context, membuat question bank dan soal, meninjau lalu approve/reject, menyusun blueprint/package, menjadwalkan session/roster/token/check-in, memonitor proctor incident/action, lalu mengunduh laporan/item analysis.

**Percabangan / Edge Case:** Backend `QuestionType` canonical berisi `single_choice`, `multiple_choice`, `true_false`, `matching`, `short_answer`; form `AssessmentQuestions` mengirim enum berbeda (`single`, `scale`, `multi`, `essay`). Migrasi menormalisasi data lama, tetapi tidak menyelaraskan nilai yang dikirim UI saat ini. Persistensi form harus diuji, sebab enum cast dapat menolak nilai yang tak dikenal. Route administratif dan beberapa tampilan tersedia, tetapi keseluruhan alur approval→roster→live proctor→export belum dibuktikan satu test E2E.

**Dampak Lintas Peran:** Soal gagal disimpan atau salah klasifikasi dapat membatalkan assessment; hasil memengaruhi progress/kelulusan dan keputusan sertifikat.

**Bukti File / Simbol:** [AssessmentQuestions view](apps/web/src/components/admin/views/AssessmentQuestions/view.tsx); [QuestionType.php](apps/api/app/Enums/QuestionType.php); [Question.php](apps/api/app/Models/Question.php); [api.php](apps/api/routes/api.php) (assessment contexts, questions, blueprint, sessions, reports); [ExamController.php](apps/api/app/Domain/CBT/ExamController.php); [ProctorController.php](apps/api/app/Domain/CBT/ProctorController.php); [AssessmentReportController.php](apps/api/app/Domain/CBT/AssessmentReportController.php); migration `2026_09_21_000001_standardize_question_types.php`.

**Status:** **PARSIAL**

<a id="s3-6-finance"></a>
### 3.6 Finance: transaksi, invoice, wallet hold, order, dan laporan

**Precondition:** Admin finance memiliki izin dan ada order, transaksi, wallet, invoice, atau withdrawal.

**Langkah Skenario:** Admin memeriksa daftar transaksi/order, menyetujui atau menolak tindakan yang memang disediakan, melihat invoice, menahan/melepas saldo, melakukan konfirmasi manual order jika diizinkan, serta mengunduh laporan.

**Percabangan / Edge Case:** Tidak semua menu finansial berarti seluruh tindakan tersedia. Endpoint admin order dan transaksi memiliki middleware/permission terpisah. Hold dapat mengubah saldo yang dapat ditarik; settlement dan rekonsiliasi harus cocok dengan webhook. Tindakan `DatabaseManager` yang diberi label finance bukan operasi finance ledger.

**Dampak Lintas Peran:** Keputusan manual mengubah entitlement student dan saldo mentor; laporan harus mencerminkan state ledger, bukan state UI.

**Bukti File / Simbol:** [api.php](apps/api/routes/api.php) (prefix finance/orders, finance, withdrawals, holds, reports); [OrderController.php](apps/api/app/Domain/Sales/OrderController.php); [WalletController.php](apps/api/app/Domain/Finance/WalletController.php); [WalletHoldController.php](apps/api/app/Domain/Finance/WalletHoldController.php); [ReportController.php](apps/api/app/Domain/Finance/ReportController.php); [FinanceOrderAndStoreAdminTest.php](apps/api/tests/Feature/FinanceOrderAndStoreAdminTest.php).

**Status:** **PARSIAL** — rute dan otorisasi ada; rekonsiliasi provider/live finance belum diverifikasi runtime.

<a id="s3-7-store"></a>
### 3.7 Store catalog, order, dan shipment

**Precondition:** Admin punya izin store; katalog produk dan stok/shipment siap.

**Langkah Skenario:** Admin mengelola katalog/poin, memproses order, mengubah status, dan menyiapkan shipment. Student melihat status order melalui halaman store.

**Percabangan / Edge Case:** Backend mendukung metode `mixed` selain `cash`/`points` yang ditawarkan UI detail. Pada pembatalan, pengembalian poin menggunakan `total_points` tanpa memeriksa payment method; validasi stok dan refund bersamaan perlu diuji. Bukti shipment harus dibedakan dari sekadar status order.

**Dampak Lintas Peran:** Refund poin atau stok yang salah mengubah saldo/fulfillment student dan laporan admin.

**Bukti File / Simbol:** [StoreAdminController.php](apps/api/app/Domain/Store/StoreAdminController.php); [StoreController.php](apps/api/app/Domain/Store/StoreController.php); [store detail page](<apps/web/src/app/store/[slug]/page.tsx>); [api.php](apps/api/routes/api.php) (admin/store and store/orders); [FinanceOrderAndStoreAdminTest.php](apps/api/tests/Feature/FinanceOrderAndStoreAdminTest.php).

**Status:** **PARSIAL**

<a id="s3-8-certificate-admin"></a>
### 3.8 Sertifikat: template, issue, approval, revoke, restore

**Precondition:** Admin memiliki izin certificate; program/template dan akses peserta tersedia.

**Langkah Skenario:** Admin membuat template dengan serial prefix, signer, batas skor/attendance, dan opsi manual approval. Student mengklaim sertifikat; admin memproses queue pending, approve/revoke/restore; publik memeriksa status serial.

**Percabangan / Edge Case:** Jalur claim berbasis template dan jalur auto-issue saat completion berpotensi berbeda status/kriteria. Test lifecycle membuktikan pending→approved→valid→revoked→restored pada claim manual; test itu tidak membuktikan auto-issued completion menghormati template manual approval.

**Dampak Lintas Peran:** Kesalahan status membuat kredensial publik tidak valid atau membocorkan klaim kelulusan sebelum approval.

**Issue manual:** Admin juga memiliki endpoint `POST admin/certificates/issue-manual` melalui `AdminCertificateController::issueManual`; jalur ini harus dibedakan dari klaim student dan auto-issue saat completion.

**Bukti File / Simbol:** [CertificateController.php](apps/api/app/Domain/Certificate/CertificateController.php); [AdminCertificateController.php](apps/api/app/Domain/Certificate/AdminCertificateController.php) (`issueManual`); [EvaluateProgramCompletion.php](apps/api/app/Actions/Access/EvaluateProgramCompletion.php); [CertificateAndEnrollmentLifecycleTest.php](apps/api/tests/Feature/CertificateAndEnrollmentLifecycleTest.php); [ProgramProgressTest.php](apps/api/tests/Feature/ProgramProgressTest.php); [api.php](apps/api/routes/api.php) (certificate routes).

**Status:** **PARSIAL**

<a id="s3-9-cms-system"></a>
### 3.9 CMS, palette/theme, Monitor, dan DatabaseManager

**Precondition:** Admin memiliki permission CMS/global settings atau akses finance sesuai route.

**Langkah Skenario:** Admin mengubah konten CMS dan publikasi, memilih palette/theme, melihat monitor/audit, lalu bila diperlukan membuka DatabaseManager untuk metrics/maintenance.

**Percabangan / Edge Case:** CMS dan theme memiliki route/middleware. `MenuSeeder` mengiklankan beberapa menu yang jatuh ke `PlaceholderView`. API client DatabaseManager meminta `/admin/database/...`, sedangkan `route:list` menemukan path terdaftar melalui grup finance sebagai `api/v1/finance/../admin/database/...`; contract path tidak cocok dan permission group-nya finance, bukan izin spesifik database. Selain itu, `reindex_transactions`, `vacuum_analyze`, dan `backup_snapshot` mengembalikan/log hasil tanpa menjalankan operasi DB yang diklaim; hanya `Cache::flush` yang benar-benar memanggil operasi yang tampak. Allowlist action ada, tetapi guard blast-radius/konfirmasi operasi belum terbukti.

**Dampak Lintas Peran:** Menu sistem yang tampak aktif dapat gagal saat dibuka; operator dapat mengira snapshot/maintenance database berhasil padahal hanya menerima respons sintetis.

**Bukti File / Simbol:** [api.php](apps/api/routes/api.php) (CMS/theme/finance/database routes); [DatabaseManagerController.php](apps/api/app/Domain/System/DatabaseManagerController.php); [api.ts](apps/web/src/lib/api.ts) (database manager client); [AdminLayout.tsx](apps/web/src/components/admin/layout/AdminLayout.tsx); [MenuSeeder.php](apps/api/database/seeders/MenuSeeder.php); [ColorPaletteController.php](apps/api/app/Domain/System/ColorPaletteController.php).

**Status:** **PARSIAL**

---

<a id="bagian-4"></a>
## Bagian 4: Analisis Keterkaitan, Inkonsistensi, & Gap

Baseline yang dibandingkan adalah [roni-005-flow.md](roni-005-flow.md). Temuan di bawah mengutamakan bukti implementasi dan test; narasi baseline tidak diperlakukan sebagai bukti runtime.

<a id="s4-baseline"></a>
### Perbandingan ringkas dengan baseline

| Klaim/arah di `roni-005-flow.md` | Hasil cek terhadap kode aktual |
|---|---|
| Detail batch meneruskan pilihan hingga checkout masih perlu dipastikan. | Kekhawatiran baseline terkonfirmasi: detail membuat query `batch_id`, checkout tidak mengirimnya ke `CreateOrder`. |
| Expiry CBT dapat terhambat `window.confirm` dan timer masih mock 2 jam. | Terkonfirmasi pada UI sesi CBT; skor/finalisasi tetap dihitung server, tetapi timer client belum membuktikan expiry server. |
| Forgot-password tertaut namun page tidak tampak. | Tautan ditemukan di login; route halaman/endpoint reset tidak ditemukan pada cakupan yang ditelusuri. |
| Redeem voucher/enrollment code idempoten. | Backend dan Workspace memiliki kontrak idempotensi, tetapi `EnrollmentCodeModal` memakai UUID baru per klik; klaim berlaku parsial lintas entry point. |
| Student dapat check-in/reschedule/feedback dan program memiliki sesi mentor. | Route/client dan dua model sesi ditemukan, tetapi satu UI Workspace student yang menyatukan reservasi program dengan ScheduledClassSession belum ditemukan. |
| Progress dan sertifikat mengikuti completion. | Progress lesson terhubung dan teruji; auto-issue sertifikat belum terbukti menerapkan kebijakan template/manual approval yang diuji pada jalur claim. |
| Flow admin menyebut banyak menu/modul operasional. | Sebagian view/API berjalan; beberapa URI seeder hanya mencapai `PlaceholderView`, sehingga deskripsi flow baseline tidak boleh dianggap sebagai fitur aktif. |

<a id="s4-1-terhubung-penuh"></a>
### 4.1 Terhubung Penuh

- **ProgramAccess → Workspace → progress lesson:** API, UI, model/event ledger, dan test membuktikan lesson selesai idempoten, progress bertambah, access selesai, dan satu sertifikat tercatat. Dampak: jalur pembelajaran inti punya kontrak server yang jelas. **Prioritas: P2** (pertahankan test dan tambah uji UI bila kelak tersedia). Bukti: [ProgramProgressTest.php](apps/api/tests/Feature/ProgramProgressTest.php), [WorkspaceActivityController.php](apps/api/app/Domain/Workspace/WorkspaceActivityController.php), [workspace detail](<apps/web/src/app/workspace/accesses/[accessId]/page.tsx>).
- **Lifecycle manual certificate claim/approval/public verification:** test mencakup queue pending, approve, verify valid, revoke, dan restore. Dampak: jalur manual dapat ditelusuri. **Prioritas: P2** untuk menyatukan dengan auto-issue, bukan mengganti jalur yang telah dites. Bukti: [CertificateAndEnrollmentLifecycleTest.php](apps/api/tests/Feature/CertificateAndEnrollmentLifecycleTest.php).
- **Program wizard—validasi completion sebelum publish:** transisi server dan test menolak completion requirement malformed atau komponen yang tidak aktif/tersedia. Dampak: mencegah program terpublikasi dengan rule completion yang tidak dapat dipenuhi. **Prioritas: P2**. Bukti: [TransitionProgram.php](apps/api/app/Actions/Programs/TransitionProgram.php), [ProgramCompositionTest.php](apps/api/tests/Feature/ProgramCompositionTest.php).
- **Mentor reservation—jalur kapasitas inti:** endpoint student dan assignment admin tersambung, dengan action pelepasan `reserved_count` ketika assignment berakhir. Dampak: mekanisme kapasitas dasar tersedia, tetapi race dan koneksi ke attendance tetap risiko terpisah. **Prioritas: P2**. Bukti: [ReserveSessionMentor.php](apps/api/app/Actions/Programs/ReserveSessionMentor.php), [AssignSessionMentor.php](apps/api/app/Actions/Programs/AssignSessionMentor.php).

<a id="s4-2-parsial"></a>
### 4.2 Terhubung Parsial / Berisiko

1. **P1 — Batch hilang antara detail dan checkout.** `roni-005-flow.md` sudah mencatat batch harus diteruskan; bukti aktual memperlihatkan detail menaruh `batch_id` di query, tetapi [checkout/page.tsx](apps/web/src/app/checkout/page.tsx) membuat order tanpa field itu. Backend [OrderStoreRequest.php](apps/api/app/Http/Requests/Sales/OrderStoreRequest.php) dan [CreateOrder.php](apps/api/app/Actions/Orders/CreateOrder.php) mendukung batch, sehingga UI aktif tidak mengirim kontrak yang tersedia. **Dampak:** transaksi dapat masuk tanpa cohort, harga batch, atau sesi yang dipilih. **Perbaikan terkecil:** parse dan kirim batch dari query checkout; tes payload sampai order item.
2. **P1 — Timer CBT lokal dapat menghalangi submit.** Baseline menyebut timer 2 jam dan konfirmasi. Kode masih mengatur `120 * 60`, heartbeat error ditelan, dan handler submit memanggil `window.confirm` bahkan saat waktu habis pada [exam session page](<apps/web/src/app/exams/session/[attemptId]/page.tsx>). **Dampak:** attempt dapat tetap berjalan/tidak tersubmit saat waktu habis dan bukti proctoring hilang tanpa peringatan. **Perbaikan terkecil:** gunakan deadline/durasi authoritative server, force-submit tanpa confirm pada expiry, tampilkan/rekam kegagalan heartbeat.
3. **P1 — Auto-issue sertifikat melewati kebijakan template yang diuji pada jalur claim.** Completion membuat `ProgramCertificate` tanpa menetapkan template/approval; default migration `approved`, sementara template dapat meminta manual approval. [ProgramProgressTest.php](apps/api/tests/Feature/ProgramProgressTest.php) dan [CertificateAndEnrollmentLifecycleTest.php](apps/api/tests/Feature/CertificateAndEnrollmentLifecycleTest.php) menguji dua jalur terpisah. **Dampak:** sertifikat dapat valid sebelum batas CBT/attendance/approval template diterapkan. **Perbaikan terkecil:** gunakan satu evaluator/template policy untuk claim dan auto-issue, lalu test kombinasi auto-completion + manual approval.
4. **P1 — Route dan aksi DatabaseManager memberi kesan operasi yang tidak terjadi.** Client memanggil `/admin/database/...`; route terdaftar relatif pada grup finance dan teramati dengan `../admin/database`. Aksi reindex/vacuum/backup menghasilkan pesan/log tanpa menjalankan pekerjaan yang dinamai. **Dampak:** request dapat 404/ditolak; operator dapat mengira backup sudah ada saat tidak ada snapshot. **Perbaikan terkecil:** selaraskan route dan permission eksplisit; nonaktifkan/labelkan aksi dummy sampai implementasi nyata dan audit/blast-radius guard tersedia.
5. **P1 — Form question mengirim enum yang tidak canonical.** UI menggunakan `single`, `scale`, `multi`, `essay`; backend `QuestionType` menerima `single_choice`, `multiple_choice`, `true_false`, `matching`, `short_answer`. Migrasi data lama tidak mengubah request aktif. **Dampak:** create/update soal dapat gagal saat enum cast atau data tidak cocok dengan evaluator. **Perbaikan terkecil:** map opsi UI ke enum server dan tambahkan feature test create/update per jenis.
6. **P2 — Jadwal siswa memiliki dua model alur tanpa sambungan UI terverifikasi.** Reservasi mentor memakai `ProgramSession`; check-in/reschedule/feedback memakai `ScheduledClassSession`. Client wrapper dan API tersedia, tetapi pemanggil UI Workspace siswa tidak ditemukan. **Dampak:** siswa melihat janji tetapi tidak punya aksi check-in/reschedule/feedback yang disebut dalam baseline. **Perbaikan terkecil:** tetapkan satu sumber jadwal atau buat adapter eksplisit dan uji perjalanan reservasi→attendance.
7. **P2 — Idempotensi kode tidak seragam.** Workspace mempertahankan key per jenis+kode; `EnrollmentCodeModal` membuat UUID baru setiap klik. **Dampak:** jika redeem berhasil di server namun respons hilang, retry modal bukan replay dengan key yang sama. **Perbaikan terkecil:** simpan key selama kode yang sama sedang dicoba dan hapus hanya setelah hasil sukses final.
8. **P2 — Store dapat mengembalikan poin tanpa memastikan poin pernah dipakai.** UI menawarkan `cash`/`points`; API menerima `mixed`; admin cancellation mengembalikan berdasarkan `total_points`. **Dampak:** order tunai yang memiliki metadata point dapat menambah saldo saat dibatalkan. **Perbaikan terkecil:** refund berdasarkan ledger debit aktual/payment method yang tersimpan dan uji cash/points/mixed.
9. **P2 — Simpan komposisi program/konten tidak atomic dan beberapa error upload ditelan.** Wizard melakukan beberapa API terpisah; editor menangkap error tertentu lalu melanjutkan. **Dampak:** admin dapat melihat penyimpanan sukses padahal hanya sebagian komponen/media tersimpan. **Perbaikan terkecil:** tampilkan hasil parsial secara eksplisit dan jangan menandai sukses untuk bagian yang gagal; gunakan transaksi server bila operasi wajib atomic.
10. **P2 — `ViewMap`/permission/menu tidak satu sumber.** Seeder menawarkan link `admin://view/...`; layout hanya memetakan sebagian key dan fallback menjadi placeholder. Daftar `AdminViewKey` dan izin frontend juga berbeda dari menu/backend. **Dampak:** UI menampilkan fitur yang belum berfungsi atau menyembunyikan fitur yang sebenarnya tersedia. **Perbaikan terkecil:** validasi semua URI seeder terhadap ViewMap/permission dalam test contract.
11. **P2 — Saldo tertahan/payslip/withdrawal belum dibuktikan sebagai lifecycle utuh.** Model wallet dan API/panel tersedia, tetapi test concurrency wallet tidak sama dengan test status withdrawal plus hold plus payslip. **Dampak:** status pending/hold dapat tidak konsisten dengan saldo yang dapat ditarik. **Perbaikan terkecil:** satu feature test dari honor sesi sampai approve/reject/hold dan saldo akhir.

<a id="s4-3-belum-terkait"></a>
### 4.3 Seharusnya Terkait tapi Belum/Tidak Terkait

- **P2 — Lupa password.** Baseline mencatat tautan `/auth/forgot-password`; hasil penelusuran tidak menemukan halaman App Router atau endpoint API reset. **Dampak:** pengguna tidak dapat pulih mandiri dari lupa password. **Tindakan:** implementasikan alur, atau hilangkan tautan sampai tersedia. **Status: [BELUM TERVERIFIKASI / GAP].**
- **P2 — Aksi jadwal sisi student.** Route check-in/reschedule/feedback dan wrapper client ada, tetapi tidak ditemukan UI student Workspace yang menggunakannya. **Dampak:** API tidak cukup untuk menyelesaikan perjalanan pengguna. **Status: [BELUM TERVERIFIKASI / GAP].**
- **P2 — Branch management.** Endpoint daftar branch/pilihan ada; CRUD branch yang terpisah tidak ditemukan pada route API yang ditelusuri. **Dampak:** perubahan struktur organisasi mungkin membutuhkan jalur luar aplikasi. **Status: [BELUM TERVERIFIKASI / GAP].**
- **P2 — Durasi CBT dan `ends_at`.** UI memakai timer statis; authorizer yang ditelusuri memeriksa jadwal assessment namun tidak menunjukkan pembatasan attempt yang sepadan dengan `ends_at`. **Dampak:** aturan waktu yang tampil berbeda dari aturan server. **Status: [BELUM TERVERIFIKASI / GAP]** sampai kontrak durasi backend ditemukan/dibuktikan.
- **P3 — Audit/restore konsistensi lintas semua perubahan.** Program dan sertifikat memiliki reason/audit/restore pada beberapa action; tidak ditemukan bukti bahwa semua aksi monitor, menu, wallet hold, dan DatabaseManager memiliki audit trail dan guard yang sama. **Dampak:** investigasi perubahan operasional tidak seragam. **Status: [BELUM TERVERIFIKASI / GAP].**

<a id="s4-4-orphaned"></a>
### 4.4 Dead Code / Orphaned UI atau Route

- **Menu target orphan menuju placeholder:** [MenuSeeder.php](apps/api/database/seeders/MenuSeeder.php) memasukkan antara lain `landing-layout`, `component-forums`, `component-participants`, `finance-vouchers`, `store-points`, `documentation`, dan `database-backup`. Target yang tidak ada di [AdminLayout.tsx](apps/web/src/components/admin/layout/AdminLayout.tsx) jatuh ke `PlaceholderView`; temuan ini menunjukkan menu orphan, bukan bukti bahwa semua backend fiturnya tidak ada.
- **CurriculumBuilder UI tidak tampak pada menu seeded:** `curriculum-builder` tercantum pada `AdminViewKey` dan `ViewMap`, tetapi test contract menyatakan MenuSeeder tidak memiliki `admin://view/curriculum-builder`; authoring curriculum yang aktif justru memiliki jalur ProgramContent/CurriculumController. Perlakukan sebagai UI orphan sampai ada pemanggil dinamis lain yang terverifikasi. Bukti: [useAdminStore.ts](apps/web/src/store/useAdminStore.ts), [AdminLayout.tsx](apps/web/src/components/admin/layout/AdminLayout.tsx), [program-contract.test.mjs](apps/web/tests/program-contract.test.mjs).
- **DatabaseManager API route orphan dari client path:** frontend memanggil `/admin/database/...`, sedangkan route efektif berada di group finance dengan segmen `../admin/database`. Bukti route list Laravel yang diperiksa menunjukkan bentuk `api/v1/finance/../admin/database/...`; ini perlu dibuktikan ulang setelah normalisasi route diperbaiki, bukan dianggap endpoint reachable dari client.
- **Belum cukup bukti untuk menyebut orphan lain sebagai dead code:** fitur yang hanya memakai dynamic key, menu database, atau feature flag tidak dihapus/diklasifikasikan dead hanya berdasarkan pencarian nama. **[BELUM TERVERIFIKASI / GAP]**.

---

<a id="bagian-5"></a>
## Bagian 5: Checklist Verifikasi End-to-End

Urutan berikut adalah rencana smoke test, bukan pernyataan bahwa test runtime sudah dijalankan. Catat request/response, status database sebelum/sesudah, dan user role; jangan mengandalkan toast UI sebagai bukti state server.

1. **Auth:** buat akun student, login email/password, login Google callback, logout, biarkan idle, uji token 401; pastikan redirect sesuai role. Verifikasi tautan forgot-password tidak mengarah ke halaman mati.
2. **Katalog/batch:** publish program dengan dua batch (`OPEN` dan tertutup), pilih batch `OPEN`, cek harga override, buat order dan pastikan `batch_id` tersimpan pada item.
3. **Akses gratis/kode:** ambil program gratis; redeem voucher/enrollment code; simulasi request sukses tetapi respons terputus lalu retry dengan key yang sama; pastikan hanya satu access.
4. **Pembayaran/webhook:** buat order paid, pending, failed, dan callback/webhook duplikat; pastikan entitlement baru aktif sesudah konfirmasi server dan jumlah order/access tidak ganda.
5. **Workspace:** filter status, arsipkan/restore, suspend/restore dari admin; pastikan archive tidak mengubah `ProgramAccess` dan access nonaktif tidak membuka komponen terbatas.
6. **Materi/progress:** tandai lesson selesai dua kali, coba lesson milik program/user lain, tuntaskan seluruh rule; cocokkan progress ledger, status access, event, dan sertifikat.
7. **CBT:** mulai attempt, refresh browser, putus jaringan saat autosave/heartbeat, kembali online, habiskan waktu; pastikan server membatasi durasi, auto-submit tanpa dialog, skor server final, event proctoring terlihat admin.
8. **Admin program:** simpan wizard dengan satu request gagal, validasi program invalid/valid, publish/unpublish/archive/restore dengan reason; periksa state parsial dan audit trail.
9. **Mentor:** ajukan aplikasi, setujui/tolak admin, assign mentor, reserve sebagai student `STUDENT` dan `HYBRID`, uji kapasitas penuh dan pelepasan assignment aktif; cocokkan `reserved_count`.
10. **Sesi/attendance:** hubungkan sesi program ke jadwal operasional, check-in, reschedule, complete, feedback; pastikan log durasi dan siswa tersedia untuk payslip.
11. **Finance:** lakukan konfirmasi order, invoice, hold/forfeit, withdrawal approve/reject; hitung saldo tersedia/pending sebelum dan sesudah, termasuk retry dan dua request bersamaan.
12. **Store:** transaksi cash, points, mixed; batalkan order; pastikan refund sesuai debit ledger, stok dan shipment tetap konsisten.
13. **CMS/role/menu:** ubah menu/permission, login dengan role berbeda, bandingkan menu yang terlihat dengan keputusan API; pastikan setiap URI seeded memiliki ViewMap atau dinyatakan placeholder.
14. **CBT admin:** buat soal untuk tiap enum canonical, review/approve/reject, blueprint/package, roster/token/check-in, incident/action, export dan item analysis; pastikan request UI dan enum backend identik.
15. **DatabaseManager:** uji route client aktual dan permission; pastikan backup benar-benar menghasilkan artefak yang dapat diverifikasi, reindex/vacuum menjalankan operasi nyata, serta tindakan destructive meminta konfirmasi dan memiliki audit.
16. **Sertifikat:** selesaikan program dengan template manual approval dan template otomatis; verifikasi syarat CBT/attendance, claim, queue pending, approve, public verify, revoke, restore. Cocokkan respons API dengan record `ProgramCertificate`.
17. **Penutupan lintas peran:** setelah keseluruhan jalur, cocokkan satu program dari katalog sampai workspace/CBT/sertifikat, satu sesi mentor sampai payslip, dan satu pembayaran sampai ledger/laporan admin.

### Kriteria lulus minimum

- Tidak ada akses student sebelum sumber pembayaran/hibah server menyatakan valid.
- `batch_id`, total pembayaran, dan entitlement cocok pada order yang sama.
- Retry lesson, redeem, webhook, dan transaksi wallet tidak menggandakan efek.
- Timer/hasil CBT dan status sertifikat ditentukan kebijakan server yang sama.
- Menu yang terlihat punya ViewMap dan permission API yang cocok.
- Setiap aksi finance/database mengubah state nyata, tercatat, dan dapat direkonsiliasi.
- Setiap langkah yang belum memiliki implementasi tetap dicatat **[BELUM TERVERIFIKASI / GAP]**, bukan ditandai lulus.
