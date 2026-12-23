# Analisis Struktur Kode & Alur Eksekusi (`AMS API`)

Dokumen ini menjelaskan struktur direktori, tanggung jawab setiap file, skema data in-memory, daftar endpoint, serta alur eksekusi kode pada repository ini setelah proses migrasi dari **Laravel 11 (PHP)** ke **Node.js + Express (ESM)**.

---

## 1. Ringkasan Arsitektur

- **Runtime**: Node.js (`>=20`, ES Modules `"type": "module"`)
- **Framework**: Express `^5.3.0`
- **Entry Point**: `server.js` (listen di `0.0.0.0:3000` atau `process.env.PORT`)
- **Penyimpanan Data**: *In-memory* berbasis `Map` (ephemeral — seluruh perubahan reset saat server restart)
- **Format Respons API**: Mengikuti pola `ApiResponse` dari backend Laravel sebelumnya:
  ```json
  {
    "success": true,
    "message": "Pesan deskriptif",
    "data": {}
  }
  ```
- **Error Respons**:
  ```json
  {
    "success": false,
    "message": "Pesan error",
    "errors": {}
  }
  ```

---

## 2. Struktur Direktori

```text
/
├── server.js                 # Entry point Express: middleware, CORS, /health, /api/v1, halaman inspector (/), 404 handler
├── package.json              # Konfigurasi npm, dependency (express), script dev/start/build/lint
├── metadata.json             # Metadata nama & deskripsi aplikasi
├── .env.example              # Daftar variabel lingkungan referensi (warisan dari Laravel)
├── .gitignore / .dockerignore# Aturan ignore git & Docker
├── README.md                 # Dokumentasi awal monorepo edutech
├── bun.lock                  # Lockfile sisa environment (npm memakai package.json + node_modules)
├── flow-roni.md              # Dokumen analisis ini
├── apps/
│   └── api/
│       ├── Dockerfile        # Konfigurasi container API lama (masih dipertahankan)
│       └── Dockerfile.dev    # Konfigurasi container dev lama (masih dipertahankan)
├── src/
│   ├── data/
│   │   └── store.js          # Penyimpanan in-memory (Map), data seed, formatter resource, helper grant & pagination
│   └── routes/
│       └── v1.js             # Router /api/v1: endpoint aktif (public, workspace, access, admin) & stub 501
├── .agent/                   # Rules bawaan repository
└── .agents/                  # Kumpulan referensi skill bawaan repository
```

> Catatan: Source code PHP/Laravel asli di `apps/api/` (`app/`, `bootstrap/`, `config/`, `database/`, `composer.json`, dll.) sudah dihapus setelah migrasi agar project bersih dan hanya menjalankan aplikasi Node.js.

---

## 3. Penjelasan Tiap File Utama

### 3.1 `package.json`
- `"type": "module"` mengaktifkan `import`/`export` native Node.js.
- **Scripts**:
  - `npm run dev` / `npm start` → `node server.js`
  - `npm run build` / `npm run lint` → `node --check server.js && node --check src/data/store.js && node --check src/routes/v1.js` (memeriksa validitas sintaks).
- **Dependency**: `express` (`^5.3.0`).

### 3.2 `server.js` (Layer Aplikasi & HTTP)
Bertanggung jawab untuk:
1. Membaca konfigurasi `PORT` (default `3000`) dan `HOST` (`0.0.0.0`).
2. Menginisialisasi instance Express dan menonaktifkan header `x-powered-by`.
3. Mendaftarkan middleware global:
   - `express.json({ limit: '1mb' })` untuk parsing body JSON.
   - Middleware CORS manual (`Access-Control-Allow-Origin: *`, mendukung `GET,POST,PUT,PATCH,DELETE,OPTIONS`, header `Content-Type,Authorization,X-User-Id`). Request `OPTIONS` langsung dijawab `204`.
