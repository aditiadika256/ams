# Roni-002 - Analisis Keseluruhan dan Rencana Pengerjaan

Tanggal analisis: 2026-12-23 UTC+08

## 1. Ringkasan repository

Repository ini adalah monorepo dua aplikasi:

| Area | Teknologi | Bukti utama |
|---|---|---|
| API | Laravel 11, PHP 8.2+, PostgreSQL | `apps/api`, `composer.json`, route `/api/v1` |
| Web | Next.js 16, React 19, TypeScript | `apps/web`, `package.json` |
| Infrastruktur | PostgreSQL lokal untuk setup pengguna; konfigurasi Docker Compose juga tersedia di repository tetapi tidak digunakan | `ops/docker-compose.yml` |
| Database UI | DBeaver direkomendasikan pada setup lokal | Direkomendasikan, bukan dependency aplikasi |
| Sumber kode | GitHub | Remote origin `roniyansyah/ams-23-des` |

Ukuran repository yang terukur saat analisis sekitar 24 MB tanpa `vendor` dan `node_modules`. Dependensi backend maupun frontend belum terpasang.

## 2. Cakupan kode yang teridentifikasi

Perhitungan statis pada workspace saat ini:

- API PHP: 396 file di `app`, `routes`, dan `database`.
- Test API: 48 file, terdiri dari Feature, Unit, dan Postgres.
- Web TypeScript/TSX: 175 file di `src`.
- Halaman App Router: 32 halaman.
- Satu kontrak test Node untuk web: `tests/program-contract.test.mjs`.

Modul yang teridentifikasi dari dokumen dan struktur kode:

- Autentikasi, RBAC, multi-cabang, dan branch scope.
- Program modular, katalog, enrollment, dan workspace.
- CBT 5 jenis soal, paket ujian, sesi, autosave, dan submit.
- Keuangan, order, payment callback, wallet, withdrawal, dan store.
- Jadwal, sesi, kehadiran, honor mentor, dan cicilan.
- Gamifikasi, poin, sertifikat, aset media, dan notifikasi.
- Admin konsolidasi, assessment, proctoring, physical rooms, dan analytics.

## 3. Pengerjaan yang sudah dilakukan

Berdasarkan status Git dan dokumen:

- [x] Struktur monorepo Laravel + Next.js tersedia.
- [x] Konfigurasi Docker Compose untuk PostgreSQL, Redis, API, Web, MinIO, Adminer, queue, dan Nginx tersedia di repository; konfigurasi tersebut tidak menjadi metode setup yang digunakan.
- [x] Kontrak backend utama mendasarkan entitlement pada `ProgramAccess`.
- [x] Kontrak workspace siswa menggunakan `ProgramAccess`, bukan Order.
- [x] Suite API Pest/PHPUnit tersedia.
- [x] Test PostgreSQL terpisah tersedia untuk race/lock.
- [x] Test kontrak web tersedia untuk membantu verifikasi kontrak Program.
- [x] Dokumentasi setup, API, deployment, database, workspace, dan modul tersedia luas.
- [x] Worktree bersih pada analisis terakhir.
- [x] Branch saat ini `main`, sinkron dengan `origin/main`.
- [x] Commit terbaru: `ca2feaf` - `hapus file`.

Daftar to-do lama menyatakan Tahap 1 sampai 6 sudah selesai. Namun status tersebut harus dipandang sebagai laporan implementasi/dokumen, bukan bukti bahwa seluruh build dan test saat ini lulus.

## 4. Pengerjaan yang belum dilakukan atau belum terverifikasi

### Wajib sebelum pengujian

- [x] Pastikan PHP 8.2+, ekstensi PHP, Composer, Node.js 20.9+, PostgreSQL, Git, VS Code, dan dependency sudah tersedia di workspace.
- [x] Unduh dependency Composer dan npm.
- [x] Buat `apps/api/.env`.
- [x] Buat `apps/web/.env.local` untuk konfigurasi runtime lokal.
- [x] Buat database development PostgreSQL lokal dan jalankan migrasi.
- [x] Jalankan seeder; masalah enum CBT dan panjang permission menu telah diperbaiki.
- [ ] Jalankan health check API dan web.
- [ ] Sambungkan DBeaver dan verifikasi skema/database.

### Verifikasi kode

- [ ] Jalankan `composer test` penuh.
- [ ] Jalankan test PostgreSQL khusus pada database test.
- [ ] Jalankan `npm run test:program-contract`.
- [x] Jalankan `npm exec tsc -- --noEmit`.
- [ ] Jalankan `npm run build`.
- [ ] Jalankan lint bila script tersedia, atau jalankan `npx eslint` dengan scope yang tepat.
- [ ] Jalankan smoke test browser untuk login, katalog, workspace, admin, dan ujian.

### Isu atau celah yang perlu ditindaklanjuti

- [ ] Pastikan konfigurasi environment lokal konsisten dengan `apps/api/.env.example`.
- [ ] Nonaktifkan Telescope pada pengujian ringan untuk mengurangi penggunaan database/storage.
- [ ] Verifikasi DBeaver tidak dimulai dengan data produksi.
- [ ] Audit hardcoded passing grade `60` pada analytics; `exam_packages` belum memiliki `passing_grade`.
- [ ] Tutup ketidaksesuaian dokumentasi setup lama yang menyebut Next.js 14 atau URL clone lama.
- [ ] Sinkronkan antara `docs/to-do-list.md` yang menyatakan 100% dan dokumen checklist admin yang masih berstatus menunggu di bagian header meski task dicentang.
- [ ] Tambahkan atau perbaiki `apps/web/.env.example` agar setup tidak bergantung pada pengetahuan tersembunyi.
- [ ] Pastikan setiap perubahan masa depan menyertakan test yang terkait.
- [ ] Jalankan pemeriksaan dependency/security dengan ruang disk dan waktu yang cukup.
- [ ] Perbaiki dua kegagalan kontrak frontend yang berkaitan dengan komponen action dan sandbox/storage workspace.

