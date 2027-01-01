# Backlog Perbaikan AMS — 31 Desember 2026

Dokumen ini menggantikan backlog perbaikan sebelumnya dan menggabungkan:

- status historis dan area produk dari [Master To-Do List](./to-do-list.md);
- prioritas keamanan, integritas data, kontrak API, dan kesiapan rilis dari backlog sebelumnya;
- rangkuman analisis flow bisnis, gap Admin, dan usulan flow final yang sebelumnya dipisah dalam tiga dokumen;
- hasil verifikasi yang dicatat pada [Frontend Sync Inventory](./frontend-sync-inventory.md) dan [Frontend-to-Laravel Migration Plan](./plans/2026-12-29-frontend-laravel-migration.md).

## Aturan membaca status

- **Selesai lokal** berarti ada implementasi dan hasil test lokal yang tercatat; bukan bukti deploy atau validasi terhadap database produksi.
- **Terbuka** berarti belum ada bukti verifikasi memadai, meskipun route atau UI sudah ada.
- **Ditunda** berarti membutuhkan keputusan produk, lingkungan deployment, atau pekerjaan lintas tim.
- Checklist historis pada `to-do-list.md` tidak menjadi tanda bahwa seluruh kriteria keamanan, performa, dan rilis saat ini sudah terpenuhi.
- Jangan menjalankan migration, backup, restore, atau perintah destruktif pada database deployment/produksi tanpa target aman dan persetujuan eksplisit.

## Ringkasan perbandingan dokumen

| Sumber | Yang dipertahankan | Koreksi pada backlog ini |
| --- | --- | --- |
| `to-do-list.md` (21 September) | Peta domain dan klaim implementasi tahap 1–6 sebagai catatan historis. | Status 100% pada checklist lama bukan sign-off produksi; pemeriksaan runtime, route, ownership, dan race masih perlu dibuktikan. |
| Backlog perbaikan sebelumnya | Prioritas P0 keamanan/data, P1 integritas alur, lalu P2 fitur dan maintainability. | Klaim teknis yang sudah berubah tidak diulang sebagai fakta terkini; itemnya ditandai sesuai bukti terbaru. |
| Rencana migrasi 29 Desember dan inventory | Migration lokal, test PostgreSQL, suite backend, booking, admin payload, browser smoke. | Memisahkan pekerjaan yang sudah diverifikasi lokal dari yang masih terbuka atau hanya menunggu deployment. |
| TODO menu admin | Menu `Ready`, `Partial`, dan `Planned`, termasuk participant rules dan database manager. | Menu `Ready` tetap perlu dinilai berdasarkan route/permission dan kontrak aktif; fitur backup/restore nyata tetap ditunda. |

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

#### 1. Tutup dan uji otorisasi endpoint administratif

- [x] Audit route admin physical rooms, mentor applications, transaksi, withdrawal, dan endpoint lain yang didokumentasikan sebagai administratif.
- [ ] Verifikasi boundary halaman `/admin`: menu/view frontend hanya UX, sedangkan semua data dan mutation harus ditolak backend untuk user tanpa permission.
- [ ] Pastikan setiap mutation memakai permission yang tepat dan ada pemeriksaan otorisasi di controller/policy bila sesuai pola modul.
- [ ] Tambahkan feature test untuk user tanpa izin, role yang berwenang, serta akses lintas cabang/ownership.
- [x] Batasi daftar, pembuatan, perubahan, dan penghapusan physical room ke cabang pengguna; role global yang disepakati tetap dapat mengakses lintas cabang.
- [ ] Pastikan branch scope konsisten untuk program, batch, room, order, access, finance, mentor, dan laporan; branch role/menu tidak cukup sebagai bukti isolasi.
- [ ] Hapus atau lindungi route duplikat; cocokkan path, middleware, dan perilaku dengan kontrak API.
- [ ] Sinkronkan dokumentasi API dan matriks menu admin dengan hasil aktual.

Area utama: `apps/api/routes/api.php`, controller Finance/Learning/Admin, `RolesSeeder`, test otorisasi, dan `docs/api/`.

**Audit route Admin (1 Januari):** review permission route dan pemeriksaan controller pada physical rooms, mentor applications, transaksi, withdrawal, serta endpoint Admin terkait menemukan satu bypass: `manage_learning_content` juga memberi mentor akses membaca dan mengubah lamaran hingga merekrut pelamar. Alternatif permission itu dihapus dari route recruitment; regression test kini memastikan `mentor_utama` dan `mentor_harian` ditolak untuk list/detail/hiring, sementara izin recruitment khusus tetap dapat mengakses pipeline. Audit branch scope lintas domain, seluruh mutation, dan verifikasi PostgreSQL tetap terbuka.

