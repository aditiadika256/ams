# Catatan & Protokol Perubahan Kode (`flow-perubahan-roni.md`)

Dokumen ini menjadi sumber kebenaran tunggal untuk:
1. **Prosedur wajib** sebelum dan sesudah melakukan perubahan kode ke depannya.
2. **Riwayat lengkap perubahan** sejak repository `aditiadika256/ams` pertama kali diimpor ke AI Studio.

---

## 1. Protokol Wajib Perubahan Kode (Berlaku untuk Setiap Perubahan ke Depan)

Setiap kali ada permintaan perubahan kode di project ini, **WAJIB** mengikuti 4 tahapan berurutan berikut:

1. **Pemahaman Prompt**
   - Baca dan pahami tujuan permintaan pengguna secara akurat (termasuk batasan teknis, target runtime, dan file mana saja yang terdampak).
   - Jika ada bagian yang ambigu atau berisiko menimpa kode lain, klarifikasi terlebih dahulu sebelum menyentuh file.
2. **Mencatat Rencana Perubahan**
   - Tuliskan rencana perubahan secara jelas di bagian **Rencana Perubahan Aktif** (file mana yang akan dibuat/diubah/dihapus, ringkasan perubahan, dan dampaknya).
3. **Konfirmasi Sebelum Eksekusi**
   - Minta konfirmasi eksplisit dari pengguna (*"Apakah rencana perubahan ini boleh dijalankan?"*) **sebelum** memodifikasi, membuat, atau menghapus file kode.
   - Jangan langsung mengeksekusi perubahan kode sebelum mendapat persetujuan.
4. **Memperbaharui Catatan Perubahan**
   - Setelah perubahan selesai diterapkan dan diverifikasi, perbarui bagian **Riwayat Perubahan** di file `flow-perubahan-roni.md` sesuai perubahan aktual yang dilakukan (beserta hasil verifikasi/build/lint dan catatan sisa jika ada).

---

## 2. Rencana Perubahan Aktif (Menunggu Konfirmasi)

*(Saat ini belum ada rencana perubahan kode baru yang menunggu konfirmasi.)*

---

## 3. Riwayat Perubahan Sejak Awal Impor Repository

### Perubahan #1 — Migrasi Awal Laravel 11 API ke Node.js / Express (Runtime AI Studio)
- **Waktu (UTC)**: `2026-12-23 01:05–01:07`
- **Alasan**: Repository yang diimpor (`aditiadika256/ams`) awalnya terdeteksi sebagai Laravel 11 PHP API saja (tidak ada `apps/web` atau `routes/` pada snapshot impor awal) dan runtime AI Studio hanya mendukung Node.js 22 tanpa PHP.
- **File Dibuat**:
  - `package.json` — manifest Node.js ESM (`"type": "module"`) dengan script `dev`/`start` (`node server.js`), `build`/`lint` (`node --check`), dan dependensi `express`.
  - `metadata.json` — metadata aplikasi `AMS API`.
  - `src/data/store.js` — penyimpanan in-memory berbasis `Map`, data seed dari `ProgramSeeder`, `ComponentDefinitionSeeder`, `ProgramWorkspaceSeeder`, dan `DatabaseSeeder`, formatter resource, fungsi `paginate()`, serta `grantProgramAccess()` idempotent (mendukung rekursi `children` bundle).
  - `src/routes/v1.js` — router `/api/v1` berisi endpoint aktif (`programs`, `tags`, `component-definitions`, `workspace`, `access/redeem-voucher`, `access/redeem-enrollment-code`, `access/free-enrollment`, `admin/programs`, `admin/program-accesses`) dan stub `HTTP 501` (`Not yet migrated`) untuk 21 prefix domain lainnya.
  - `server.js` — server Express pada `0.0.0.0:3000`, middleware JSON & CORS, endpoint `GET /health`, mount `/api/v1`, halaman HTML Quick Inspector di `GET /` (memakai palet *Warm Monochrome Minimalist*), dan fallback `404`.
  - `bun.lock` — dibuat otomatis oleh environment saat instalasi paket.
- **File Diubah**:
  - `src/routes/v1.js` — mengubah stub wildcard dari `router.all(..., prefix/*)` menjadi `router.use(prefix, notMigrated)` agar kompatibel dengan Express 5.
- **File Dihapus (saat migrasi awal)**:
  - Source PHP/Laravel sementara di `apps/api/` (`app/`, `bootstrap/`, `config/`, `database/`, `artisan`, `composer.json`, `package.json`, `phpunit.pgsql.xml`, `.editorconfig`, `.gitattributes`, `.gitignore`, `README.md`, `admin`, `analytics`, `branch`, `edutech`, `finance`). File `apps/api/Dockerfile`, `apps/api/Dockerfile.dev`, `README.md`, `.env.example`, `.agent/`, dan `.agents/` tetap dipertahankan.
- **Dependensi**:
  - Ditambahkan: `express` (`^5.3.0`).
- **Verifikasi**:
  - `compile_applet` & `lint_applet` lulus.
  - Smoke test `curl` sukses pada `/health`, `/`, `/api/v1/programs`, `/api/v1/programs/bimbel-tka-premium`, `/api/v1/workspace`, `/api/v1/workspace/accesses/1`, `/api/v1/component-definitions`, `/api/v1/admin/programs` (`200`), `/api/v1/access/redeem-voucher` (`201`), dan `/api/v1/cbt/exams` (`501`).