## 5. Hasil pengecekan yang sudah dilakukan

### Pembaruan hasil pengembangan 2026-12-24

- [x] Dependency `apps/api/vendor` dan `apps/web/node_modules` tersedia pada workspace.
- [x] `apps/api/.env` terpasang untuk PostgreSQL lokal `127.0.0.1:5432`.
- [x] `apps/web/.env.example` ditambahkan untuk setup native.
- [x] Migrasi dan seeder lengkap berhasil dijalankan pada database PostgreSQL development `edutech`.
- [x] Error legacy `mcq` pada `CbtSeeder` diperbaiki dengan `QuestionType::SingleChoice`.
- [x] Error array answer pada `QuestionScorer` diperbaiki dan dilindungi unit test.
- [x] Kesalahan panjang `required_permission` pada menu diperbaiki menjadi 255 karakter beserta migrasi upgrade.
- [x] Test CbtSeeder, CBT scorer, ProgramProgress, dan MenuSeeder lulus.
- [x] Type-check TypeScript frontend lulus.
- [x] Route API v1 berhasil didaftarkan dan dapat ditampilkan.
- [ ] `npm run test:program-contract` masih memiliki dua kegagalan UI kontrak.
- [ ] DBeaver belum diverifikasi pada sesi ini.
- [x] Pemetaan flow lintas UI dan backend telah dibuat di `roni-005-flow.md`.
- [x] Rancangan audit sinkronisasi telah dibuat di `roni-006-rancangan.md`.
- [ ] Perbaiki OTP/forgot-password, checkout batch, timer CBT, dan kontrak UI sesuai prioritas.

### Pemeriksaan tanpa dependency

- Worktree Git bersih.
- Branch `main` sinkron dengan remote origin pada saat analisis.
- Tidak ada `vendor` pada `apps/api`.
- Tidak ada `node_modules` pada `apps/web`.
- Konfigurasi Compose, package manifest, README setup, dan route test dapat dibaca; setup yang diminta memakai service native, bukan Docker.
- Komposisi test backend memiliki 48 file.
- Dokumen memiliki beberapa referensi Windows absolut dan URL clone lama yang bukan sumber Linux saat ini.

### Pemeriksaan yang belum dijalankan

Belum ada hasil build, lint, atau test dari pemeriksaan ini karena dependency belum terpasang dan tidak ada instalasi terverifikasi pada lingkungan saat ini. Karena itu, status berikut tidak boleh dianggap lulus:

- Backend Pest/PHPUnit.
- PostgreSQL lock/concurrency test.
- TypeScript type-check.
- Next.js production build.
- Browser E2E.
- Laravel migration/seeder.

## 6. Rencana kerja prioritas

Urutan terpendek yang direkomendasikan:

1. Pasang kebutuhan native: PHP/ekstensi, Composer, Node.js/npm, PostgreSQL, dan DBeaver.
2. Jalankan PostgreSQL lokal; Redis hanya diperlukan bila fitur yang diuji membutuhkannya.
3. Buat database development dan jalankan migration + seeder.
4. Verifikasi koneksi DBeaver.
5. Jalankan API dan Web sebagai proses lokal.
6. Jalankan smoke test web/API.
7. Jalankan test backend SQLite.
8. Jalankan test kontrak dan type-check frontend.
9. Jalankan build frontend dan test PostgreSQL khusus.
10. Baru tangani celah implementasi atau TODO berdasarkan hasil nyata.

## 7. Urutan verifikasi minimum sebelum fitur dianggap siap

- [x] Migrasi dan seeder berhasil pada PostgreSQL development.
- [ ] Tidak ada error startup pada API dan web.
- [ ] Endpoint autentikasi dan program dapat digunakan.
- [ ] Workspace dapat menampilkan akses.
- [ ] CBT dapat dimulai dan jawaban dapat disubmit.
- [ ] Checkout/payment webhook hanya diuji pada sandbox/test secret.
- [ ] DBeaver menunjukkan tabel yang diharapkan.
- [ ] Test backend penuh dan kontrak frontend utama lulus.
- [ ] Build web selesai.
- [ ] Perubahan diverifikasi tanpa mengubah database produksi.

## 8. Pembagian area belum divalidasi

| Area | Status implementasi indikatif | Status verifikasi |
|---|---|---|
| Program/catalog/workspace | Tampak tersedia | Belum dijalankan |
| CBT dan scoring | Tampak tersedia | Belum dijalankan |
| Wallet/store/finance | Tampak tersedia | Belum dijalankan |
| Multi-branch isolation | Test tersedia | Belum dijalankan |
| Concurrency/locking | Test PostgreSQL tersedia | Belum dijalankan |
| Mentor/proctoring/analytics | Modul tersedia indikatif | Belum dijalankan |
| Production/deployment | Dokumentasi tersedia | Belum divalidasi |

## 9. Batasan analisis

Analisis ini bersifat statis dan mengacu pada snapshot workspace serta dokumen saat diperiksa. Ia tidak membuktikan bahwa runtime, migration, build, test, atau service eksternal berfungsi. Prosedur setup yang dituju adalah instalasi native Linux Mint tanpa Docker. Keputusan feature-complete seharusnya memakai bukti terminal/build terakhir, bukan centang dokumen saja.