4. Mendefinisikan endpoint sistem & UI inspeksi:
   - `GET /health` → mengembalikan status server (`ok`, `runtime: "node"`, `mode: "in-memory"`).
   - `app.use('/api/v1', v1Router)` → mendelegasikan seluruh rute API versi 1 ke `src/routes/v1.js`.
   - `GET /` → merender halaman HTML ringan (tanpa CDN eksternal) dengan palet warna *Warm Monochrome Minimalist* untuk menampilkan statistik jumlah data, tabel endpoint aktif/stub, serta tombol *Quick Inspector* yang memanggil `fetch()` ke API secara langsung.
5. Fallback handler `404` untuk rute yang tidak cocok.
6. Memanggil `app.listen(PORT, HOST)`.

### 3.3 `src/data/store.js` (Layer Data, Seed, Formatter, & Service)
Menggantikan model Eloquent, database SQL, Resource Transformer, dan Action/Service dari Laravel.

#### Koleksi Data (`Map`)
| Export | Isi Seed Awal | Asal Seeder Laravel |
| :--- | :--- | :--- |
| `users` | 1 user demo (`id: 1`, `test@example.com`, role `superadmin`, `student`) | `DatabaseSeeder.php` |
| `tags` | 8 tag (`sd`, `smp`, `sma`, `tka`, `utbk`, `cpns`, `online`, `premium`) | `ProgramSeeder.php` |
| `componentDefinitions` | 14 definisi komponen modular (`material`, `video`, `meeting`, `attendance`, `qr_attendance`, `assessment`, `assignment`, `certificate`, `discussion`, `download`, `shipping`, `consultation`, `ai_tutor`, `live_chat`) | `ComponentDefinitionSeeder.php` |
| `programs` | 4 program (`ebook-tka`, `tryout-nasional-tka`, `bimbel-tka-premium` + batch `TKA-2026-01`, dan bundle `paket-tka-premium` yang memiliki 3 `children`) | `ProgramSeeder.php` |
| `accessCodes` | 2 kode demo (`TKA-VOUCHER-2026` → `program_id: 2`, `TKA-ENROLL-2026` → `program_id: 1`) | Data uji redemption |
| `programAccesses` | 1 entitlement aktif (user `1` ke `bimbel-tka-premium` batch `TKA-2026-01`) | `ProgramWorkspaceSeeder.php` |
| `grantKeyIndex` | Indeks `grant_key -> access_id` untuk menjaga idempotency | Mekanisme grant key |

#### Sequence & Helper Internal
- `allocateProgramId()` (mulai dari `5`) & `allocateAccessId()` (mulai dari `2`) — auto-increment sederhana.
- `findProgramByIdOrSlug(identifier)` — mencari program berdasarkan ID numerik atau `slug`.
- `buildComponentsFromInput(codes)` — mengubah daftar kode komponen menjadi objek komponen lengkap dengan ID berurutan.
- `resolveTagsFromInput(codes)` — memetakan kode tag ke objek tag `{ id, code, name }`.
- `paginate(items, page, perPage)` — membagi array menjadi `{ data, meta: { current_page, per_page, total, last_page } }`.

#### Formatter Resource (Pengganti Laravel API Resource)
- `formatPublicProgram(p)` → field publik program (`tags`, `components` ringkas, `batches`).
- `formatAdminProgram(p)` → memperluas public program dengan `completion_rule`, `archived_at`, `created_at`, `updated_at`, detail penuh `components`, dan `children`.
- `formatProgramAccess(a)` → representasi flat entitas entitlement `ProgramAccess`.
- `formatWorkspaceAccess(a, detailed)` → menggabungkan `programAccess` dengan data `program`, `batch`, `primary_component`, `progress`, serta daftar penuh `components` + `description` jika `detailed = true`.

#### Core Business Logic: `grantProgramAccess(...)`
Satu fungsi terpusat untuk semua sumber pemberian akses (voucher, enrollment code, free enrollment, dan admin grant):
1. Cek `grantKeyIndex.has(grantKey)`: jika sudah ada, kembalikan `{ access: existing, wasExisting: true }` (idempotent, tidak membuat duplikat).
2. Buat record `ProgramAccess` baru dengan status `active`, lalu simpan ke `programAccesses` dan daftarkan `grant_key` di `grantKeyIndex`.
3. Jika program tersebut adalah bundle/collection (punya `children` dan ini bukan panggilan rekursif/child), fungsi memanggil dirinya sendiri secara rekursif untuk memberikan akses ke setiap child program dengan `parent_program_access_id` mengarah ke akses induk.
4. Mengembalikan `{ access, wasExisting: false }`.