### Perubahan #2 — Pembuatan Dokumentasi Analisis & Daftar PR
- **Waktu (UTC)**: `2026-12-23 01:13` dan `2026-12-23 01:34`
- **File Dibuat**:
  - `flow-roni.md` — analisis struktur direktori, tanggung jawab file (`server.js`, `src/data/store.js`, `src/routes/v1.js`), peta endpoint `/api/v1`, dan diagram alur eksekusi.
- **File Diubah**:
  - `flow-roni.md` — menambahkan bagian **7. Daftar PR (Pekerjaan yang Belum Selesai)** dengan prioritas `P0`–`P3`.

### Perubahan #3 — Sinkronisasi / Restore Eksternal (Di Luar Sesi Ini)
- **Waktu (UTC)**: `~2026-12-23 01:50`
- **Sumber**: Terdeteksi dari perubahan snapshot antar sesi (bukan edit oleh AI pada sesi ini).
- **Dampak pada Repository**:
  - File monorepo lengkap kembali hadir: `blueprint.md`, `apps/api/` (lengkap dengan `routes/api.php`, `app/`, `database/`, `config/`, dll.), `apps/web/` (Next.js 16), `docs/`, `ops/docker-compose.yml`, `ops/nginx/`, `skills/`, dan `skills-lock.json`.
  - File migrasi AI Studio (`server.js`, `src/`, `metadata.json`, `flow-roni.md`, `bun.lock`) tetap ada di root.
  - Muncul **Git merge conflict markers** (`<<<<<<< HEAD` ... `>>>>>>>`) di `package.json` (root) dan `README.md` (root).

### Perubahan #4 — Pembuatan Panduan Inisiasi Lokal
- **Waktu (UTC)**: `2026-12-23 02:06`
- **File Dibuat**:
  - `flow-inisiasi-roni.md` — panduan menjalankan monorepo berdasarkan `blueprint.md`, `ops/docker-compose.yml`, `docs/setup-local.md`, dan `docs/ops/README.md` di Linux Mint XFCE dengan VS Code, DBeaver, dan workflow **Google AI Studio ↔ GitHub ↔ VS Code ↔ Repo Lokal**.

### Perubahan #5 — Perbaikan Error `bun install failed: exit status 1`
- **Waktu (UTC)**: `2026-12-23 02:10`
- **Penyebab**: Marker merge conflict Git (`<<<<<<< HEAD` ... `>>>>>>>`) membuat JSON di root `package.json` tidak valid.
- **File Diubah**:
  - `package.json` — menghapus marker merge conflict (menghapus blok `HEAD` yang berisi `framer-motion`, `lucide-react`, `vaul` karena tidak dipakai oleh runtime root Express; ketiga paket tersebut sudah ada di `apps/web/package.json`) dan mempertahankan manifest valid `ams-api` dengan `express: ^5.3.0`.
- **Verifikasi**:
  - `install_applet_dependencies` berhasil.
  - Validasi `JSON.parse` lulus untuk `package.json`, `metadata.json`, `skills-lock.json`, dan `apps/web/package.json`.
  - `compile_applet` & `lint_applet` lulus.
  - `GET /health` mengembalikan `HTTP 200`.

### Perubahan #6 — Penyesuaian `flow-inisiasi-roni.md` untuk Laptop 4 GB RAM Tanpa Docker
- **Waktu (UTC)**: `2026-12-23 02:11`
- **Alasan**: Pengguna menginformasikan spesifikasi laptop ~4 GB RAM dan penyimpanan kecil sehingga tidak menggunakan Docker.
- **File Diubah**:
  - `flow-inisiasi-roni.md` — ditulis ulang memfokuskan instalasi & eksekusi **native tanpa Docker** (zram/swap, PHP + Composer + PostgreSQL lokal + Node 20, tanpa Redis/MinIO, VS Code hemat RAM, DBeaver hemat RAM + alternatif `psql`, perintah build/rebuild native, batas memori `NODE_OPTIONS`, dan status konflik `package.json` yang sudah selesai).

### Perubahan #7 — Pembuatan Catatan & Protokol Perubahan (`flow-perubahan-roni.md`)
- **Waktu (UTC)**: `2026-12-23 02:14`
- **File Dibuat**:
  - `flow-perubahan-roni.md` — dokumen ini, berisi protokol wajib 4 tahap untuk perubahan kode berikutnya serta seluruh riwayat perubahan sejak impor awal.

---

## 4. Ringkasan Kondisi File Penting Saat Ini

| File / Folder | Status | Keterangan |
| :--- | :--- | :--- |
| `package.json` | Valid / Bersih | Konflik sudah diperbaiki; menjalankan Express `server.js` di AI Studio |
| `server.js`, `src/data/store.js`, `src/routes/v1.js` | Aktif (Preview AI Studio) | Backend Node.js in-memory untuk runtime AI Studio |
| `apps/api/` | Utuh (Restored) | Backend Laravel 11 asli (dipakai di Linux Mint XFCE lokal) |
| `apps/web/` | Utuh (Restored) | Frontend Next.js 16 asli (dipakai di Linux Mint XFCE lokal) |
| `ops/`, `docs/`, `blueprint.md` | Utuh (Restored) | Dokumentasi & konfigurasi Docker referensi |
| `README.md` | **Ada Conflict Marker** | Masih menyimpan `<<<<<<< HEAD` ... `>>>>>>>` (belum diubah) |
| `flow-roni.md` | Dokumentasi | Analisis kode Node.js Express & daftar PR |
| `flow-inisiasi-roni.md` | Dokumentasi | Panduan setup lokal Linux Mint XFCE (4 GB RAM, tanpa Docker) |
| `flow-perubahan-roni.md` | Dokumentasi | Protokol wajib 4 tahap & log perubahan |

---

## 5. Template Entri Perubahan Berikutnya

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
