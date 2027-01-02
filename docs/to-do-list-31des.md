# Backlog Perbaikan AMS — 31 Desember 2026

> **STATUS: EXPIRED / HISTORIS**
>
> Dokumen ini tidak lagi menjadi backlog operasional aktif. Gunakan
> [to-do-list-1jan.md](./to-do-list-1jan.md) sebagai acuan terkini.

> **Pembaruan status terakhir: 2 Januari 2027.**

Dokumen ini menggantikan backlog perbaikan sebelumnya dan menggabungkan:

- status historis dan area produk dari [Master To-Do List](./to-do-list.md);
- roadmap, arsitektur 4-layer CBT, dan katalog menu dari [PRD AMS Admin Menus](./plans/PRD-ams-admin-menus.md);
- prioritas keamanan, integritas data, kontrak API, dan kesiapan rilis dari backlog sebelumnya;
- rangkuman analisis flow bisnis, gap Admin, dan usulan flow final yang sebelumnya dipisah dalam tiga dokumen;
- hasil verifikasi yang dicatat pada [Frontend Sync Inventory](./frontend-sync-inventory.md) dan [Frontend-to-Laravel Migration Plan](./plans/2026-12-29-frontend-laravel-migration.md).

## Acuan kerja utama

- **Dokumen ini adalah backlog operasional utama** untuk menentukan task aktif, urutan P0/P1/P2, serta status yang sudah atau belum diverifikasi.
- [PRD AMS Admin Menus](./plans/PRD-ams-admin-menus.md) menjadi acuan kebutuhan produk, arsitektur, dan acceptance criteria; PRD bukan bukti bahwa fitur sudah selesai.
- [TODO AMS Admin Menus](./plans/TODO-ams-admin-menus.md) dan checklist historis adalah sumber inventaris/referensi. Jika statusnya berbeda dari backlog ini, gunakan bukti terbaru di kode, test, dan runtime; lalu rekonsiliasi dokumen tersebut tanpa mengubah status deployment yang belum diverifikasi.
- Pekerjaan baru dicatat di backlog ini sebelum menjadi urutan implementasi. Tandai selesai hanya setelah acceptance criteria terkait mempunyai bukti verifikasi.

## Rangkuman eksekusi 2 Januari 2027

Dokumen ini menjadi usulan perubahan satu urutan kerja. Urutan di bawah menggabungkan kebutuhan
`PRD-ams-admin-menus.md`, checklist historis `to-do-list.md`, TODO admin, serta bukti lokal yang
tercatat sampai 2 Januari 2027. Status `lulus lokal` tidak otomatis berarti siap rilis.

### Keputusan yang perlu dikunci sebelum implementasi baru

1. **Canonical role dan entitlement:** `member` adalah role registrasi, sedangkan hak Workspace
   ditentukan oleh `ProgramAccess`; tentukan kapan `student` teknis diperlukan.
2. **Branch authority:** hanya `superadmin`, `super_admin`, dan `direktur` melewati `BranchScope`;
   pengguna cabang dibatasi ke cabangnya, dan pengguna tanpa cabang hanya melihat record tanpa branch.
3. **Lifecycle canonical:** tetapkan state dan pemilik aksi untuk Program, Batch, Session, Access,
   refund, archive/unpublish, serta certificate.
4. **Source of truth jadwal:** pilih satu sumber untuk schedule tool, availability mentor,
   schedule component, booking, sesi, dan room.
5. **Certificate blocking:** tetapkan urutan syarat payment, seluruh installment `paid`, attendance,
   assessment, passing grade, dan validasi sebelum sertifikat diterbitkan.

Jangan mulai branch CRUD, cockpit lifecycle, atau perubahan role flow sebelum lima keputusan ini
dicatat dan diuji.

### Usulan urutan pengerjaan

| Urutan | Pekerjaan | Hasil yang harus ada | Batas |
| --- | --- | --- | --- |
| 1 | Tutup P0 permission, ownership, dan branch scope Admin | Test 401/403/role, lintas branch, ownership, serta route duplikat/matriks API | Tidak boleh bergantung pada menu frontend sebagai kontrol otorisasi |
| 2 | Jalankan race/state finance dan assessment pada PostgreSQL terisolasi | Bukti test concurrent, 409/422 konsisten, retry/idempotency, dan state tidak melompati ownership | Tidak menjalankan migration, restore, atau data destruktif pada deployment |
| 3 | Selesaikan canonical lifecycle dan route jadwal | Keputusan lifecycle, source jadwal tunggal, route `/workspace/schedules` dan `/mentor/available-times`, serta test booking | Jangan membuat cockpit/UI baru sebelum source of truth disepakati |
| 4 | Tutup cicilan dan dynamic entitlement | Preview paywall silabus, checklist enrollment, refund/retry state, dan sertifikat hanya saat seluruh termin `paid` | Overdue tidak mencabut entitlement yang sudah terbuka |
| 5 | Validasi CBT 4-layer end-to-end | Context/Question → Blueprint → Enrollment → Attempt → Proctor → Submit → IRT/Drop → Publish → Certificate | `section_timer_minutes`, scoring lain, IRT, dan publish harus diuji, bukan hanya ditandai selesai |
| 6 | Verifikasi CBT offline dan browser | Browser restart, stale cache, tab duplikat, partial sync, P95/P99 reconnect, serta smoke viewport 1440/1024/390/360 | Backend tetap menjadi sumber kebenaran |
| 7 | Tutup financial hold/split, point expiry/burn, dan release operational | Ledger/settlement, atomic reversal, expiry ledger, backup/restore PostgreSQL/R2, dan runbook | Flash sale dan menu Planned tetap ditunda sampai mini-PRD dan acceptance criteria tersedia |

### Batch pengerjaan implementasi

**Batch A — P0 release gate**
- Audit route Admin yang belum ditutup dan sinkronkan permission/matriks menu dengan route aktual.
- Tambahkan feature test untuk guest, role negatif/positif, owner, cabang asing, dan resource lintas cabang.
- Jalankan suite P0 dan race state pada PostgreSQL test terisolasi.

**Batch B — P1 alur aktif**
- Samakan payload dan route booking Workspace/mentor schedule dengan UI yang benar-benar dipakai.
- Tutup preview katalog/paywall, matriks kelulusan, retry/refund cicilan, dan test state enrollment.
- Uji alur CBT satu percobaan dari awal sampai sertifikat, termasuk preservation attempt historis.

**Batch C — ketahanan dan operasi**
- Uji offline recovery, reconnect, stale cache, dan target sync dengan metrik nyata.
- Jalankan browser/responsive smoke pada route publik, login, Workspace, Admin, dan CBT.
- Jalankan full Laravel suite, frontend contract/type-check/build, PostgreSQL, dan catat hasil aktual.

**Batch D — P2 fitur finansial dan menu**
- Sahkan dan implementasikan ledger `available/hold/disbursed`, revenue split, refund/reversal.
- Selesaikan point burn/expiry setelah concurrency dan ledger coverage lulus.
- Buat mini-PRD untuk Learning Topic, Forum, Classification, Topic Support, Educational Content,
  Voucher Discount, dan Documentation Hub sebelum memperluas menu Planned.

### Kriteria berhenti dan gate rilis

Pekerjaan berlanjut ke Batch berikutnya hanya jika bukti batch sebelumnya tersedia: kode, migration,
test, route, response UI/API, dan catatan environment. Jangan menyatakan fitur siap rilis sebelum:

- permission/ownership P0 dan PostgreSQL race suite lulus;
- migration deployment ditinjau dan dijalankan melalui prosedur rilis resmi;
- browser/responsive smoke dan callback/error state utama sudah diverifikasi;
- backup/restore diuji pada PostgreSQL dan R2 terisolasi;
- PRD, TODO, inventory, API, dan panduan pengguna/pengembang memperbarui status dari bukti aktual.

## Aturan membaca status

- **Selesai lokal** berarti ada implementasi dan hasil test lokal yang tercatat; bukan bukti deploy atau validasi terhadap database produksi.
- **Terbuka** berarti belum ada bukti verifikasi memadai, meskipun route atau UI sudah ada.
- **Ditunda** berarti membutuhkan keputusan produk, lingkungan deployment, atau pekerjaan lintas tim.
- Checklist historis pada `to-do-list.md` tidak menjadi tanda bahwa seluruh kriteria keamanan, performa, dan rilis saat ini sudah terpenuhi.
- Status menu `Ready` pada PRD/TODO admin tidak otomatis berarti seluruh acceptance criteria produk atau release gate sudah dipenuhi.
- Jangan menjalankan migration, backup, restore, atau perintah destruktif pada database deployment/produksi tanpa target aman dan persetujuan eksplisit.

## Ringkasan perbandingan dokumen