**Progress 31 Desember:** route ruang fisik dan daftar branch kini memakai permission yang tersedia; transaksi umum, invoice, approval transaksi, withdrawal, wallet holds, dan pencatatan kehadiran Admin kini memiliki batas akses eksplisit. Akses konsolidasi global dibatasi ke role superadmin. Endpoint `/admin/mentor-options` tidak memakai permission middleware route-level, tetapi controller memeriksa `mentor-assignment.manage`; test 401/403 dan role `admin_operasional` kini mengunci kontrak tersebut. Route batch/session Admin juga mengandalkan pemeriksaan di controller dan Form Request; guest/member kini diuji tertolak untuk operasi baca/tulis, sementara test delivery yang ada mencakup akses berizin dan ownership nested resource. Sesuai keputusan pengguna, hanya `superadmin`, `super_admin`, dan `direktur` yang melewati `BranchScope`; pengguna non-global dengan `branch_id` hanya melihat cabangnya, sedangkan pengguna tanpa cabang hanya melihat record tanpa cabang agar akses ke data miliknya tetap tersedia. Regression tests juga menolak akses wallet hold bagi role yang hanya dapat melihat analytics. Ini belum menutup seluruh audit route Admin atau penerapan branch scope pada semua domain; migration permission transaksi baru belum diterapkan di environment deployment.

**Progress lanjutan:** controller physical room kini membatasi list dan CRUD ke branch pengguna, serta menolak pindah branch melalui create/update bagi role non-global; director tetap dapat melihat semua branch. Feature test mencakup filter branch asing, create branch sendiri, upaya create ke branch lain, update/delete lintas cabang, dan akses director. Audit branch scope di domain lain serta kebijakan perubahan `branch_id` lewat profil masih terbuka.

#### 2. Selesaikan audit permission assessment dan batas data siswa

- [x] `Question` menyembunyikan `answer_key` secara default; endpoint admin dapat menampilkannya secara eksplisit.
- [x] Uji respons siswa pada jalur exam untuk memastikan tidak ada `answer_key`, explanation, atau metadata bank soal yang tidak semestinya; attempt lintas user ditolak sebelum autosave, submit, atau result.
- [x] Audit permission per route untuk assessment contexts, questions, blueprints, assessment sessions, roster, proctor assignment, token, reports, analysis, dan results.
- [x] Tambahkan test 401/403 dan role positif/negatif untuk siswa, mentor, operator, admin akademik, dan proctor pada session, roster, token, serta live proctor routes.
- [ ] Verifikasi akses lintas cabang untuk assessment dan tetapkan scope yang sesuai keputusan branch authority.
- [x] Pastikan route assessment session/roster/token dan live proctor memiliki permission route-level; endpoint exam attempt memvalidasi kepemilikan sebelum autosave.

Area utama: `apps/api/routes/api.php`, `QuestionController`, `AssessmentSessionController`, `AssessmentReportController`, `LiveProctorController`, `ItemAnalysisController`, dan `QuestionAnswerKeySecurityTest`.

**Progress 31 Desember:** permission CRUD Assessment Context kini dibedakan per aksi; sesi assessment, roster, penugasan proctor, token, dan live proctor kini memiliki permission route-level. Regression tests memastikan siswa tanpa izin tertolak, payload soal ujian tidak menyertakan `answer_key`, explanation, atau metadata bank/context, dan siswa lain tidak dapat membaca/autosave/submit/result attempt milik orang lain. Matrix role API yang memakai role guard `web` dan `sanctum` kini menguji 401 untuk guest; 403 untuk student, mentor, dan admin akademik pada operasi monitoring; serta akses read/manage yang sesuai untuk admin operasional dan proctor. Autosave juga tidak lagi memvalidasi keberadaan question sebelum memastikan kepemilikan attempt. Audit branch scope/ownership serta verifikasi seluruh endpoint dan role pada PostgreSQL masih terbuka.

#### 3. Lengkapi guard state dan race pada keuangan

