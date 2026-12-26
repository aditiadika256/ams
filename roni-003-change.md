# Roni-003 - Sumber Kebenaran Perubahan Kode

Dokumen ini adalah sumber kebenaran tunggal untuk prosedur perubahan kode dan riwayat perubahan selanjutnya.

## Rencana Perubahan Aktif

- Tidak ada rencana perubahan kode aktif saat ini.
- Dokumen ini, `roni-001-inisiasi.md`, dan `roni-002-to-do.md` adalah hasil permintaan dokumentasi awal.
- Perubahan berikutnya wajib dimulai dari bagian "Status Konfirmasi" pada entri riwayat yang baru.

## Prosedur Wajib

Setiap permintaan perubahan kode atau struktur wajib melewati lima tahap berikut:

### A. Pemahaman Prompt

1. Baca dan pahami tujuan permintaan pengguna secara akurat.
2. Identifikasi batasan teknis, target runtime, risiko data, dan seluruh file yang mungkin terdampak.
3. Periksa state repository, kode terkait, test, dependency, dan dokumentasi yang langsung berhubungan.
4. Jika ada bagian ambigu atau berisiko menimpa kode lain, jangan langsung mengubah file. Klarifikasi dulu melalui tool pertanyaan terstruktur.

### B. Mencatat Rencana Perubahan

1. Tuliskan rencana di bagian **Rencana Perubahan Aktif**.
2. Sebutkan file yang dibuat, diubah, atau dihapus secara eksplisit.
3. Ringkas perubahan, dampak, risiko, dan verifikasi yang diperlukan.
4. Jangan mencantumkan file hanya sebagai estimasi; rencana harus digunakan sebagai dasar eksekusi.

Format ringkas:

```markdown
## Rencana Perubahan Aktif

- Pemahaman: <tujuan dan batasan>
- File dibuat:
  - `<path>`
- File diubah:
  - `<path>` - <ringkasan>
- File dihapus:
  - `<path>` - <alasan>
- Verifikasi rencana:
  - <build/lint/test/manual yang akan dijalankan>
- Risiko:
  - <data, migrasi, API, UX, atau dependency>
```

### C. Konfirmasi Sebelum Eksekusi

1. Setelah rencana ditulis, minta konfirmasi eksplisit dengan kalimat:

**"Apakah rencana perubahan ini boleh dijalankan?"**

2. Tidak boleh membuat, mengubah, atau menghapus file kode sebelum pengguna menyetujui.
3. Dokumentasi non-kode dapat diperlakukan berbeda jika pengguna telah memberi instruksi eksplisit untuk membuatnya.
4. Status konfirmasi hanya boleh menjadi salah satu:
   - **Disetujui**
   - **Ditolak**
   - **Menunggu**
5. Konfirmasi disertai tanggal dan waktu UTC.

### D. Eksekusi dan Verifikasi

1. Terapkan hanya rencana yang disetujui.
2. Gunakan perubahan paling kecil yang lengkap.
3. Jangan memperbaiki isu tidak terkait tanpa persetujuan baru.
4. Jalankan verifikasi sekecil mungkin yang benar-benar menguji perubahan.
5. Jika rencana gagal atau perlu berubah, kembali ke tahap Pemahaman Prompt dan minta konfirmasi baru.

### E. Memperbarui Catatan Perubahan

Setelah perubahan selesai diterapkan dan diverifikasi:

1. Ubah status rencana aktif menjadi tidak aktif.
2. Tambahkan entri baru ke **Riwayat Perubahan**.
3. Catat perubahan aktual, bukan rencana yang semula.
4. Catat hasil build/lint/test/manual dan sisa risiko.
5. Jangan menulis "lulus" tanpa bukti hasil command atau verifikasi manual.

## Template Wajib Setiap Permintaan Perubahan Kode Baru

Salin template ini setiap kali ada permintaan perubahan kode baru:

```markdown
### Perubahan #N — <Judul Singkat>
- **Waktu (UTC)**: `YYYY-MM-DD HH:MM`
- **1. Pemahaman Prompt**: <ringkasan maksud permintaan pengguna>
- **2. Rencana Perubahan**:
  - `<path/file>`: <apa yang akan diubah>
- **3. Status Konfirmasi**: Disetujui / Ditolak / Menunggu (`tanggal`)
- **4. Perubahan Aktual**:
  - File dibuat: ...
  - File diubah: ...
  - File dihapus: ...
- **Verifikasi**: <hasil build / lint / test / pengecekan manual>
```

Template entri harus ditempatkan di bawah **Riwayat Perubahan** dan bernomor urut.

## Aturan Catatan

- Waktu menggunakan format UTC.
- Path menggunakan path relatif dari root repository.
- File yang ditolak untuk diubah juga dapat dicatat sebagai ringkasan bila berdampak pada keputusan.
- Migrasi, seed, penghapusan data, dan perubahan konfigurasi produksi wajib disebutkan sebagai risiko.
- Secrets dan kredensial tidak boleh ditulis ke dokumen ini.
- Jika verifikasi belum dijalankan, tuliskan secara eksplisit "Belum dijalankan", bukan "lulus".

## Riwayat Perubahan

### Perubahan #1 — Pembuatan Dokumen Inisiasi, TODO, dan Prosedur Perubahan
- **Waktu (UTC)**: `2026-12-23 14:51`
- **1. Pemahaman Prompt**: Pengguna meminta tiga file dokumentasi di root repository: panduan setup Linux Mint XFCE dengan RAM terbatas, analisis/realisasi to-do repository, dan sumber kebenaran prosedur perubahan beserta riwayat lengkap.
- **2. Rencana Perubahan**:
  - `roni-001-inisiasi.md`: dibuat berisi langkah setup GitHub, VS Code, PostgreSQL lokal, DBeaver, migration, seeder, test, dan penghematan RAM/disk.
  - `roni-002-to-do.md`: dibuat berisi analisis statis repository, hasil pemeriksaan, pekerjaan dilakukan/belum dilakukan, dan rencana prioritas.
  - `roni-003-change.md`: dibuat berisi prosedur wajib sebelum/sesudah perubahan serta template dan riwayat.
- **3. Status Konfirmasi**: Disetujui (`2026-12-23`, berdasarkan instruksi eksplisit pengguna untuk membuat ketiga file)
- **4. Perubahan Aktual**:
  - File dibuat:
    - `roni-001-inisiasi.md`
    - `roni-002-to-do.md`
    - `roni-003-change.md`
  - File diubah: tidak ada.
  - File dihapus: tidak ada.
- **Verifikasi**: Konten ketiga file berhasil ditulis. Pemeriksaan worktree Git, status branch, commit terbaru, remote origin, ukuran repository, dependency terpasang, struktur test, package manifest, Compose, README, dan beberapa dokumen dilaksanakan secara statis. Build/lint/test aplikasi belum dijalankan karena dependency `vendor` dan `node_modules` belum tersedia.

### Perubahan #2 — Mengubah Panduan Menjadi Setup Native Tanpa Docker
- **Waktu (UTC)**: `2026-12-23 14:54`
- **1. Pemahaman Prompt**: Pengguna mengklarifikasi tidak memakai Docker dan hanya memakai Linux Mint XFCE, GitHub, VS Code, serta DBeaver yang disebutkan sebelumnya. Panduan harus menjalankan aplikasi langsung pada host Linux.
- **2. Rencana Perubahan**:
  - `roni-001-inisiasi.md`: ganti instruksi Docker dengan pemasangan runtime lokal, PostgreSQL, konfigurasi `.env`, migrasi, DBeaver, start API/Web, dan test.
  - `roni-002-to-do.md`: ubah setup prioritas dari Docker menjadi native Linux Mint dan tandai Docker Compose hanya sebagai file yang ada di repository.
  - `roni-003-change.md`: koreksi deskripsi perubahan pertama dan catat pembaruan dokumentasi ini.
- **3. Status Konfirmasi**: Disetujui (`2026-12-23`, klarifikasi langsung pengguna)
- **4. Perubahan Aktual**:
  - File dibuat: tidak ada.
  - File diubah: `roni-001-inisiasi.md`, `roni-002-to-do.md`, `roni-003-change.md`.
  - File dihapus: tidak ada.