| Sumber | Yang dipertahankan | Koreksi pada backlog ini |
| --- | --- | --- |
| `to-do-list.md` (21 September) | Peta domain dan klaim implementasi tahap 1–6 sebagai catatan historis. | Status 100% pada checklist lama bukan sign-off produksi; pemeriksaan runtime, route, ownership, dan race masih perlu dibuktikan. |
| `PRD-ams-admin-menus.md` (26 Oktober) | Target arsitektur CBT 4-layer, 13 kategori menu Admin, kebutuhan cicilan, jadwal fisik, keuangan, dan roadmap fase 2027. | Roadmap PRD menjadi urutan target, bukan bukti implementasi atau tanggal rilis; checklist aktif di bawah menentukan status berdasarkan verifikasi aktual. |
| Backlog perbaikan sebelumnya | Prioritas P0 keamanan/data, P1 integritas alur, lalu P2 fitur dan maintainability. | Klaim teknis yang sudah berubah tidak diulang sebagai fakta terkini; itemnya ditandai sesuai bukti terbaru. |
| Rencana migrasi 29 Desember dan inventory | Migration lokal, test PostgreSQL, suite backend, booking, admin payload, browser smoke. | Memisahkan pekerjaan yang sudah diverifikasi lokal dari yang masih terbuka atau hanya menunggu deployment. |
| TODO menu admin | Menu `Ready`, `Partial`, dan `Planned`, termasuk participant rules, Data Manager, dan Backup & Restore. | Menu `Ready` tetap perlu dinilai berdasarkan route/permission dan kontrak aktif; Backup & Restore sudah dipush ke branch `roni`, tetapi verifikasi operasional tetap terbuka. |

## Integrasi roadmap PRD AMS Admin Menus

PRD menjadi acuan kebutuhan produk/arsitektur; status pelaksanaan dan urutan kerja mengikuti checklist backlog ini serta bukti test/runtime. Tanggal pada roadmap PRD (Januari–Maret 2027) adalah target fase, bukan komitmen rilis.

| Fase target PRD | Cakupan | Integrasi ke backlog aktif |
| --- | --- | --- |
| Fase 1 — CBT 4-layer (Nov–Des 2026) | Master bank/stimulus, blueprint dan scoring, delivery, live proctoring, item analysis/IRT. | P1 #7; lengkapi verifikasi end-to-end, validasi status soal/blueprint, hasil resmi, dan syarat sertifikat. |
| Fase 2 — Dynamic entitlement & jadwal fisik (Jan 2027) | Cicilan/drip lock, enrollment, Physical Room/smart matcher, PWA offline sync. | P1 #5, #6, dan #8; P0 #1 tetap menjadi gate permission dan branch scope. |
| Fase 3 — Keuangan & Store (Feb–Mar 2027) | Hold balance, split kas, point expiry/burn, seeder dan E2E validation. | P0 #3; P2 #10–#11; release gate serta P1 #9. |

Non-goals PRD tetap berlaku: jangan membangun video conference sendiri, payment gateway sendiri, atau koreksi esai generatif tanpa verifikasi manusia. Menu berstatus `Ready` di PRD juga belum otomatis dianggap terverifikasi di monorepo.

## Hasil penggabungan tiga dokumen flow

| Dokumen | Temuan yang masuk backlog |
| --- | --- |
| Flow bisnis | Hak peserta ditentukan oleh entitlement `ProgramAccess`, bukan hanya role `student`; periksa state order/refund dan pastikan `batch_id` dari detail program tidak hilang di redirect checkout. |
| Flow admin | Menu Admin tidak menggantikan otorisasi backend; branch CRUD belum terbukti ada; beberapa menu masih placeholder; publish readiness dan dampak archive/unpublish terhadap peserta belum menjadi satu lifecycle yang jelas. |
| Flow final | Perlu keputusan canonical role, kepemilikan program pusat/cabang, state Program/Batch/Session/Access, pembatalan/refund, certificate blocking, serta sumber jadwal. Ini keputusan produk/arsitektur sebelum implementasi menu besar. |

**Koreksi agar tidak membuat pekerjaan ganda:** Flow Final menyebut role mentor saat hire tidak sinkron. Pemeriksaan ulang `MentorApplicationController` menunjukkan kode saat ini mencari dan menetapkan role berdasarkan `assigned_role` (fallback `mentor_harian`); gap tersebut tidak dimasukkan sebagai bug aktif. Flow source perlu diberi catatan koreksi pada pembaruan dokumentasi berikutnya.

**Prioritas gabungan:** (1) buktikan batas izin/ownership, (2) benahi kontrak flow yang dipakai UI sekarang—booking dan checkout batch, (3) tutup keputusan canonical access/branch/lifecycle, baru (4) implementasikan CRUD/cockpit/menu planned. Gap menu placeholder tidak mendahului keamanan dan flow transaksi aktif.

## Snapshot yang tercatat pada 30 Desember 2026

Hasil berikut berasal dari catatan sesi dan inventory; tidak dijalankan ulang saat dokumen ini ditulis:

- Suite Laravel: **234 test / 1313 assertions lulus**.
- PostgreSQL concurrency suite pada database terisolasi `edutech_test`: **8 test / 33 assertions lulus**.
- Seluruh migration, termasuk `passing_grade`, diterapkan pada `edutech_test`; **tidak** ada migration pada database deployment.
- Race refund Store menemukan status yang dapat menjadi usang; implementasi kini memeriksa ulang kelayakan setelah row lock.
- Frontend browser/responsive smoke, audit payload admin yang luas, dan verifikasi deployment masih belum selesai.