### 3.4 `src/routes/v1.js` (Layer Routing & Controller `/api/v1`)
Mengatur seluruh helper respons (`ok`, `created`, `err`, `notMigrated`), resolver user (`resolveUserId`), endpoint aktif, dan stub 501.

#### Helper Penting
- `ok(res, data, message, code = 200)` — format sukses standar.
- `created(res, data, message)` — alias `ok` dengan HTTP `201`.
- `err(res, message, code = 400, errors = null)` — format error standar.
- `notMigrated(_req, res)` — mengembalikan HTTP `501` `{ success: false, message: 'Not yet migrated', error: 'Not yet migrated' }`.
- `resolveUserId(req)` — membaca header `X-User-Id` jika berupa integer positif; jika tidak ada, default ke user demo `1`.

---

## 4. Peta Endpoint (`/api/v1`)

### A. Katalog Publik
| Method | Path | Keterangan |
| :--- | :--- | :--- |
| `GET` | `/programs` | Daftar program `published` & `public` (filter `?search=`, `?tag=`, `?page=`, `?per_page=`) |
| `GET` | `/programs/:program` | Detail program publik berdasarkan `id` atau `slug` |
| `GET` | `/tags` | Semua tag klasifikasi |
| `GET` | `/component-definitions` | Semua definisi komponen modular |

### B. Personal Workspace (Scoped ke User)
| Method | Path | Keterangan |
| :--- | :--- | :--- |
| `GET` | `/workspace` | Daftar akses milik user + ringkasan (`total`, `active`, `completed`, `archived`). Filter `?status=`, `?archived=1` |
| `GET` | `/workspace/accesses/:access` | Detail akses (update `last_accessed_at` dan sertakan daftar lengkap komponen) |
| `POST` | `/workspace/accesses/:access/archive` | Mengarsipkan akses (`archived_at` diisi timestamp sekarang) |
| `POST` | `/workspace/accesses/:access/restore` | Mengembalikan akses dari arsip (`archived_at = null`) |

### C. Access Redemption & Free Enrollment
| Method | Path | Keterangan |
| :--- | :--- | :--- |
| `POST` | `/access/redeem-voucher` | Tukar voucher (body: `{ code, idempotency_key }`). Kode demo: `TKA-VOUCHER-2026` |
| `POST` | `/access/redeem-enrollment-code` | Tukar enrollment code. Kode demo: `TKA-ENROLL-2026` |
| `POST` | `/access/free-enrollment` | Enroll gratis hanya jika `base_price == 0` |

### D. Admin — Program Management
| Method | Path | Keterangan |
| :--- | :--- | :--- |
| `GET` | `/admin/programs` | List semua status program (filter `?search=`, `?status=`) |
| `POST` | `/admin/programs` | Buat program baru berstatus `draft` (validasi `name`, `slug` unik) |
| `GET` | `/admin/programs/:program` | Detail admin program |
| `PATCH`/`PUT` | `/admin/programs/:program` | Update field program, `tags`, atau `components` |
| `DELETE` | `/admin/programs/:program` | Hapus program (`204 No Content`) |
| `POST` | `/admin/programs/:program/publish` | Ubah status ke `published` (isi `published_at`) |
| `POST` | `/admin/programs/:program/unpublish` | Ubah status ke `unpublished` |
| `POST` | `/admin/programs/:program/archive` | Ubah status ke `archived` (isi `archived_at`) |
| `POST` | `/admin/programs/:program/restore` | Kembalikan status ke `draft` (`archived_at = null`) |
| `POST` | `/admin/programs/:program/clone` | Duplikasi program sebagai `draft` baru dengan `name` & `slug` baru |