- **Verifikasi**: Pemeriksaan isi dokumentasi dan `git diff --check`; build/lint/test aplikasi tidak relevan untuk perubahan dokumentasi. Setup runtime native belum dieksekusi pada laptop pengguna.

### Perubahan #3 — Menambahkan Setup DBeaver pada Panduan Inisiasi
- **Waktu (UTC)**: `2026-12-23 22:32`
- **1. Pemahaman Prompt**: Pengguna meminta bagian setup DBeaver ditambahkan pada `roni-001-inisiasi.md`.
- **2. Rencana Perubahan**:
  - `roni-001-inisiasi.md`: memperluas Bagian 7 dengan pemasangan DBeaver, pembuatan koneksi PostgreSQL, parameter SSL, JDBC driver, verifikasi tabel, query contoh, database test, dan alternatif `psql`.
- **3. Status Konfirmasi**: Disetujui (instruksi eksplisit pengguna).
- **4. Perubahan Aktual**:
  - File dibuat: tidak ada.
  - File diubah: `roni-001-inisiasi.md`.
  - File dihapus: tidak ada.
- **Verifikasi**: Pemeriksaan `git diff --check` berhasil; pencarian bagian DBeaver memastikan bagian instalasi, koneksi, verifikasi, dan alternatif terminal tersedia.

### Perubahan #4 — Mencatat Hasil Uji `migrate:fresh --seed`
- **Waktu (UTC)**: `2026-12-23 22:32`
- **1. Pemahaman Prompt**: Pengguna meminta laporan error dan hasil uji coba pengembangan dicatat pada dokumen pelaporan atau perubahan.
- **2. Rencana Perubahan**:
  - `roni-004-laporan-eror.md`: menambahkan ringkasan status, lokasi error, penyebab, nilai enum yang valid, rekomendasi, dan risiko.
  - `roni-003-change.md`: mencatat hasil uji coba sebagai riwayat perubahan dokumentasi.
- **3. Status Konfirmasi**: Disetujui (instruksi eksplisit pengguna untuk mencatat hasil saat ini).
- **4. Perubahan Aktual**:
  - File dibuat: tidak ada.
  - File diubah: `roni-004-laporan-eror.md`, `roni-003-change.md`.
  - File dihapus: tidak ada.
- **Verifikasi**: Pemeriksaan static pada `CbtSeeder`, `Question`, dan migration standardisasi enum mengonfirmasi penyebab nilai legacy `mcq`. Perintah `php artisan migrate:fresh --seed` sudah dijalankan pengguna dan log dibuktikan terhenti di `CbtSeeder`; build, lint, dan test aplikasi belum dijalankan ulang setelah pencatatan ini. Perbaikan kode `CbtSeeder` belum dilakukan.

### Perubahan #5 — Memperbaiki Enum CBT, Scorer, dan Panjang Permission Menu
- **Waktu (UTC)**: `2026-12-23 23:19`
- **1. Pemahaman Prompt**: Pengguna meminta masalah pada laporan error diperbaiki, perubahan dicatat, todo diperbarui, dan beberapa perbaikan dijalankan.
- **2. Rencana Perubahan**:
  - `apps/api/database/seeders/CbtSeeder.php`: ganti nilai legacy `mcq` dengan enum standar.
  - `apps/api/tests/Feature/CbtSeederTest.php`: tambahkan regression test seeder CBT.
  - `apps/api/tests/Feature/ProgramProgressTest.php`: ganti fixture legacy dan pertahankan jenis soal standar.
  - `apps/api/app/Support/CBT/QuestionScorer.php`: normalisasi jawaban array/string pilihan tunggal.
  - `apps/api/tests/Unit/CbtQuestionScorerTest.php`: tambah kasus array answer.
  - `apps/api/database/migrations/2026_12_23_233326_increase_required_permission_length_on_menus_table.php`: tambah migrasi panjang permission 255.
  - `apps/api/database/migrations/2026_08_21_000004_add_permission_to_menus.php`: sinkronkan schema baru.
  - `apps/web/.env.example`: tambahkan template environment frontend.
  - `roni-004-laporan-eror.md` dan `roni-002-to-do.md`: perbarui status, hasil, dan rencana lanjutan.