- [x] Withdrawal wallet dan refund Store memiliki regression/concurrency coverage lokal yang tercatat.
- [x] Refund Store memeriksa ulang status setelah memperoleh row lock.
- [x] Uji bahwa pembayaran order menggunakan wallet tidak dapat mendebit dua kali pada request bersamaan atau retry.
- [x] Wajibkan verifikasi kredensial lama sebelum mengganti PIN yang sudah disetel; uji lockout counter secara concurrent.
- [x] Pastikan approval/rejection transaksi memvalidasi `related_type` sebelum mengubah order.
- [ ] Periksa ulang status dan ownership di dalam transaksi/row lock untuk semua state transition sensitif.
- [ ] Pertahankan error domain 409/422 yang konsisten dan dokumentasikan idempotency.

Area utama: `WalletService`, `WalletController`, `TransactionController`, order/store controllers, dan test Finance/PostgreSQL.

**Progress batch keuangan:** pembayaran wallet kini hanya dapat mendebit order milik pengguna yang masih `pending`; penguncian order mencegah debit ganda saat retry/permintaan bersamaan. PIN yang sudah terpasang hanya dapat diganti dengan PIN lama yang benar, dan pencatatan percobaan salah memakai row lock. Approval/rejection hanya mengubah order jika `related_type` benar-benar `Order`, serta mengunci order terkait sebelum perubahan. Kontrak API diperbarui di [Wallet PIN & Payments](./api/wallet-transactions.md). Feature tests dan suite concurrency PostgreSQL terisolasi lulus; audit transisi state/ownership finansial yang lebih luas tetap terbuka.

#### 4. Tutup regresi query dan kontrak response finansial

- [x] Perbaikan query Dashboard yang diketahui memakai kolom `orders.total` dan status Program `PUBLISHED` tercatat pada perubahan sebelumnya.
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
- [ ] Verifikasi apakah endpoint `/workspace/schedules` dan mentor available-time CRUD diperlukan oleh UI aktif; tandai deferred bila belum menjadi requirement.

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

#### 6. Validasi alur assessment 4-layer

- [ ] Uji alur terhubung dari context/question bank, review soal, blueprint/package, program/enrollment, attempt, proctoring, submit, hasil/IRT, sampai certificate.
- [ ] Pastikan hanya soal yang berstatus approved dapat dipakai pada blueprint aktif.
- [ ] Pastikan update blueprint atomik dan tidak menghapus referensi/riwayat sesi.
- [ ] Verifikasi enrollment, cicilan/drip lock, passing grade, dan syarat certificate sebelum nilai/sertifikat dipublikasikan.
- [ ] Tambahkan feature tests yang membuktikan alur utama dan state invalid; jangan menganggap semua milestone selesai berdasarkan checklist lama.
- [ ] Cocokkan spesifikasi CBT 15 November dengan implementasi saat ini; perbarui checklist lama hanya setelah bukti kode/test tersedia.

#### 7. Lengkapi ketahanan CBT offline dengan backend sebagai sumber kebenaran

- [x] Service worker dan IndexedDB answer queue sudah tercatat tersedia.
- [ ] Tetapkan aturan server untuk attempt aktif/expired/submitted, revisi jawaban, replay, dan submit final.
- [ ] Buktikan duplicate sync idempotent dan attempt user lain/expired tidak dapat menerima jawaban.
- [ ] Uji putus-sambung, tab duplikat, browser restart, stale cache, serta partial sync.
- [ ] Ukur target reconnect `<= 2 detik` dengan P95/P99 pada environment dan dataset yang dicatat.
- [ ] Jangan mengandalkan timestamp/HMAC sisi browser sebagai satu-satunya kontrol integritas.

#### 8. Selesaikan browser dan responsive smoke

- [ ] Jalankan aplikasi lokal dengan API/config test yang aman; gunakan browser Playwright yang tersedia pada environment.
- [ ] Periksa halaman publik, login, Workspace, dan jalur UI yang bergantung pada API.
- [ ] Uji ukuran 1440, 1024, 390, dan 360 px; catat route yang gagal karena server/API/data test belum tersedia.
- [ ] Catat console error, network/API failure, dan screenshot atau output smoke yang dapat direproduksi.
- [ ] Jangan menyimpulkan browser smoke lulus hanya dari build/type-check atau HTTP 200.

### P2 — Siklus fitur, operasi, dan maintainability

#### 9. Poin, Store Points, expiry, dan burn