### E. Admin — ProgramAccess Management
| Method | Path | Keterangan |
| :--- | :--- | :--- |
| `GET` | `/admin/program-accesses` | List seluruh entitlement |
| `POST` | `/admin/program-accesses/grant` | Grant akses idempotent (`grantKey = "admin:<idempotency_key>"`) |
| `POST` | `/admin/program-accesses/:programAccess/activate` | Status → `active` |
| `POST` | `/admin/program-accesses/:programAccess/suspend` | Status → `suspended` |
| `POST` | `/admin/program-accesses/:programAccess/restore` | Status → `active` |
| `POST` | `/admin/program-accesses/:programAccess/revoke` | Status → `revoked` |
| `POST` | `/admin/program-accesses/:programAccess/extend` | Perbarui `ends_at` |

### F. Stub Domain Belum Dimigrasikan (`HTTP 501`)
Seluruh prefix berikut menggunakan `router.use(prefix, notMigrated)` dan mengembalikan `501 Not yet migrated`:
`/auth`, `/orders`, `/payments`, `/cbt`, `/finance`, `/learning`, `/cms`, `/gamification`, `/store`, `/certificates`, `/analytics`, `/system`, `/admin/dashboard`, `/admin/users`, `/admin/roles`, `/admin/menus`, `/admin/media`, `/admin/installments`, `/admin/physical-rooms`, `/admin/tags`, `/admin/component-definitions`.

---

## 5. Flow Eksekusi Kode (Request Lifecycle)

### 5.1 Alur Umum Request HTTP
```text
Client Request
  │
  ▼
[server.js] express.json({ limit: '1mb' })
  │
  ▼
[server.js] CORS Middleware
  ├── Jika method OPTIONS ──► 204 No Content
  └── Selain OPTIONS ───────► next()
  │
  ├── GET /health ──────────► 200 JSON status runtime
  ├── GET / ────────────────► 200 HTML endpoint overview & Quick Inspector
  ├── /api/v1/* ────────────► [src/routes/v1.js]
  │                             ├── Cocok route aktif ──► Validasi / Filter ──► [src/data/store.js] ──► Format Resource ──► 200 / 201 / 204 / 4xx
  │                             └── Cocok stub prefix ──► 501 Not yet migrated
  └── Tidak cocok rute manapun ► 404 JSON Route not found
```

### 5.2 Alur Pemberian Akses (Idempotent Entitlement Flow)
Semua alur pendaftaran (`redeem-voucher`, `redeem-enrollment-code`, `free-enrollment`, `admin/program-accesses/grant`) bermuara ke fungsi yang sama di `store.js`:

```text
POST /access/redeem-voucher (atau endpoint grant lainnya)
  │
  ├── Validasi input (code / idempotency_key / program_id)
  │     └── Gagal ──► 422 Validation failed
  ├── Cek kode aktif & tipe cocok & kuota belum habis (khusus voucher/enrollment code)
  │     └── Gagal ──► 422 / 409
  ├── Resolve userId (header X-User-Id atau default 1)
  ├── Bentuk grantKey unik (mis. "voucher:1:<idempotency_key>")
  │
  ▼
grantProgramAccess()
  ├── Apakah grantKey sudah ada di grantKeyIndex?
  │     └── Ya ────► Kembalikan akses lama (wasExisting: true) ──► 200 OK (kuota kode tidak bertambah)
  │     └── Tidak ─► Alokasikan ID baru
  │                  Simpan ke programAccesses & grantKeyIndex
  │                  Jika program punya children (bundle) & bukan child:
  │                    └── Rekursif panggil grantProgramAccess() untuk tiap child
  │                  Kembalikan akses baru (wasExisting: false) ──► 201 Created
```

### 5.3 Alur Lifecycle Program (Admin)
```text
POST /admin/programs ──► status: "draft"
  │
  ├── PATCH/PUT /admin/programs/:id ──► ubah metadata/tags/components
  ├── POST .../publish ───────────────► status: "published" (muncul di GET /api/v1/programs)
  ├── POST .../unpublish ─────────────► status: "unpublished" (tersembunyi dari katalog publik)
  ├── POST .../archive ───────────────► status: "archived" (archived_at terisi)
  ├── POST .../restore ───────────────► status: "draft" (archived_at = null)
  ├── POST .../clone ─────────────────► salin ke program baru berstatus "draft"
  └── DELETE /admin/programs/:id ─────► hapus dari Map programs (204)
```