- **3. Status Konfirmasi**: Disetujui (instruksi eksplisit pengguna untuk memperbaiki dan menjalankan pengujian).
- **4. Perubahan Aktual**:
  - File dibuat: migration panjang permission, test seeder CBT, template `apps/web/.env.example`.
  - File diubah: seeder CBT, dua contoh OpenAPI, fixture/test progress, scorer CBT, dua migrasi/menu test, dokumentasi laporan/todo.
  - File dihapus: tidak ada.
- **Verifikasi**:
  - `CbtSeederTest`: 1 test / 4 assertion lulus.
  - `CbtQuestionScorerTest`: 6 test / 30 assertion lulus.
  - `ProgramProgressTest`: 5 test / 30 assertion lulus.
  - `MenuSeederTest`: 5 test / 20 assertion lulus.
  - `php artisan migrate:fresh --seed`: seluruh migration dan seeder berhasil pada PostgreSQL development.
  - `npm exec tsc -- --noEmit`: lulus.
  - `php artisan route:list --path=api/v1 --except-vendor`: berhasil.
  - `npm run test:program-contract`: belum lulus sepenuhnya; dua kegagalan UI kontrak dicatat sebagai pekerjaan terbuka.

### Perubahan #6 — Memetakan Flow UI dan Logika Bisnis
- **Waktu (UTC)**: `2026-12-24 00:15`
- **1. Pemahaman Prompt**: Pengguna meminta pemeriksaan menyeluruh terhadap file fitur dan pemetaan hubungan UI dengan logika bisnis ke dokumen baru.
- **2. Rencana Perubahan**:
  - `roni-005-flow.md`: dibuat berisi flow autentikasi, program, acquisition, workspace, CBT, mentor, admin, finance, store, CMS, sertifikat, dan modul pendukung.
  - `roni-002-to-do.md`: menambahkan hasil pemetaan dan daftar gap audit.
  - `roni-003-change.md`: mencatat hasil pemetaan sebagai riwayat perubahan.
- **3. Status Konfirmasi**: Disetujui (pengguna meminta pembuatan daftar flow; alur student/mentor/admin dikonfirmasi sebelumnya).
- **4. Perubahan Aktual**:
  - File dibuat: `roni-005-flow.md`.
  - File diubah: `roni-002-to-do.md`, `roni-003-change.md`.
  - File dihapus: tidak ada.
- **Verifikasi**: Pemetaan mengacu pada App Router, store Zustand, `apiClient`, route Laravel, domain controller, seeder, migration, dan dokumentasi kontrak aktif. Status gap tidak dinyatakan sebagai bug tanpa bukti; pemeriksaan runtime browser/DB penuh belum dijalankan.

### Perubahan #7 — Membuat Rancangan Audit dan Sinkronisasi Flow
- **Waktu (UTC)**: `2026-12-24 00:15`
- **1. Pemahaman Prompt**: Pengguna meminta file baru berisi hal salah, gap, ketidakselarasan frontend-backend, serta panduan titik awal perubahan untuk setiap flow.
- **2. Rencana Perubahan**:
  - `roni-006-rancangan.md`: daftar prioritas, bukti, dampak, urutan perbaikan, test wajib, dan panduan mulai perubahan berdasarkan domain.
  - `roni-002-to-do.md`: menambahkan status rancangan dan pekerjaan lanjutan.
  - `roni-003-change.md`: mencatat pembuatan dokumen rancangan.
- **3. Status Konfirmasi**: Disetujui (baseline flow pada `roni-005-flow.md` diterima dan pengguna meminta dokumen rancangan lanjutan).
- **4. Perubahan Aktual**:
  - File dibuat: `roni-006-rancangan.md`.
  - File diubah: `roni-002-to-do.md`, `roni-003-change.md`.
  - File dihapus: tidak ada.
- **Verifikasi**: Rancangan memperbarui temuan yang dapat dibuktikan dari route, controller, komponen frontend, store, migration, dan test. Item yang belum divalidasi runtime ditandai `PERLU UJI`, bukan dinyatakan sebagai bug final.