Referensi: [inventory verifikasi](./frontend-sync-inventory.md#verification-run-on-30-december-2026).

## Prioritas kerja

### P0 — Izin, ownership, dan integritas data

#### Audit Admin User dan alur member/student/mentor — 2 Januari 2027

Dokumen detail dan urutan eksekusi: [Roni User Admin Audit](./plan/roni-user.md).

- [ ] Tutup branch scope UserController untuk semua role berizin user cabang, bukan hanya `manajer_cabang`.
- [ ] Hapus `branch_id` dari payload edit detail Admin User; pemindahan cabang tetap lewat approval Branch Change Request.
- [ ] Implementasikan dan lindungi route verifikasi profil Admin User dan reset password.
- [ ] Sinkronkan penyimpanan phone, profil tambahan, dan status verifikasi pada backend serta resource frontend.
- [ ] Putuskan hard delete versus soft delete dan sinkronkan label UI, model, migration, dan test.
- [ ] Implementasikan filter status, verifikasi, inactive 6 bulan, sorting, statistik, dan scope pada endpoint list.
- [ ] Tambah browser smoke untuk superadmin, admin cabang, member, student, dan mentor pada viewport 1440/1024/390/360.
- [ ] Catat hasil PostgreSQL dan deployment hanya setelah dijalankan pada environment terisolasi.

#### Audit Admin Mentor dan alur pengajar — 2 Januari 2027

Dokumen detail dan urutan eksekusi: [Roni Mentor Admin Audit](./plan/roni-mentor.md).

- [ ] Sinkronkan filter search/status/topic/branch/sort/pagination Mentor pada backend.
- [ ] Sinkronkan specialization, topic, employment role, phone, CV, branch, dan status pada create/edit Mentor.
- [ ] Implementasikan route status Mentor atau hilangkan kontrak `/learning/mentors/{id}/status` dari frontend.
- [ ] Putuskan hard delete versus soft delete dan sinkronkan label UI, model, migration, dan test.
- [ ] Tutup lifecycle rekrutmen guest dan registered sampai role mentor dan workspace tersedia.
- [ ] Uji upload CV, sertifikat, dan video mentor untuk MIME, ukuran, storage, dan akses berkas.
- [ ] Tambah browser smoke untuk superadmin, admin cabang, member, student, mentor utama, dan mentor harian.
- [ ] Verifikasi branch scope, ownership, booking, attendance, payslip, dan PostgreSQL Mentor.

#### Audit Admin Material Tool — 2 Januari 2027

Dokumen detail dipisahkan sesuai empat child menu:

- [Learning Topic](./plan/roni-material-learning-topic.md) — CRUD aktif lokal; browser dan PostgreSQL masih terbuka.
- [Classification Support](./plan/roni-material-classification-support.md) — placeholder, belum ada UI/API fungsional.
- [Support for Learning Topic](./plan/roni-material-topic-support.md) — placeholder, belum ada UI/API fungsional.
- [Educational](./plan/roni-material-educational.md) — placeholder, belum ada UI/API fungsional.

- [ ] Pertahankan Learning Topic sebagai implementation aktif dan tutup test browser serta dataset besar.
- [ ] Buat mini-PRD Classification Support sebelum menambah hierarki atau klasifikasi.
- [ ] Buat mini-PRD Support for Learning Topic sebelum menentukan bentuk support dan entitlements.
- [ ] Buat mini-PRD Educational sebelum implementasi content, publish, dan entitlement.
- [ ] Tambah view component pada `AdminLayout` dan route/API untuk ketiga child placeholder.
- [ ] Uji permission member/student/mentor/admin pada setiap child Material Tool.

#### Audit Admin Assessment Tool — 2 Januari 2027

Dokumen detail dipisahkan sesuai dua child menu:

- [Context Bank](./plan/roni-assessment-context-bank.md) — CRUD aktif lokal; payload topic/content format, media text, relation filter, dan stats masih terbuka.
- [Question Bank](./plan/roni-assessment-question-bank.md) — CRUD, bank, review, approve/reject, bulk review, dan branch isolation aktif lokal; filter topic/tag dan separasi submit-review masih terbuka.

- [ ] Sinkronkan payload Context Bank untuk topic, content format, dan media text.
- [ ] Implementasikan filter topic/relation dan stats pada Context Bank.
- [ ] Implementasikan filter Learning Topic dan Tag pada Question Bank.
- [ ] Pisahkan permission submit-review dari permission approve/reject/bulk-review.
- [ ] Tambah test reward mentor dan browser smoke seluruh wizard/review/action.
- [ ] Verifikasi answer key hanya tersedia pada attempt Student yang sah.
- [ ] Uji viewport 1440/1024/390/360 serta PostgreSQL untuk Context dan Question Bank.

#### Audit Admin Schedule Tool — 2 Januari 2027

Dokumen detail dipisahkan sesuai dua child menu:

- [Available Time](./plan/roni-schedule-available-time.md) — aktif lokal; bulk generate, overlap, dan branch guard teruji.
- [Physical Room](./plan/roni-schedule-physical-room.md) — aktif lokal; CRUD dan branch isolation teruji pada route.

- [ ] Satukan source of truth Available Time, mentor schedule, booking, schedule component, dan room.
- [ ] Tambah browser smoke bulk generate/edit/delete dan room CRUD.
- [ ] Uji kapasitas room, room yang sedang dipakai, dan race booking pada PostgreSQL.
- [ ] Verifikasi viewport 1440/1024/390/360 dan deployment.

#### Audit Admin Component Tool — 2 Januari 2027

Dokumen detail dipisahkan sesuai tujuh child menu:

- [Media Library](./plan/roni-component-media-library.md) — aktif lokal; upload, MIME, size, reference guard, dan workspace download teruji.
- [Assessment Blueprint](./plan/roni-component-assessment-blueprint.md) — aktif lokal; blueprint dan approved-question guard teruji.
- [Certificate](./plan/roni-component-certificate.md) — aktif lokal; issuance gate dan browser/PDF perlu verifikasi.
- [Forum](./plan/roni-component-forum.md) — aktif lokal; student options dan HTTPS link teruji.
- [Participant Rules](./plan/roni-component-participant-rules.md) — aktif lokal; group/rule/permission teruji.
- [Schedule](./plan/roni-component-schedule.md) — aktif lokal; lifecycle/attendance/reschedule teruji sebagian.
- [Link](./plan/roni-component-link.md) — aktif lokal; URL/soft delete teruji.

- [ ] Tutup certificate blocking untuk payment, attendance, assessment, passing grade, dan installment.
- [ ] Tambah browser smoke semua tombol CRUD dan action pada tujuh child Component.
- [ ] Verifikasi upload media/storage production, PDF certificate, QR/PIN, dan external link.
- [ ] Uji concurrency participant, room, and schedule pada PostgreSQL.

#### Audit Admin Workspace, Monitor, Finance, Landing, Store, System, dan Database — 2 Januari 2027

Dokumen child tersimpan pada `docs/plan/roni-<kategori>-<child>.md`.

Kategori dan dokumentasi:

- Workspace: [Component](./plan/roni-workspace-component.md), [Tag](./plan/roni-workspace-tags.md), [Program](./plan/roni-workspace-program.md), [Enrollment](./plan/roni-workspace-enrollment.md).
- Monitor: [Live Proctoring](./plan/roni-monitor-live-proctoring.md), [Assessment Sessions](./plan/roni-monitor-assessment-sessions.md), [Assessment Result](./plan/roni-monitor-assessment-result.md), [Assessment Analysis](./plan/roni-monitor-assessment-analysis.md), [Certificate Validation](./plan/roni-monitor-certificate-validation.md), [Schedule Evaluation](./plan/roni-monitor-schedule-evaluation.md).
- Finance: [Voucher](./plan/roni-finance-voucher.md), [Order](./plan/roni-finance-order.md), [Invoice](./plan/roni-finance-invoice.md), [Transaction](./plan/roni-finance-transaction.md), [Hold Balances](./plan/roni-finance-hold-balance.md), [Report](./plan/roni-finance-report.md), [Rekening Pembayaran](./plan/roni-finance-payment-account.md).
- Landing Page: [Content Page](./plan/roni-landing-content-page.md), [Layout Page](./plan/roni-landing-layout-page.md).
- Store: [E-Catalog](./plan/roni-store-catalog.md), [Point](./plan/roni-store-point.md), [Shipment](./plan/roni-store-shipment.md).
- System: [Menu Management](./plan/roni-system-menu-management.md), [Color Palette](./plan/roni-system-color-palette.md), [Documentation](./plan/roni-system-documentation.md), [Telescope](./plan/roni-system-telescope.md).
- Database: [Data Manager](./plan/roni-database-data-manager.md), [Backup & Restore](./plan/roni-database-backup-restore.md).

- [ ] Tutup browser smoke untuk semua child Workspace, Monitor, Finance, Landing, Store, System, dan Database.
- [ ] Verifikasi PostgreSQL untuk order, hold, point, voucher, settlement, backup, and assessment live load.
- [ ] Selesaikan canonical lifecycle dan source of truth sebelum cockpit baru.
- [ ] Jaga semua destructive Database/backup action tanpa menjalankan operasi deployment tanpa persetujuan.
- [ ] Perbaiki Voucher/Documentation sebagai area belum mempunyai mini-PRD atau lifecycle final.

#### 1. Tutup dan uji otorisasi endpoint administratif

- [x] Audit route admin physical rooms, mentor applications, transaksi, withdrawal, dan endpoint lain yang didokumentasikan sebagai administratif.
- [ ] Verifikasi boundary halaman `/admin`: menu/view frontend hanya UX, sedangkan semua data dan mutation harus ditolak backend untuk user tanpa permission.
- [ ] Pastikan setiap mutation memakai permission yang tepat dan ada pemeriksaan otorisasi di controller/policy bila sesuai pola modul.
- [ ] Tambahkan feature test untuk user tanpa izin, role yang berwenang, serta akses lintas cabang/ownership.
- [x] Batasi daftar, pembuatan, perubahan, dan penghapusan physical room ke cabang pengguna; role global yang disepakati tetap dapat mengakses lintas cabang.
- [ ] Pastikan branch scope konsisten untuk program, batch, room, order, access, finance, mentor, dan laporan; branch role/menu tidak cukup sebagai bukti isolasi.
- [x] Terapkan scope baca Program, konten komponen, dan media berbasis batch cabang; Program tanpa batch dan media tanpa Program hanya tersedia untuk operator global.
- [ ] Hapus atau lindungi route duplikat; cocokkan path, middleware, dan perilaku dengan kontrak API.
- [ ] Sinkronkan dokumentasi API dan matriks menu admin dengan hasil aktual.
- [x] Sinkronkan gate UI Layout Page dengan permission khusus `manage_landing_layout`; regresi API untuk akses layout-only dan kontrak web gate telah lulus.

Area utama: `apps/api/routes/api.php`, controller Finance/Learning/Admin, `RolesSeeder`, test otorisasi, dan `docs/api/`.

**Audit route Admin (1 Januari):** review permission route dan pemeriksaan controller pada physical rooms, mentor applications, transaksi, withdrawal, serta endpoint Admin terkait menemukan satu bypass: `manage_learning_content` juga memberi mentor akses membaca dan mengubah lamaran hingga merekrut pelamar. Alternatif permission itu dihapus dari route recruitment; regression test kini memastikan `mentor_utama` dan `mentor_harian` ditolak untuk list/detail/hiring, sementara izin recruitment khusus tetap dapat mengakses pipeline. Audit branch scope lintas domain, seluruh mutation, dan verifikasi PostgreSQL tetap terbuka.

**Progress 31 Desember:** route ruang fisik dan daftar branch kini memakai permission yang tersedia; transaksi umum, invoice, approval transaksi, withdrawal, wallet holds, dan pencatatan kehadiran Admin kini memiliki batas akses eksplisit. Akses konsolidasi global dibatasi ke role superadmin. Endpoint `/admin/mentor-options` tidak memakai permission middleware route-level, tetapi controller memeriksa `mentor-assignment.manage`; test 401/403 dan role `admin_operasional` kini mengunci kontrak tersebut. Route batch/session Admin juga mengandalkan pemeriksaan di controller dan Form Request; guest/member kini diuji tertolak untuk operasi baca/tulis, sementara test delivery yang ada mencakup akses berizin dan ownership nested resource. Sesuai keputusan pengguna, hanya `superadmin`, `super_admin`, dan `direktur` yang melewati `BranchScope`; pengguna non-global dengan `branch_id` hanya melihat cabangnya, sedangkan pengguna tanpa cabang hanya melihat record tanpa cabang agar akses ke data miliknya tetap tersedia. Regression tests juga menolak akses wallet hold bagi role yang hanya dapat melihat analytics. Ini belum menutup seluruh audit route Admin atau penerapan branch scope pada semua domain; migration permission transaksi baru belum diterapkan di environment deployment.

**Progress lanjutan:** controller physical room kini membatasi list dan CRUD ke branch pengguna, serta menolak pindah branch melalui create/update bagi role non-global; director tetap dapat melihat semua branch. Feature test mencakup filter branch asing, create branch sendiri, upaya create ke branch lain, update/delete lintas cabang, dan akses director. Audit branch scope di domain lain serta kebijakan perubahan `branch_id` lewat profil masih terbuka.

- [x] Terapkan scope dan assignment guard lintas cabang pada sesi assessment, jadwal mentor, dan kelas terjadwal; tolak pembuatan sesi assessment di cabang lain.
- [x] Tolak perubahan `branch_id` langsung melalui update profil/Admin Users; pengguna mengajukan perpindahan cabang akun atau cabang operasional mentor lewat alur persetujuan yang tercatat. Jadwal/sesi baru mengikuti cabang operasional mentor, data lama tidak dipindahkan.
- [x] Batasi withdrawal dan wallet hold mengikuti scope cabang wallet terkait.
- [x] Batasi administrasi enrollment dan installment berdasarkan cabang batch, tanpa membatasi akses siswa ke enrollment miliknya; grant tanpa batch hanya tersedia untuk operator global.
- [x] Otorisasi pencatatan kehadiran mentor berdasarkan penugasan sesi aktif dan pastikan enrollment siswa cocok dengan batch sesi.

**Progress regression P0 (31 Desember):** tes juga mengungkapkan laporan pendapatan memakai kolom `total_amount` yang tidak ada; query kini memakai `orders.total` dan ekspresi grouping bulanan khusus PostgreSQL/SQLite/MySQL. CRUD transaksi umum menolak update/delete transaksi terkait Order (409) agar perubahan tetap melalui workflow approval/rejection. Enam file test P0 terpilih lulus lokal pada SQLite: 19 test, 115 assertion. PostgreSQL belum diverifikasi. Audit seluruh route Admin, kebijakan `ProgramAccess`, kontrak endpoint lainnya, dan validasi state/race finansial masih terbuka.

**Progress lanjutan:** admin cabang enrollment kini ditentukan dari cabang batch, sedangkan siswa tetap dapat mengakses enrollment sendiri lintas cabang. Endpoint attendance memeriksa mentor aktif yang ditugaskan atau admin berizin serta memverifikasi pasangan enrollment/batch/siswa. Mutasi installment kini menolak transisi dari status `paid`/`bypassed` dengan 409 setelah row lock; regression suite ProgramAccess, attendance, dan booking lulus lokal pada SQLite (18 test, 130 assertions). PostgreSQL dan audit menyeluruh route Admin/financial state tetap belum diverifikasi.

**Audit route Admin lanjutan:** inventory tanpa route cache lama (`route:list --path=admin -v`) memuat 131 route dan tidak menemukan method/path duplikat; 78 memiliki permission middleware dan 53 mengandalkan pemeriksaan controller, Gate/Policy, atau Form Request. Route-route yang diuji menolak akses tidak berizin. Ditemukan pula `program.view` dapat membaca Program, konten komponen, serta daftar URL media lintas cabang; kini list dan detail dibatasi pada Program yang memiliki batch di cabang pengguna. Media Library cabang hanya berisi aset Program pada batch cabangnya; media Program-less dibatasi ke operator global. Regression test memastikan cabang tidak membaca Program/konten/media cabang lain atau Program tanpa batch. Suite gabungan otorisasi Admin, lifecycle Program/Batch/Session, komposisi, media, participant rules, mentor workspace, P0 branch/finance/assessment/enrollment, sertifikat, user, menu, settings, store, dan booking lulus lokal SQLite (128 test, 798 assertions). Route di luar prefix Admin, pengujian PostgreSQL, serta audit menyeluruh state/race finansial masih terbuka.

**Progress izin dan scope rekrutmen mentor:** route daftar, detail, dan perubahan status lamaran tidak lagi menerima `manage_learning_content`; akses dibatasi ke `manage_mentors` atau `manage_mentor_applications` karena endpoint ini memuat data pribadi pelamar dan dapat mengangkat role. Test juga memastikan recruiter Cabang A tidak dapat melihat, membaca detail, atau mengubah lamaran Cabang B. Dua file test terkait lulus lokal SQLite (**6 test / 24 assertions**). Izin menu Mentor tidak diubah karena menu tersebut juga mencakup pengelolaan mentor aktif; batas izin dan branch scope tetap ditegakkan backend.

**Verifikasi scope laporan keuangan:** endpoint summary, daily revenue, dan custom report kini tercakup dalam feature test cabang; operator Cabang A hanya melihat total order Cabang A. Test lulus SQLite (**1 test / 7 assertions**). Cakupan ini belum menyelesaikan audit branch scope seluruh domain.

**Pembaruan permission Layout Page (2 Januari):** editor frontend menerima `manage_landing_layout`, selaras dengan permission endpoint API. Tes API membuktikan permission tersebut dapat membaca konfigurasi Layout Page tanpa memberi akses ke endpoint CMS posts; tes kontrak web juga mengunci gate editor. Ini menutup gap akses menu editor saja, bukan audit permission/ownership Admin secara keseluruhan.

#### 2. Selesaikan audit permission assessment dan batas data siswa

- [x] `Question` menyembunyikan `answer_key` secara default; endpoint admin dapat menampilkannya secara eksplisit.
- [x] Uji respons siswa pada jalur exam untuk memastikan tidak ada `answer_key`, explanation, atau metadata bank soal yang tidak semestinya; attempt lintas user ditolak sebelum autosave, submit, atau result.
- [x] Audit permission per route untuk assessment contexts, questions, blueprints, assessment sessions, roster, proctor assignment, token, reports, analysis, dan results.
- [x] Tambahkan test 401/403 dan role positif/negatif untuk siswa, mentor, operator, admin akademik, dan proctor pada session, roster, token, serta live proctor routes.
- [x] Verifikasi akses lintas cabang untuk assessment dan tetapkan scope yang sesuai keputusan branch authority.
- [x] Pastikan route assessment session/roster/token dan live proctor memiliki permission route-level; endpoint exam attempt memvalidasi kepemilikan sebelum autosave.

Area utama: `apps/api/routes/api.php`, `QuestionController`, `AssessmentSessionController`, `AssessmentReportController`, `LiveProctorController`, `ItemAnalysisController`, dan `QuestionAnswerKeySecurityTest`.

**Progress 31 Desember:** permission CRUD Assessment Context kini dibedakan per aksi; sesi assessment, roster, penugasan proctor, token, dan live proctor kini memiliki permission route-level. Regression tests memastikan siswa tanpa izin tertolak, payload soal ujian tidak menyertakan `answer_key`, explanation, atau metadata bank/context, dan siswa lain tidak dapat membaca/autosave/submit/result attempt milik orang lain. Matrix role API yang memakai role guard `web` dan `sanctum` kini menguji 401 untuk guest; 403 untuk student, mentor, dan admin akademik pada operasi monitoring; serta akses read/manage yang sesuai untuk admin operasional dan proctor. Autosave juga tidak lagi memvalidasi keberadaan question sebelum memastikan kepemilikan attempt. Audit branch scope/ownership serta verifikasi seluruh endpoint dan role pada PostgreSQL masih terbuka.

**Progress branch assessment:** test operator cabang kini memastikan sesi cabang lain tidak muncul pada daftar dan tidak dapat dibaca, diubah, dihapus, dipakai untuk roster/token, atau dipilih saat create; test terpilih lulus SQLite (**1 test / 8 assertions**). Proctor assignment/analysis dan validasi role assessment di PostgreSQL belum diaudit menyeluruh.

**Progress isolasi assessment:** master assessment dan turunan sesi/attempt/token memakai branch ownership sesuai branch authority. Roster, jumlah peserta, berita acara, kartu peserta, dan daftar pengawas kini mengecualikan relasi lama lintas cabang; kartu peserta hanya tersedia bagi peserta aktif yang benar-benar terdaftar. Regression test juga menolak roster/report untuk peserta dan pengawas cabang lain. Suite `AssessmentBranchIsolationTest`, `AssessmentAuthorizationTest`, dan `AssessmentBlueprintTest` diverifikasi pada SQLite; PostgreSQL serta verifikasi end-to-end masih terbuka.

#### 3. Lengkapi guard state dan race pada keuangan

- [x] Withdrawal wallet dan refund Store memiliki regression/concurrency coverage lokal yang tercatat.
- [x] Refund Store memeriksa ulang status setelah memperoleh row lock.
- [x] Uji bahwa pembayaran order menggunakan wallet tidak dapat mendebit dua kali pada request bersamaan atau retry.
- [x] Wajibkan verifikasi kredensial lama sebelum mengganti PIN yang sudah disetel; uji lockout counter secara concurrent.
- [x] Pastikan approval/rejection transaksi memvalidasi `related_type` sebelum mengubah order.
- [x] Tolak bypass installment yang sudah `paid` dan mark-paid installment yang sudah `bypassed`, dengan pemeriksaan status di dalam transaksi setelah row lock.
- [x] Kunci pembacaan harga Program dan Batch di dalam transaksi saat membuat order.
- [x] Saat order Program dibatalkan, kunci dan batalkan payment attempt aktif; abaikan callback non-paid yang terlambat dan pertahankan order batal untuk callback paid yang perlu direkonsiliasi.
- [ ] Periksa ulang status dan ownership di dalam transaksi/row lock untuk semua state transition sensitif.
- [ ] Pertahankan error domain 409/422 yang konsisten dan dokumentasikan idempotency.

Area utama: `WalletService`, `WalletController`, `TransactionController`, order/store controllers, dan test Finance/PostgreSQL.

**Progress batch keuangan:** pembayaran wallet kini hanya dapat mendebit order milik pengguna yang masih `pending`; penguncian order mencegah debit ganda saat retry/permintaan bersamaan. PIN yang sudah terpasang hanya dapat diganti dengan PIN lama yang benar, dan pencatatan percobaan salah memakai row lock. Approval/rejection hanya mengubah order jika `related_type` benar-benar `Order`, serta mengunci order terkait sebelum perubahan. Kontrak API diperbarui di [Wallet PIN & Payments](./api/wallet-transactions.md). Feature tests dan suite concurrency PostgreSQL terisolasi lulus; audit transisi state/ownership finansial yang lebih luas tetap terbuka.

**Progress checkout (1 Januari):** pembacaan harga Program/Batch kini berada di transaksi dengan row lock. Pembatalan order mengunci dan membatalkan payment attempt aktif; callback non-paid terlambat tidak mengubah order batal, sedangkan callback paid ditolak untuk rekonsiliasi. Suite `ProgramAcquisitionTest`, `StorePaymentFlowTest`, dan `FinanceOrderAndStoreAdminTest` lulus (**35 test / 223 assertions**); Pint lulus. Audit seluruh state transition serta settlement manual/cash Store masih terbuka.

**Progress pengajuan refund Program:** endpoint kini mencatat `refund_requested`, bukan menandai order telah `refunded`. Pengajuan tidak mengkredit wallet atau mencabut entitlement; UI menyatakan akses tetap aktif sampai keputusan admin. Settlement webhook duplikat dan aksi finance tidak boleh menghapus state permintaan. Alur persetujuan/penolakan serta pengembalian dana aktual/provider tetap belum dibuat dan perlu ditangani sebagai transisi terpisah. Data historis dengan status `refunded` berasal dari alur lama yang hanya mencatat status; status tersebut tidak membuktikan dana sudah kembali dan perlu rekonsiliasi sebelum dinyatakan selesai.

Verifikasi perubahan refund: `ProgramAcquisitionTest` **13 test / 76 assertions**, `FinanceOrderAndStoreAdminTest` **6 / 29**, `FinanceTransactionRelationshipTest` **5 / 18**, dan race refund PostgreSQL **1 / 5** lulus; TypeScript `--noEmit` lulus. ESLint belum dapat memuat konfigurasi repo karena circular reference pada plugin React.

**Progress honor sesi mentor:** endpoint `complete-and-log` kini hanya menerima mentor aktif dengan assignment aktif ke sesi terkait. Session row dikunci selama log/honor dibuat; retry mengembalikan log yang sudah ada tanpa kredit wallet atau poin kedua. Feature test mencakup mentor tak ter-assign dan retry, lulus SQLite (**5 test / 17 assertions**); race test completion bersamaan lulus PostgreSQL (**1 test / 4 assertions**). Masih perlu audit lengkap transisi finansial dan efek perubahan presensi setelah sesi selesai.

**Catatan koneksi lokal:** perintah Artisan migrasi wajib menyetel `DB_CONNECTION=pgsql DB_DATABASE=edutech_test` secara eksplisit; `.env` lokal menunjuk ke `edutech`. Dalam sesi ini dua migration `2026_12_31_033133_add_account_status_to_users_table` dan `2026_12_31_033134_add_user_status_marker_to_program_accesses_table` sempat diterapkan ke `edutech` sebelum target dikoreksi. Tidak dilakukan rollback karena migration mempertahankan nilai kolom dan penghapusan dapat menghilangkan data; periksa schema lokal sebelum tindak lanjut. Tidak ada migration deployment yang dijalankan.

#### 4. Tutup regresi query dan kontrak response finansial

- [x] Perbaikan query Dashboard yang diketahui memakai kolom `orders.total` dan status Program `PUBLISHED` tercatat pada perubahan sebelumnya.
- [x] Pakai ekspresi grouping bulanan sesuai driver database pada dashboard konsolidasi Admin; regression test menangkap kegagalan `TO_CHAR` di SQLite.
- [ ] Uji Dashboard dan Report pada PostgreSQL dengan schema yang sama seperti migration; pastikan fungsi tanggal dan agregasi bekerja pada SQLite test bila masih digunakan.
- [ ] Verifikasi response/error checkout config/voucher, order cancel/refund, store transitions, dan wallet transaction detail terhadap pemanggil frontend.
- [x] Pertahankan `batch_id` saat redirect dari halaman checkout generik ke checkout program dan teruskan ke payload order; checkout memakai `price_override` batch untuk subtotal, ringkasan, dan harga yang ditampilkan, dengan fallback ke `base_price`; regression test frontend lulus.
- [x] Lengkapi kontrak saved withdrawal channel: list/save hanya untuk Mentor, `/wallet/me` mengembalikan rekening utama, dan detail admin dilindungi permission `finance-withdrawal.view`.
- [ ] Tambahkan test route/response untuk kondisi unauthorized, ownership ditolak, input invalid, state conflict, dan happy path.

Area utama: `DashboardController`, `ReportController`, domain Sales/Finance/Store, API client frontend, serta feature tests.

**Progress kontrak checkout/finance:** Pemilihan batch dipertahankan dari redirect hingga payload order; checkout menghitung dan menampilkan `price_override` batch secara konsisten, dengan fallback ke `base_price`, sementara backend memvalidasi batch terbuka dan kecocokan batch-program. Saved withdrawal channel kini tersimpan dengan enkripsi untuk nomor rekening dan nama pemilik, dapat dikelola pemilik Mentor, muncul di `/wallet/me`, dan hanya ditampilkan di detail admin melalui endpoint berizin finance. Feature tests mencakup auth, role, validasi, ownership, upsert, enkripsi, dan finance permission. Masih terbuka verifikasi kontrak endpoint checkout/store yang lain serta Dashboard/Report pada PostgreSQL.

### P1 — Booking, CBT, dan alur end-to-end

#### 5. Samakan kontrak booking Workspace dan buktikan ownership/state

- [x] Cocokkan payload UI booking terbaru dengan validator Laravel; kontrak modern menerima `source_flow`, `program_access_id`, `topic`, `student_offered_fee`, `student_note`, dan PIN enam digit. Bentuk lama `subject/notes` tetap dilayani untuk kompatibilitas.
- [x] Cocokkan response `schedule-quotas` dengan UI: quota enrollment, mentor, `wallet_balance`, dan `wallet_pending` tersedia beserta quota installment atau jumlah sesi batch.
- [x] Tambahkan test student tidak dapat mengakses/membatalkan booking user lain dan mentor tidak dapat merespons booking yang tidak ditugaskan kepadanya.
- [x] Tambahkan test flow Student create → Admin review → Mentor respond/complete, termasuk state conflict dan settlement.
- [x] Lindungi endpoint admin booking dengan permission yang sesuai, bukan hanya autentikasi; verifikasi akses list dan review untuk user biasa.
- [x] Gunakan transaksi dan row lock untuk create/cancel/respond/review/complete agar tindakan bersamaan tidak menimpa state atau mengubah saldo ganda.
- [x] Tambahkan PostgreSQL race test untuk keputusan Admin ganda, booking slot, dan overlap; kapasitas slot mengikuti reservasi satu booking per slot.
- [x] Verifikasi endpoint jadwal terhadap UI aktif: `ScheduleCalendarView` memanggil `/workspace/schedules` dan mengharapkan payload sesi/program/preferensi, tetapi route tersebut tidak terdaftar; `TeachingAvailableTimeDialog` memakai CRUD `/mentor/available-times`, yang juga belum memiliki route. Keduanya bukan kandidat deferred; gap backend tetap harus ditutup.

Area utama: `WorkspaceScheduleBookingController`, `WorkspaceBookingService`, `routes/api.php`, `P1BookingContractsTest`, PostgreSQL test, `BookingRequestUI.tsx`, API client, dan [dokumentasi booking](./api/workspace-bookings.md).

**Progress batch 31 Desember:** kontrak UI/API, escrow, ownership, transisi Student → Admin → Mentor, settlement Mentor/Platform, installment quota, dan partial quota updates telah diimplementasikan. Regression tests menutup akses lintas Student/Mentor, fee di atas tawaran, release hold booking lewat Finance generik, dan kuota parsial yang tidak menghitung tracker yang tidak dikirim. PostgreSQL race test untuk reservasi slot, overlap, dan keputusan Admin ganda lulus pada `edutech_test`. Admin list/review tetap memerlukan `mentor-assignment.manage`. Browser runtime, deployment migration, serta audit branch ownership dan endpoint jadwal lain belum selesai.

#### Keputusan produk/arsitektur sebelum mengerjakan branch dan program lifecycle

| Keputusan | Kondisi yang ditemukan | Tindak lanjut |
| --- | --- | --- |
| Member, Student, Peserta | Registrasi membuat role `member`; peserta bisnis mempunyai `ProgramAccess`; role `student` adalah role teknis terpisah. | Sahkan bahwa akses Workspace mengikuti entitlement dan tentukan apakah/kapankah role Student tetap diperlukan. |
| Branch ownership dan kewenangan | `BranchScope` diterapkan pada sebagian model saja. | **Disepakati 31 Desember:** hanya `superadmin`, `super_admin`, dan `direktur` bypass scope; branch-assigned user dibatasi ke branch sendiri; non-global tanpa branch dibatasi ke record `branch_id = null`. Tetap tentukan hak membuat branch/program, publish, dan approval pusat/cabang; audit model/route tanpa scope dan aturan perubahan branch mandiri. |
| Lifecycle Program/Batch/Session/Access | Flow dan status tersebar; readiness, start/complete/cancel, archive/unpublish belum satu SOP. | Sahkan transition, pemilik aksi, trigger otomatis/manual, dan dampak ke order/access aktif/refund/certificate. |
| Sumber jadwal | Schedule Tool dan Component Schedule berpotensi mengelola jadwal yang sama. | Tentukan satu source of truth sebelum menambah UI/API jadwal lain. |
| Certificate blocking | Flow final belum menetapkan kapan syarat payment, installment, attendance, assessment, dan certificate harus terpenuhi. | Sahkan aturan dan urutan state sebelum memperluas automation. |

Jangan mulai membangun branch CRUD, Program Lifecycle Cockpit, atau mengganti role flow hanya berdasarkan usulan di dokumen; keputusan di atas mengubah hak akses dan lifecycle bisnis.

**Progress Branch 2 Januari 2027:** CRUD Branch, detail publik, upload foto, penugasan personel, dan pengajuan/perubahan cabang kini memiliki route, controller/UI, permission, dan feature test lokal. Hanya `superadmin`, `super_admin`, dan `direktur` melewati branch scope untuk CRUD; admin cabang dibatasi ke cabangnya. Pengguna non-admin dapat melihat cabang aktif dan mengajukan perpindahan melalui alur persetujuan, bukan mengubah `branch_id` langsung.

- [x] Route admin `GET/POST/PUT/DELETE /api/v1/admin/branches` dan route staff/upload tersedia.
- [x] Route publik daftar/detail cabang aktif tersedia untuk UI `/branch/[id]`.
- [x] Pengamanan lintas cabang, field privat publik, dan staff asing tercakup oleh Pest test.
- [x] Docker startup API menjalankan migration sebelum route cache dan server aktif.
- [ ] Jalankan smoke browser 1440/1024/390/360 pada deployment dan verifikasi environment `NEXT_PUBLIC_API_URL`.
- [ ] Jalankan migration pada database deployment produksi/staging melalui prosedur rilis.
- [ ] Pisahkan wallet/point ledger historis per cabang jika bisnis mensyaratkan saldo mutlak terpisah; saat ini wallet memiliki `branch_id`, sedangkan point dihitung dari satu wallet per user dan klasifikasi user saat ini.

#### 6. Selesaikan cicilan dan dynamic entitlement

- **Keputusan konsep 1 Januari 2027:** Program adalah komposisi bebas; urutan top-down adalah prasyarat penyiapan data, bukan urutan runtime yang wajib linear. Definisi komponen dapat disiapkan sebelum enrollment dan memiliki instance/assignment dinamis per enrollment. Sidebar operasional mengikuti dependensi `Personal → Material Tool → Assessment Tool → Schedule Tool → Component Tool → Workspace → Monitor → Finance`; siklus dapat kembali ke tool terkait melalui trigger. Detail ada di [Program Cycle & Admin Navigation](./plans/2027-01-01-program-cycle-and-admin-navigation.md).
- **Kebijakan entitlement yang disepakati:** Termin 1 dibayar saat checkout; termin yang dibayar menambah entitlement/kuota. Overdue tidak mengunci ulang akses yang sudah terbuka; hanya entitlement masa depan yang belum diberikan tetap tertutup. Jatuh tempo berikutnya tetap berpatokan pada checkout dan tidak bergeser otomatis, tetapi Admin boleh mengubah tanggal tracker tertentu secara manual tanpa menggeser termin lain. Bypass tidak memenuhi syarat lunas sertifikat; semua termin harus `paid`.
- **Konfigurasi cicilan yang diperjelas:** Pembayaran penuh tetap tersedia. Admin Program menentukan jumlah termin, nominal tetap atau persentase per termin, aturan jatuh tempo, dan entitlement yang dibuka; Program tanpa Batch memakai konfigurasi Program, bukan skema 3 termin baku. Total cicilan boleh berbeda dari harga pelunasan dan harus ditampilkan terpisah. Detail implementasi minimum dan keputusan jatuh tempo yang masih terbuka ada di dokumen rujukan.
- [x] Rancang dan implementasikan lifecycle inti cicilan: plan fixed/persentase, harga checkout server-side, snapshot tracker, konfirmasi idempotent, bypass berizin, dan reschedule tanggal satu termin dengan audit; keterlambatan tidak menggeser termin lain.
- [x] Implementasikan entitlement per komponen/kuota sesi; term yang sudah dibayar atau di-bypass membuka aksesnya tanpa mencabut akses yang sudah terbuka. Program tanpa Batch memakai plan Program.
- [x] Blokir penerbitan/approval/validasi sertifikat sampai seluruh tracker berstatus `paid`; bypass tidak dianggap pelunasan.
- [ ] Verifikasi preview silabus/paywall katalog dan matriks checklist kelulusan Enrollment. Checkout sudah menampilkan pilihan bayar penuh/cicilan dan total plan.
- [x] Tambahkan test terarah untuk checkout, snapshot/provisioning, reschedule, gate komponen, dan sertifikat; [ ] lanjutkan cakupan retry/refund dan konflik state lintas enrollment.
- [x] Tambahkan migration additive/backfill snapshot tracker historis; [ ] jalankan migration pada database target hanya melalui prosedur rilis resmi.

Area utama: Program/Enrollment, order/payment, `ProgramAccess`, komponen/section, certificate, API/UI checkout dan Workspace.

#### 7. Validasi alur assessment 4-layer

- [ ] Uji alur terhubung dari context/question bank, review soal, blueprint/package, program/enrollment, attempt, proctoring, submit, hasil/IRT, sampai certificate.
- [x] Pastikan hanya soal yang berstatus approved dapat dipakai pada blueprint aktif.
- [x] Pastikan blueprint menyimpan daftar dan urutan soal terpilih pada create/update; regression test membuktikan urutan tersimpan.
- [x] Pastikan perubahan blueprint tidak menghapus jawaban/rujukan attempt historis; regression test mempertahankan question IDs pada `ExamAnswer`.
- [x] Verifikasi update blueprint rollback secara atomik saat kegagalan terjadi di tengah sinkronisasi section.
- [x] Audit scoring runtime; mode blueprint dan negative marking yang belum diterapkan ditandai deferred pada checklist Layer 2 lama.
- [x] Uji payload attempt multi-section: urutan section, pemetaan soal ke section, serta metadata jeda dan timer.
- [x] Smoke browser countdown intermission dengan API attempt tiruan: overlay tampil dan attempt otomatis berpindah ke soal section berikutnya setelah jeda.
- [x] Saat `randomize=true`, snapshot attempt memuat semua soal terpilih dan GET ulang mempertahankan urutannya.
- [x] Pastikan shuffle menghasilkan variasi urutan pada attempt baru, bukan hanya snapshot permutasi yang konsisten.
- [ ] Terapkan dan uji enforcement `section_timer_minutes` pada sesi aktif; saat ini nilainya dikirim API dan ditampilkan pada ringkasan paket, tetapi belum dipakai oleh halaman sesi.
- [ ] Pastikan penghitungan IRT/classical, drop/recalculate, audit trail, dan publish nilai resmi tidak mengubah hasil historis secara diam-diam; proses berat harus diuji untuk kebutuhan queue.
  - [x] Drop/recalculate memakai jawaban aktif `ExamAnswer` sebagai sumber canonical dan fallback `ExamItemResponse` untuk data lama; regression test membuktikan dua jalur serta pencatatan `IrtParameterLog`.
- [ ] Verifikasi enrollment, cicilan/drip lock, passing grade, dan syarat certificate sebelum nilai/sertifikat dipublikasikan.
- [ ] Tambahkan feature tests yang membuktikan alur utama dan state invalid; jangan menganggap semua milestone selesai berdasarkan checklist lama.
- [ ] Cocokkan spesifikasi CBT 15 November dengan implementasi saat ini; perbarui checklist lama hanya setelah bukti kode/test tersedia.

#### 8. Lengkapi ketahanan CBT offline dengan backend sebagai sumber kebenaran

- [x] Service worker dan IndexedDB answer queue sudah tercatat tersedia.
- [x] Server memvalidasi state attempt aktif/expired/submitted, revisi jawaban, replay, dan submit final.
- [x] Duplicate sync bersifat idempotent; user lain dan attempt expired ditolak saat baca/simpan/submit (feature tests).
- [ ] Buktikan pemulihan setelah browser restart saat offline dan ukur target sync dengan metrik nyata.
- [ ] Uji putus-sambung, tab duplikat, browser restart, stale cache, serta partial sync.
- [ ] Ukur target reconnect `<= 2 detik` dengan P95/P99 pada environment dan dataset yang dicatat.
- [ ] Jangan mengandalkan timestamp/HMAC sisi browser sebagai satu-satunya kontrol integritas.

#### 9. Selesaikan browser dan responsive smoke

- [ ] Jalankan aplikasi lokal dengan API/config test yang aman; gunakan browser Playwright yang tersedia pada environment.
- [ ] Periksa halaman publik, login, Workspace, dan jalur UI yang bergantung pada API.
- [ ] Uji ukuran 1440, 1024, 390, dan 360 px; catat route yang gagal karena server/API/data test belum tersedia.
- [ ] Catat console error, network/API failure, dan screenshot atau output smoke yang dapat direproduksi.
- [ ] Jangan menyimpulkan browser smoke lulus hanya dari build/type-check atau HTTP 200.

**Verifikasi terbatas Landing Layout (2 Januari):** dengan API dan SQLite sementara yang terisolasi, editor admin berhasil dibuka, perubahan blok tersimpan lewat API dan tampil pada beranda publik; console/Next tidak melaporkan error saat pemeriksaan akhir. Ini bukan browser/responsive smoke menyeluruh: ukuran viewport, login/Workspace, deployment, dan jalur UI lain tetap belum diverifikasi.

### P2 — Siklus fitur, operasi, dan maintainability

#### 10. Poin, Store Points, expiry, dan burn

- [x] Audit sumber reward (CBT, mission, referral, Store) dan saldo tersedia/tertahan/terpakai.
- [x] Sahkan aturan expiry, timezone, urutan konsumsi ledger, dan perlakuan poin reserved/spent/expired.
- [ ] Pastikan redemption, stok, order, dan burn berjalan atomik serta tidak membuat saldo negatif.
- [ ] Tambahkan expiry boundary test dan concurrency test; setiap expiry harus tercatat pada ledger/audit, bukan menghapus saldo diam-diam.
- [ ] Selaraskan UI Store Points, API, scheduler, dan kebijakan flash sale; fitur yang belum punya definisi bisnis tetap ditunda.

**Temuan audit poin:** reward aktif ditemukan untuk kelulusan CBT (50), kehadiran sesi (10), cashback order (5%), klaim mission, dan approval soal (nominal admin); hook reward referral tidak ditemukan. Wallet hanya menyimpan balance/total earned/total spent, tanpa saldo held; order Store berbayar poin/mixed langsung mendebit poin saat dibuat dan mengembalikannya saat refund dengan expiry lot asal. Pemeriksaan duplikasi lama berada sebelum lock wallet dan ledger tidak punya unique key.

**Keputusan expiry (2027-01-01):** kebijakan baru hanya berlaku untuk poin yang diperoleh setelah perubahan; pemakaian tetap FIFO; refund mempertahankan expiry asal; zona waktu expiry tetap UTC. Poin pesanan Store tetap didebit saat checkout dan direfund saat pembatalan/refund.

**Mitigasi duplikasi:** `PointService::earn()` kini memeriksa source key di dalam transaksi setelah wallet terkunci; regression test ditambahkan tetapi belum dijalankan. Klaim mission masih perlu diuji untuk memastikan EXP/progress tidak terduplikasi saat request paralel.

**Sinkronisasi UI/API:** menu Store Points sebelumnya mengizinkan `store-catalog.view`, sementara endpoint kebijakan memerlukan `store-points.view` atau izin manage. Gate menu disamakan, view Store Points dipetakan ke `ViewMap`, dan kontrak tes menutup izin serta pemetaan view. Tes kontrak frontend lulus setelah perubahan; audit expiry scheduler, transaksi, dan kebijakan Flash Sale tetap terbuka.

**Temuan checkout Store:** UI mengirim `manual` atau `duitku`, sedangkan API hanya menerima `points`, `cash`, atau `mixed`; tidak ditemukan integrasi pembayaran/callback Store di backend. Penyelarasan metode non-poin memerlukan keputusan scope pembayaran.

**Audit atomisitas:** create/cancel/refund Store memakai transaksi database dan lock order/produk/wallet; spend memvalidasi saldo di bawah lock wallet. Test yang ada mencakup FIFO/expiry dan refund/cancel, tetapi belum dijalankan; insufficient-balance rollback dan concurrency tetap perlu diverifikasi setelah database test terisolasi tersedia.

#### 11. Hold balance dan split kas

- [ ] Sahkan model ledger dan aturan settlement untuk saldo `available`, `hold`, dan `disbursed`; withdrawal baru dianggap terdebit saat approval sesuai kontrak yang dipilih.
- [ ] Tentukan formula, pemilik konfigurasi, pembulatan, waktu pengakuan, refund/reversal, serta branch/pusat untuk alokasi Honor Mentor, Operasional Cabang, dan Kas Pusat.
- [ ] Terapkan transisi hold/approve/reject/cancel secara atomik dan idempotent; uji retry, request bersamaan, saldo tidak cukup, serta settlement/reversal di PostgreSQL terisolasi.
- [ ] Cocokkan Finance UI, response/error API, laporan, invoice/slip, dan audit trail dengan ledger; tidak boleh ada pesan sukses tanpa operasi yang benar-benar tersimpan.

#### 12. Admin menus berstatus Partial/Planned

##### Daftar sidebar Admin aktual dan acceptance check

Urutan berikut berasal dari seeder sidebar Admin [`MenuSeeder.php`](../../apps/api/database/seeders/MenuSeeder.php)
dan harus tetap sinkron dengan API menu, frontend view map, permission, PRD, TODO, test, serta dokumentasi.
Status `Ready/Partial/Planned` pada daftar di bawah adalah status produk dari PRD; status tersebut
**bukan** status deploy atau bukti bahwa seluruh route sudah lolos release gate.

| Urutan | Menu utama | Sub-menu/sidebar aktual | Route | Status PRD | Pengecekan minimum |
| ---: | --- | --- | --- | --- | --- |
| 1 | Dashboard | Dashboard | `admin://view/dashboard` | 🟢 Ready | View map, guest/auth, permission route/page, data kosong/error, metrik tidak lintas cabang. |
| 2 | Personal | Role Permission; Branch; User; Mentor | `admin://view/roles`, `branches`, `users`, `mentors` | 🟢 Ready | Uji role/permission, branch scope, data pribadi, recruitment, suspend/impersonasi/relasi orang tua. |
| 3 | Material Tool | Learning Topic; Classification Support; Support for Learning Topic; Educational | `admin://view/materials-*` | 🟡/🔴 | Learning Topic menggunakan data CRUD aktual; gap hierarki/analitik dan ketiga menu lain memerlukan mini-PRD. |
| 4 | Assessment Tool | Context Bank; Question Bank | `admin://view/assessment-contexts`, `assessment-questions` | 🟢 Ready | Scope konten, review/status soal, permission view/manage, upload media, dan mutasi lintas cabang. |
| 5 | Schedule Tool | Available Time; Physical Room | `admin://view/schedule-available-time`, `schedule-physical-room` | 🟢 Ready | Strict overlap/branch, slot generator, kapasitas ruangan, guest/403, dan mutation lintas cabang. |
| 6 | Component Tool | Media Library; Assessment Blueprint; Certificate; Forum; Participant Rules; Schedule; Link | `admin://view/media-library`, `component-*`, `component-participants` | Ready/Partial | Verifikasi catalog/usage, entitlement, forum notification gap, R2/media, participant roster, QR/PIN/reschedule, dan link HTTPS. |
| 7 | Workspace | Component; Tag; Program; Enrollment | `admin://view/components`, `tags`, `programs`, `enrollments` | 🟢 Ready | Komposisi program, lifecycle, branch, cicilan/entitlement, grant/activate/suspend/restore/revoke/extend, dan certificate blocking. |
| 8 | Monitor | Live Proctoring; Assessment Sessions; Assessment Result; Assessment Analysis; Certificate Validation; Schedule Evaluation | `admin://view/monitor-*`, `monitor-certificate-validation`, `monitor-schedule-evaluations` | 🟢 Ready | Proctor event, sesi/kapasitas, nilai/respons, IRT/drop/recalculate, certificate approve/revoke/restore, attendance/R2, dan audit. |
| 9 | Finance | Voucher; Order; Invoice; Transaction; Hold Balances; Report; Rekening Pembayaran | `admin://view/finance-vouchers`, `finance-orders`, `finance-invoices`, `finance-transactions`, `finance-holds`, `finance-reports`, `checkout-payments` | Ready/Partial | Ledger/hold/split/refund/reversal, 401/403/branch, invoice, concurrent mutation, payment account, dan report PDF/period. |
| 10 | Landing Page | Content Page; Layout Page | `admin://view/cms-pages`, `landing-layout` | 🟢 Ready | Editor/API/public render, metadata SEO, block types, custom code isolation, permission khusus, responsive browser, dan deployment. |
| 11 | Store | E-Catalog; Point; Shipment | `admin://view/store-catalog`, `store-points`, `store-shipments` | Ready/Partial | Stok/point atomik, FIFO/expiry/refund, konvensi payment Store, shipment/resi, cancellation, concurrency, dan flash sale terpisah. |
| 12 | System | Menu Management; Appearance; Documentation; Telescope Monitoring | `admin://view/menus`, `colorpalette`, `documentation`, `/telescope` | Ready/Partial | Seeding/pohon menu, permission, drag-order/cache, theme, docs, Telescope production access, dan daftar route aktual. |
| 13 | Database | Data Manager; Backup & Restore | `admin://view/database-manager`, `database-backup` | 🟢/🟡 | View/execute permission terpisah, allowlist, audit, PostgreSQL/R2 isolated test, checksum, snapshot, restore, encryption-key recovery, dan runbook. |

**Checklist pengecekan menu:**

- [ ] Setiap root dan sub-menu sinkron dengan urutan/parent/order pada `MenuSeeder`, response `/api/v1/menus?layout=admin&section=sidebar`, dan test `AdminMenuDependencyOrderTest`.
- [ ] Setiap `admin://view/*` ada di frontend view map, view/route Admin, controller, permission, dan test `MenuSeederTest::test_admin_seeded_views_match_the_frontend_view_map`.
- [ ] Menu yang tidak memiliki permission tidak boleh menjadi satu-satunya kontrol akses: route API dan mutation tetap memiliki middleware/controller/Gate/Policy/Form Request.
- [ ] Guest tidak menerima menu protected; superadmin dan role berizin menerima hanya menu yang seharusnya; role negatif/owner/cabang asing memiliki test 401/403/200 yang eksplisit.
- [ ] `required_permission` dan label pada sidebar mencerminkan permission aktual; permission OR pada root tidak boleh memperluas mutasi pada sub-menu yang lebih sensitif.
- [ ] Root/menu yang tidak memiliki data atau belum mempunyai view terpetakan ditandai `Partial`/`Planned` di PRD/TODO/backlog dan tidak disebut Ready hanya karena route/page kosong ada.
- [ ] Uji desktop dan mobile 1440, 1024, 390, dan 360 px; catat klik menu, route internal, data/loading/empty/error, console, network/API failure, dan bukti reproduktif.
- [ ] Pembaruan menu mencakup seeder/observer/cache, migration sinkronisasi bila permission berubah, test seeding, test visibility, view map, PRD/TODO, inventory, dan dokumentasi user/developer.
- [ ] Sebelum rilis, jalankan menu smoke pada environment terisolasi dan cocokkan hasil aktual dengan tabel PRD/TODO; hasil tidak boleh memakai klaim `Ready` sebagai substitusi test/permission/deployment.
- [ ] Menu Partial/Planned yang membutuhkan kebijakan produk (`Forum`, `Learning Topic`, `Classification`, `Topic Support`, `Educational`, `Voucher`, `Gamification`, `Telescope`, `Documentation`) dibuat mini-PRD/acceptance criteria sebelum implementasi baru.

- [ ] Perbarui matriks menu berdasarkan route, permission, controller, UI, dan test aktual.
- [x] Catat keputusan desain dan mini-PRD Layout Page, lalu implementasikan composer beranda yang dapat mengatur hero, fitur, galeri program otomatis/terfilter/manual, Content Page, banner, konten 1–2 kolom, custom code terisolasi, announcement bar, popup, branding, dan footer.
- [x] Verifikasi lokal alur Layout Page editor → API → beranda publik; API dan web contract tests lulus. Implementasi sudah dipush ke branch `roni`; deployment belum diverifikasi.
- [ ] Buat mini-PRD dan acceptance criteria untuk gap menu lain sebelum memperluas implementasinya: otomatisasi Forum Link/notifikasi, hierarki dan analitik Learning Topic, Classification Support, Topic Support, Educational Content, Voucher Discount, serta menu Planned lainnya.
- [x] Rekonsiliasi [TODO AMS Admin Menus](./plans/TODO-ams-admin-menus.md): Landing Layout dan Backup & Restore dicatat sebagai tersedia lokal, dengan batas verifikasi deployment/PostgreSQL/R2 tetap eksplisit.
- [ ] Pertahankan Participant Rules sebagai implemented lokal; migration deployment dan verifikasi operasional tetap gate rilis.
- [ ] Pertahankan fitur monorepo-only yang masih digunakan; jangan menimpa dengan export UI/mock.

**Bukti verifikasi Layout Page (2 Januari):** `PublicLandingContentTest.php` lulus **14 test / 86 assertions**, `program-contract.test.mjs` lulus **32 test**, dan production build web lulus. Pemeriksaan browser lokal membuktikan perubahan headline tersimpan dan dirender di halaman publik. Database/browser uji telah dibersihkan; hasil ini tidak membuktikan deployment atau kesiapan seluruh fitur Landing Page pada situs ter-deploy.

#### 13. Database Manager dan Backup & Restore

- [x] Database Manager memiliki route/permission terpisah untuk view dan execute; aksi allowlisted serta kegagalannya dicatat. Test SQLite lokal tersedia, validasi PostgreSQL tetap mengikuti gate environment.
- [x] Backup & Restore memiliki metadata/index, dump PostgreSQL terenkripsi untuk disk privat R2, checksum dan arsip diverifikasi sebelum unduhan/restore, snapshot pra-restore, restore satu transaksi, penghapusan manual, dan audit.
- [x] Transfer CSV Users/Branches membatasi permission dan kolom, melakukan preview sebelum apply, menolak identitas/isi yang berubah, dan tidak mengubah password/PIN/role/token user.
- [x] Halaman admin, menu, client API typed, konfirmasi aksi, dan panduan API/user/developer telah ditambahkan.
- [ ] Validasi backup/restore langsung pada PostgreSQL terisolasi dengan R2 privat, pemulihan kunci enkripsi, dan runbook sebelum dinyatakan siap rilis. Tidak dilakukan ke production/deployment dalam task ini.

**Progress Database Manager dan Backup & Restore (2 Januari):** Data Manager menjalankan aksi PostgreSQL allowlisted dan mencatat hasil; cache diinvalidasi terarah agar OTP/token proctoring tidak ikut terhapus. Backup hanya menandai arsip verified setelah read-back checksum dan validasi arsip PostgreSQL; restore membuat pre-restore snapshot dan berjalan single-transaction. Tes lokal menggunakan SQLite dan runner/mock. PostgreSQL/R2 nyata, pemulihan kunci, dan deployment belum diuji; fitur belum dinyatakan siap disaster recovery.

#### 14. CI, pemeliharaan, dokumentasi, dan metrik

- [ ] Pastikan CI menjalankan suite Laravel, TypeScript, dan frontend contract test pada setiap perubahan yang relevan.
- [ ] Untuk fitur baru, sertakan migration/model dan audit trail sesuai standar database proyek, permission/ownership test, spesifikasi API/OpenAPI, serta panduan pengguna dan pengembang yang terkait.
- [ ] Refactor master seeder hanya setelah baseline data dan regression/E2E test tersedia; seed harus idempotent dan tidak merusak data lokal yang dipakai.
- [ ] Modularisasi `apps/web/src/lib/api.ts` hanya setelah baseline contract test tersedia; pertahankan ekspor API yang kompatibel.
- [ ] Tinjau cleanup file/dependency satu per satu sebelum menghapus; jangan hapus file lokal atau konfigurasi tanpa memastikan pemakaiannya.
- [ ] Ukur KPI PRD (admin navigation, dataset 10.000 entitas, IRT 1.000×100, proctoring latency, sync offline, dashboard PostgreSQL) dengan environment/dataset/warm-up yang terdokumentasi; catat hasil aktual dan batas yang belum tercapai.
- [ ] Perbarui API, developer/user guides, inventory, dan PRD status sesudah perilaku benar-benar diverifikasi.
- [x] Gunakan relative links dalam dokumentasi; hapus path lokal Windows/drive yang tidak bisa dibuka anggota tim lain.

**Progress P2 dokumentasi:** 155 tautan dengan target yang tersedia sudah diubah menjadi path relatif dan divalidasi. Referensi UI Wireframe yang targetnya tidak ada di repo diubah menjadi label teks, bukan tautan mati. Pada 2 Januari status Layout Page di PRD diperbarui berdasarkan verifikasi lokal; deployment tetap belum diverifikasi.

## Gate sebelum menyatakan siap rilis

- [ ] P0 route permissions, ownership, dan data sensitif memiliki test yang lulus.
- [ ] Race tests dijalankan pada PostgreSQL test yang terisolasi.
- [ ] Full backend suite, frontend contract test, type-check, dan build dijalankan dengan hasil aktual dicatat.
- [ ] Migration deployment ditinjau dan dijalankan melalui prosedur deployment resmi, bukan dari task lokal.
- [ ] Browser/responsive smoke dan payload UI/API utama diverifikasi.
- [ ] TODO, inventory, PRD, dan panduan pengguna/pengembang tidak mengklaim fitur/deployment yang belum dibuktikan.

## Rencana eksekusi berikutnya

Urutan aktif dan gate eksekusi dirangkum pada bagian **Rangkuman eksekusi 2 Januari 2027**
di atas. Batch harus dijalankan berurutan: P0 → lifecycle/booking/jadwal → CBT end-to-end/offline →
browser dan operasi → P2 finance/point/menu.

Task dokumentasi ini belum menjalankan migration, perubahan kode, test runtime, restore, backup,
atau operasi deployment. Bukti yang belum tersedia tetap terbuka dan tidak boleh dipromosikan
menjadi status Ready atau selesai rilis.