### 5.4 Alur Personal Workspace
```text
GET /api/v1/workspace
  │
  ├── resolveUserId(req) → ambil semua akses milik userId dari programAccesses
  ├── Hitung summary (total, active, completed, archived)
  ├── Filter arsip (?archived=1 menampilkan arsip; default menyembunyikan arsip)
  ├── Filter status (?status=active|completed|suspended|revoked)
  ├── paginate() + formatWorkspaceAccess(a, false)
  └── 200 OK { data: { data: [...], meta: {...}, summary: {...} } }
```

---

## 6. Catatan Teknis & Hal yang Perlu Diperhatikan

1. **Data tidak persisten**: Semua perubahan dari `POST`/`PATCH`/`DELETE` hilang ketika server restart. Untuk persistensi nyata, sambungkan database (misalnya PostgreSQL/Cloud SQL atau Firestore) dan ganti implementasi `Map` di `src/data/store.js`.
2. **Autentikasi masih simulasi**: `resolveUserId()` membaca header `X-User-Id` tanpa verifikasi token. Sebelum produksi, tambahkan middleware autentikasi & otorisasi (RBAC) nyata di `src/routes/v1.js`.
3. **CORS terbuka (`*`)**: Cocok untuk preview/pengembangan, tetapi sebaiknya dibatasi ke origin resmi saat production.
4. **Cek validasi `clone`**: Di `src/routes/v1.js`, validasi slug duplikat sudah ada di `POST /admin/programs`, namun belum dicek di `POST /admin/programs/:program/clone` — bisa ditambahkan jika diperlukan.
5. **Sinkronisasi status program child saat `DELETE`**: Menghapus program tidak otomatis membersihkan referensi `program_id` di `programAccesses` atau `children` milik program bundle.
6. **File sisa**: `bun.lock` dan `apps/api/Dockerfile*` masih ada di repository sebagai peninggalan/referensi, sementara aplikasi berjalan memakai `npm` + `node server.js`.

---

## 7. Daftar PR (Pekerjaan yang Belum Selesai)

Berikut daftar pekerjaan yang masih belum selesai berdasarkan kondisi kode saat ini (`server.js`, `src/data/store.js`, `src/routes/v1.js`), diurutkan berdasarkan prioritas:

### P0 — Kritis (Database, Auth, Keamanan & Bug/Gap Validasi)

- [ ] **Migrasi penyimpanan in-memory ke database persisten** (`src/data/store.js`)
  - Saat ini semua data (`users`, `tags`, `componentDefinitions`, `programs`, `accessCodes`, `programAccesses`, `grantKeyIndex`) hanya disimpan di `Map` dan hilang saat server restart.
  - Perlu skema database nyata (misalnya PostgreSQL/Cloud SQL atau Firestore) beserta transaksi/lock untuk mencegah *race condition* pada kuota voucher dan `grant_key`.
- [ ] **Implementasi autentikasi & otorisasi (RBAC) nyata** (`src/routes/v1.js`)
  - `resolveUserId()` saat ini hanya membaca header `X-User-Id` tanpa verifikasi token.
  - Semua endpoint `/admin/*` belum memiliki middleware pengecekan autentikasi maupun role/permission (`superadmin`, dll.).
  - Modul `/auth` masih stub `501` (belum ada login, register, logout, refresh token, dan `/me`).
- [ ] **Hardening keamanan & konfigurasi HTTP** (`server.js`)
  - CORS masih menggunakan wildcard `Access-Control-Allow-Origin: *`; perlu dibatasi berdasarkan konfigurasi environment (`FRONTEND_URL`).
  - Belum ada *global error handler* Express untuk menangkap malformed JSON atau runtime error tak terduga dengan format `ApiResponse` yang konsisten.
  - Belum ada rate limiting pada endpoint sensitif (login, redeem voucher/enrollment code, admin grant).