- [ ] Audit sumber reward (CBT, mission, referral, Store) dan saldo tersedia/tertahan/terpakai.
- [ ] Sahkan aturan expiry, timezone, urutan konsumsi ledger, dan perlakuan poin reserved/spent/expired.
- [ ] Pastikan redemption, stok, order, dan burn berjalan atomik serta tidak membuat saldo negatif.
- [ ] Tambahkan expiry boundary test dan concurrency test; setiap expiry harus tercatat pada ledger/audit, bukan menghapus saldo diam-diam.
- [ ] Selaraskan UI Store Points, API, scheduler, dan kebijakan flash sale; fitur yang belum punya definisi bisnis tetap ditunda.

#### 10. Admin menus berstatus Partial/Planned

- [ ] Perbarui matriks menu berdasarkan route, permission, controller, UI, dan test aktual.
- [ ] Buat mini-PRD sebelum membangun Landing Layout, Forum Link, learning taxonomy/content, Voucher Discount, atau menu Planned lainnya.
- [ ] Pertahankan Participant Rules sebagai implemented lokal; migration deployment dan verifikasi operasional tetap gate rilis.
- [ ] Pertahankan fitur monorepo-only yang masih digunakan; jangan menimpa dengan export UI/mock.

#### 11. Database Manager dan backup/restore

- [ ] Verifikasi dengan route/test bahwa Database Manager dilindungi permission dan aksi stub tidak lagi memberi pesan sukses palsu; catatan backlog 29 Desember menyebut rute dipindahkan/dibatasi, tetapi perlu dibuktikan ulang.
- [ ] Jangan menyatakan backup/restore siap sebelum ada storage, enkripsi, retensi, approval, audit, checksum, dan test restore di environment terisolasi.
- [ ] Tentukan tooling dan prosedur recovery serta larangan restore ke production tanpa approval.

#### 12. CI, pemeliharaan, dokumentasi, dan metrik

- [ ] Pastikan CI menjalankan suite Laravel, TypeScript, dan frontend contract test pada setiap perubahan yang relevan.
- [ ] Modularisasi `apps/web/src/lib/api.ts` hanya setelah baseline contract test tersedia; pertahankan ekspor API yang kompatibel.
- [ ] Tinjau cleanup file/dependency satu per satu sebelum menghapus; jangan hapus file lokal atau konfigurasi tanpa memastikan pemakaiannya.
- [ ] Ukur KPI PRD (admin navigation, dataset 10.000 entitas, IRT 1.000×100, proctoring latency, dashboard PostgreSQL) dengan environment/dataset/warm-up yang terdokumentasi.
- [ ] Perbarui API, developer/user guides, inventory, dan PRD status sesudah perilaku benar-benar diverifikasi.
- [ ] Gunakan relative links dalam dokumentasi; hapus path lokal Windows/drive yang tidak bisa dibuka anggota tim lain.

## Gate sebelum menyatakan siap rilis

- [ ] P0 route permissions, ownership, dan data sensitif memiliki test yang lulus.
- [ ] Race tests dijalankan pada PostgreSQL test yang terisolasi.
- [ ] Full backend suite, frontend contract test, type-check, dan build dijalankan dengan hasil aktual dicatat.
- [ ] Migration deployment ditinjau dan dijalankan melalui prosedur deployment resmi, bukan dari task lokal.
- [ ] Browser/responsive smoke dan payload UI/API utama diverifikasi.
- [ ] TODO, inventory, PRD, dan panduan pengguna/pengembang tidak mengklaim fitur/deployment yang belum dibuktikan.

## Rencana eksekusi berikutnya

1. **Berikutnya: P0 permission dan ownership audit** untuk route Admin/assessment, termasuk endpoint session/roster/token serta akses lintas cabang; tambahkan test role negatif/positif. Jangan menganggap `ProtectedRoute` atau menu sidebar sebagai kontrol keamanan.
2. **Lalu: P1 booking contract**—samakan payload create dan response quota dengan UI, uji student/mentor/admin ownership, lalu amankan state transition dengan transaction/row lock dan PostgreSQL race tests.
3. [x] **Pertahankan kontrak batch checkout** dari redirect sampai payload order, serta gunakan harga batch yang dipilih pada checkout.
4. **Tutup keputusan produk** tentang canonical participant/role, branch authority, lifecycle program/access, dampak refund/archive, dan source of truth jadwal sebelum membuat branch CRUD/cockpit.
5. Jalankan browser/responsive smoke; sesudah P0 stabil, lanjutkan alur CBT end-to-end dan item P2 yang sudah punya acceptance criteria.