- [ ] **Perbaikan validasi & integritas data pada endpoint aktif** (`src/routes/v1.js` & `src/data/store.js`)
  - `POST /admin/programs/:program/clone`: belum memeriksa duplikasi `slug` dan belum memvalidasi tipe string untuk `name`/`slug` (juga menyisakan property `undefined` pada object `errors` ketika hanya salah satu field yang kosong).
  - `PATCH`/`PUT /admin/programs/:program`: belum memvalidasi apakah `base_price` bernilai angka valid (`NaN` akan menghasilkan `"NaN"`), belum mendukung perubahan `slug`, `currency`, `thumbnail_url`, `cover_url`, dan `completion_rule`.
  - `POST /admin/programs`: belum memvalidasi `base_price` agar tidak negatif/NaN dan belum memvalidasi `visibility` terhadap nilai enum yang valid (`public`/`private`/`unlisted`).
  - `DELETE /admin/programs/:program`: belum mencegah penghapusan program yang masih direferensikan oleh `programAccesses` atau sebagai `children` di program bundle.
  - `POST /admin/program-accesses/grant`: belum memvalidasi eksistensi `user_id` di `users`, eksistensi `program_batch_id` terhadap program terkait, dan validitas tanggal `starts_at`/`ends_at`.
  - `POST /admin/program-accesses/:programAccess/extend`: belum memvalidasi format tanggal `ends_at` (`Invalid Date` akan melempar exception pada `.toISOString()`).
  - State machine transisi status belum dibatasi: endpoint `publish`/`unpublish`/`archive`/`restore` (Program) dan `activate`/`suspend`/`restore`/`revoke` (ProgramAccess) masih mengizinkan transisi bebas dari status apa pun tanpa aturan validasi transisi.
  - `POST /access/redeem-voucher` & `POST /access/redeem-enrollment-code`: belum memeriksa kesesuaian antara kode dengan kapasitas batch (`capacity` vs `enrolled_count`) dan belum menambah `enrolled_count` batch saat akses baru dibuat.

### P1 — Fitur Inti Program, Delivery & Workspace yang Belum Lengkap

- [ ] **Manajemen Batch & Session Program**
  - Saat ini `batches` hanya ada sebagai array statis pada seed `bimbel-tka-premium`, dan `next_session` di `formatWorkspaceAccess()` selalu `null`.
  - Belum ada endpoint CRUD untuk `batches`, `sessions`, `meeting_url`, dan penugasan mentor (`mentor_assignments`).
- [ ] **Manajemen Relasi Bundle, Tags, & Components per Program**
  - Belum ada endpoint khusus untuk sinkronisasi `children` (program bundle), `program_tags`, maupun konfigurasi `configuration`/`is_enabled`/`label` per komponen program.
  - Pada `store.js`, `component.is_available` dan `config_schema.dependencies` (misalnya `attendance` bergantung pada `meeting`, `qr_attendance` bergantung pada `attendance`, `certificate` butuh `completion_rule`) belum divalidasi saat admin menyimpan komponen program.
- [ ] **Progress Belajar, Kurikulum & Konten Komponen Workspace**
  - `progress_percent` selalu `0`, `progress_breakdown` selalu `{}`, `certificate` selalu `null`, dan `modules_count` masih angka statis.
  - Belum ada endpoint untuk modul/pelajaran (`curriculum`), pencatatan aktivitas/penyelesaian materi, konten per komponen (`material`, `video`, `download`), dan kalkulasi progres otomatis.
- [ ] **Pencatatan Audit Log & Access Event**
  - Belum ada pencatatan riwayat perubahan status program, pemberian/pencabutan akses, alasan perubahan (`reason`), maupun event akses untuk kebutuhan audit.
- [ ] **Pagination & Filter Lanjutan pada Admin**
  - `GET /admin/program-accesses` belum mendukung pagination maupun filter (`user_id`, `program_id`, `status`, `source_type`).
  - `GET /tags` dan `GET /component-definitions` masih read-only tanpa filter `is_active`/`is_available` maupun endpoint admin CRUD.

### P2 — Migrasi 21 Domain yang Masih Stub (`HTTP 501`)

Daftar prefix di `src/routes/v1.js` yang saat ini seluruhnya mengembalikan `501 Not yet migrated`:

- [ ] `/auth` — Registrasi, login, logout, session/token, profil user.
- [ ] `/orders` — Pembuatan order, snapshot historis item program, riwayat transaksi user.
- [ ] `/payments` — Payment webhook dengan verifikasi signature SHA-512 (`order_id + status_code + gross_amount + PAYMENT_WEBHOOK_SECRET`) yang terhubung ke `grantProgramAccess()`.
- [ ] `/cbt` — Bank soal, soal, paket ujian/tryout, sesi ujian, scoring, proctoring, dan analisis butir soal.
- [ ] `/finance` — Wallet, transaksi, hold, invoice, laporan keuangan, dan penarikan dana.
- [ ] `/learning` — Kurikulum, jadwal belajar, mentor, reservasi sesi, presensi/attendance, external link.
- [ ] `/cms` — Manajemen halaman statis (`pages`) dan artikel (`posts`).
- [ ] `/gamification` — Poin, dompet poin, dan riwayat perolehan/penggunaan poin.
- [ ] `/store` — Produk store, order store, dan manajemen admin store.
- [ ] `/certificates` — Template sertifikat, penerbitan sertifikat otomatis, dan verifikasi nomor sertifikat.
- [ ] `/analytics` — Statistik dan pelaporan performa program/user.
- [ ] `/system` — Pengaturan menu, palet warna, dan konfigurasi sistem.
- [ ] `/admin/dashboard` — Ringkasan metrik admin.
- [ ] `/admin/users` — Manajemen user.
- [ ] `/admin/roles` — Manajemen role & permission.
- [ ] `/admin/menus` — Manajemen menu navigasi.
- [ ] `/admin/media` — Upload & manajemen media library.
- [ ] `/admin/installments` — Manajemen skema & pelacakan cicilan.
- [ ] `/admin/physical-rooms` — Manajemen ruang kelas fisik.
- [ ] `/admin/tags` — CRUD tag klasifikasi.
- [ ] `/admin/component-definitions` — CRUD definisi komponen modular.

### P3 — Testing, Dokumentasi, Frontend & Cleanup

- [ ] **Automated tests**
  - Saat ini `build` dan `lint` hanya menjalankan `node --check` (cek sintaks saja).
  - Belum ada unit/integration test untuk memastikan filter catalog, idempotency `grantProgramAccess()`, rekursi bundle children, validasi input, dan transisi status.
- [ ] **Dokumentasi API (OpenAPI / Swagger)**
  - Saat ini baru tersedia halaman inspector sederhana di `GET /` yang hanya menguji 6 endpoint `GET`. Belum ada spesifikasi OpenAPI/Swagger untuk seluruh contract `/api/v1`.
- [ ] **Frontend Aplikasi Web (`apps/web`)**
  - Frontend Next.js 16 yang disebut di `README.md` tidak ikut terbawa saat impor repository; saat ini hanya ada backend API + halaman HTML inspector di `server.js`.
- [ ] **Sinkronisasi konfigurasi & cleanup file sisa**
  - `.env.example` masih berisi seluruh variabel lingkungan Laravel (termasuk `TELESCOPE_*`, `DB_*`, `SANCTUM_*`, `PHP_CLI_SERVER_WORKERS`) dan belum mencantumkan variabel yang dipakai server Node.js (`PORT`, `FRONTEND_URL`).
  - `README.md` masih mendokumentasikan Docker Compose & Laravel 11 API, belum mencerminkan cara menjalankan runtime Node.js/Express saat ini.
  - `bun.lock` dan `apps/api/Dockerfile*` masih sisa dari setup lama; perlu dirapikan atau diperbarui agar sesuai dengan `npm` + `node server.js`.

