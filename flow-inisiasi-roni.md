# Flow Inisiasi & Workflow Development (`AMS / Edutech Platform`) — Mode Ringan Tanpa Docker

Dokumen ini disusun berdasarkan **`blueprint.md`**, **`docs/setup-local.md`**, dan kondisi repository saat ini, **khusus dioptimalkan untuk laptop Linux Mint XFCE spesifikasi rendah (~4 GB RAM & penyimpanan terbatas) tanpa Docker**.

Isi panduan ini:
1. Arsitektur ringkas yang dijalankan di lokal (hemat RAM & disk)
2. Instalasi tool ringan di **Linux Mint XFCE** (tanpa Docker, tanpa Redis, tanpa MinIO)
3. Cara menjalankan **Laravel 11 API + Next.js 16 + PostgreSQL** secara native
4. Setup **DBeaver** & **VS Code** mode hemat RAM
5. Tabel build/rebuild setiap ada perubahan kode
6. Alur kerja **Google AI Studio (vibe coding) ↔ GitHub ↔ VS Code ↔ Local Repository**
7. Troubleshooting khusus laptop 4 GB RAM

---

## 1. Memahami Kondisi Repository Saat Ini

Di repository ini ada **dua lapisan**:
1. **Monorepo Asli (Full-Stack sesuai `blueprint.md`)**
   - `/apps/api` : Backend **Laravel 11 (PHP)** berbasis modular-monolith (`Auth`, `Admin`, `Access`, `Sales`, `Finance`, `Learning`, `CBT`, `CMS`, `Certificate`, `Gamification`, `Store`, `Workspace`, `Analytics`, `System`).
   - `/apps/web` : Frontend **Next.js 16 + React 19 + Tailwind CSS v4 + TypeScript**.
   - `/blueprint.md` & `/docs` : Spesifikasi arsitektur, database PostgreSQL, RBAC/Sanctum, API `/api/v1`.
2. **File Preview Google AI Studio (Root)**
   - `server.js`, `src/data/store.js`, `src/routes/v1.js`, `metadata.json`, `package.json` — digunakan hanya agar backend bisa *boot* di Google AI Studio (karena AI Studio tidak menjalankan PHP).

> **Catatan Merge Conflict:**
> - Konflik di `package.json` (root) **sudah diperbaiki**.
> - `README.md` masih memiliki marker konflik Git (`<<<<<<< HEAD` ... `>>>>>>>`). Bersihkan di VS Code sebelum merge besar (lihat **Bagian 7.3**).

---

## 2. Arsitektur Mode Ringan (Tanpa Docker)

Untuk menghemat RAM di laptop 4 GB, **jangan** jalankan Docker, Redis, MinIO, Adminer, maupun Nginx lokal. Cukup jalankan layanan inti saja:

```text
Browser (tutup tab yang tidak perlu)
   │
   ├── http://localhost:3000 ──► [apps/web] Next.js 16 (dev server)
   │                                 │ NEXT_PUBLIC_API_URL=http://localhost:8000
   │                                 ▼
   └── http://localhost:8000 ──► [apps/api] Laravel 11 (`php artisan serve`)
                                     ├──► PostgreSQL lokal (:5432)  ◄── DBeaver (buka saat perlu saja)
                                     ├──► Cache / Session / Queue: `database` (tidak perlu Redis)
                                     └──► Storage: `local` / `public` (tidak perlu MinIO)
```

Estimasi pemakaian RAM saat coding aktif:
- **Linux Mint XFCE** (idle): ~500–700 MB
- **PostgreSQL** (service lokal, bisa dimatikan saat tidak dipakai): ~40–100 MB
- **`php artisan serve`**: ~40–80 MB
- **VS Code** (ekstensi minimal): ~350–650 MB
- **Next.js dev (`apps/web`)**: ~500–900 MB *(jalankan hanya saat sedang mengerjakan/tes UI)*
- **Browser** (1–2 tab): ~400–700 MB
- **DBeaver**: ~300–500 MB *(buka hanya saat cek tabel/query, lalu tutup)*

---

## 3. Persiapan Tools di Linux Mint XFCE (Ringan)

### 3.1 Pastikan Swap / ZRAM Aktif (Wajib untuk 4 GB RAM)
Agar laptop tidak freeze saat `npm run build` atau `composer install`, aktifkan **zram** atau cek swap:
```bash
# Cek RAM & swap saat ini
free -h

# Jika swap kosong/kecil, pasang zram-tools
sudo apt update
sudo apt install -y zram-tools
echo -e "ALGO=lz4\nPERCENT=50" | sudo tee /etc/default/zramswap
sudo systemctl restart zramswap
free -h
```

### 3.2 Install Git, PHP 8.2/8.3, Composer & PostgreSQL
```bash
sudo apt update
sudo apt install -y git curl unzip software-properties-common \
  php php-cli php-pgsql php-mbstring php-xml php-curl php-zip php-bcmath php-intl php-sqlite3 \
  composer \
  postgresql postgresql-contrib
```
Cek versi & ekstensi PostgreSQL untuk PHP:
```bash
php -v
php -m | grep -i pgsql   # pastikan muncul: pdo_pgsql dan pgsql
composer --version
psql --version
```
*(Jika versi PHP bawaan di Linux Mint Anda di bawah `8.2`, tambahkan PPA Ondrej sebelum install PHP: `sudo add-apt-repository ppa:ondrej/php -y && sudo apt update`, lalu install `php8.3` beserta ekstensi `php8.3-*`.)*

> **Tips hemat RAM:** Agar PostgreSQL tidak otomatis memakan RAM saat laptop baru menyala (opsional):
> ```bash
> sudo systemctl disable postgresql
> # Nyalakan hanya saat mau ngoding:
> sudo systemctl start postgresql
> # Matikan setelah selesai:
> sudo systemctl stop postgresql
> ```

### 3.3 Install Node.js 20 LTS (Hemat Disk dengan NVM)
```bash
curl -o- https://raw.githubusercontent.com/nvm-sh/nvm/v0.40.1/install.sh | bash
source ~/.bashrc
nvm install 20
nvm use 20
node -v && npm -v
```

### 3.4 Install Visual Studio Code (Mode Hemat RAM)
```bash
wget -qO- https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor > packages.microsoft.gpg
sudo install -D -o root -g root -m 644 packages.microsoft.gpg /etc/apt/keyrings/packages.microsoft.gpg
echo "deb [arch=amd64 signed-by=/etc/apt/keyrings/packages.microsoft.gpg] https://packages.microsoft.com/repos/code stable main" | sudo tee /etc/apt/sources.list.d/vscode.list > /dev/null
rm -f packages.microsoft.gpg
sudo apt update && sudo apt install -y code
```

**Ekstensi cukup yang penting saja** (jangan pasang terlalu banyak agar RAM aman):
- **PHP Intelephense** *(autocomplete PHP/Laravel)*
- **Tailwind CSS IntelliSense** *(autocomplete Tailwind di `apps/web`)*
- *(Opsional)* **ESLint** — aktifkan hanya saat perlu.
- *(Hindari ekstensi berat seperti GitLens full, Docker, atau AI autocomplete ganda di RAM 4 GB — gunakan fitur Git bawaan VS Code & terminal.)*

### 3.5 Install DBeaver Community
```bash
wget -O /tmp/dbeaver.deb https://dbeaver.io/files/dbeaver-ce_latest_amd64.deb
sudo apt install -y /tmp/dbeaver.deb
rm -f /tmp/dbeaver.deb
```
*(Tutup DBeaver setelah selesai memeriksa database agar menghemat ~400 MB RAM. Kalau disk sangat sempit, `psql` di terminal juga bisa jadi alternatif super ringan.)*

### 3.6 Konfigurasi Git
```bash
git config --global user.name "Nama Anda"
git config --global user.email "email-github-anda@example.com"
git config --global init.defaultBranch main
```

---

## 4. Inisiasi & Menjalankan Project Tanpa Docker

### 4.1 Clone Repository
```bash
mkdir -p ~/Projects && cd ~/Projects
git clone https://github.com/aditiadika256/ams.git
cd ams
git branch -a
```

### 4.2 Buat Database & User di PostgreSQL Lokal
```bash
sudo systemctl start postgresql
sudo -u postgres psql
```
Di dalam prompt `psql`, jalankan:
```sql
CREATE USER edutech_user WITH PASSWORD 'secretpassword';
CREATE DATABASE edutech OWNER edutech_user;
GRANT ALL PRIVILEGES ON DATABASE edutech TO edutech_user;
\q
```
*(Boleh ganti password sesuai selera, asal sama dengan `apps/api/.env` dan koneksi DBeaver.)*

### 4.3 Setup Backend (`apps/api` — Laravel 11)
```bash
cd ~/Projects/ams/apps/api
cp .env.example .env
```
Edit `apps/api/.env` (ubah hanya bagian ini agar jalan native tanpa Docker/Redis/MinIO):
```ini
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:3000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=edutech
DB_USERNAME=edutech_user
DB_PASSWORD=secretpassword

CACHE_STORE=database
SESSION_DRIVER=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

DEBUGBAR_ENABLED=false
TELESCOPE_ENABLED=false

SANCTUM_STATEFUL_DOMAINS=localhost,127.0.0.1,localhost:3000
SESSION_SECURE_COOKIE=false
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
```
> Menonaktifkan `DEBUGBAR_ENABLED=false` dan `TELESCOPE_ENABLED=false` membantu menghemat RAM dan mempercepat response API di laptop spec rendah.

Install dependency & migrasi database (hemat disk dengan `--prefer-dist`):
```bash
composer install --prefer-dist --no-interaction
php artisan key:generate
chmod -R 775 storage bootstrap/cache
php artisan migrate --seed
```
> Gunakan `php artisan migrate:fresh --seed` **hanya** di database lokal jika ingin reset ulang seluruh tabel dari nol.

Jalankan server API:
```bash
php artisan serve --host=127.0.0.1 --port=8000
```
Uji cepat dari terminal lain:
```bash
curl -i http://127.0.0.1:8000/api/v1/programs
```

### 4.4 Setup Frontend (`apps/web` — Next.js 16)
Buka terminal baru (biarkan API berjalan):
```bash
cd ~/Projects/ams/apps/web

cat <<'EOF' > .env.local
NEXT_PUBLIC_API_URL=http://localhost:8000
EOF

# Install hemat disk & RAM
npm install --no-audit --no-fund
```
Jalankan frontend dengan batas memori agar tidak crash/freeze di RAM 4 GB:
```bash
NODE_OPTIONS="--max-old-space-size=1536" npm run dev
```
*(Bila hanya ingin cek tampilan hasil perubahan dengan RAM lebih irit daripada mode dev, jalankan `NODE_OPTIONS="--max-old-space-size=1536" npm run build && npm run start`.)*

### 4.5 Alamat Akses Aplikasi
- **Web (Next.js)**: `http://localhost:3000`
- **API (Laravel)**: `http://localhost:8000/api/v1`
- **PostgreSQL (untuk DBeaver)**: `127.0.0.1:5432` (db: `edutech`, user: `edutech_user`)

### 4.6 Tips Hemat Disk Besar
- Hapus cache setelah selesai install:
  ```bash
  composer clear-cache
  npm cache clean --force
  ```
- Saat hanya mengerjakan **backend**, tidak perlu menjalankan `npm run dev` di `apps/web`.
- Saat butuh hemat RAM ekstrem untuk unit test backend, Laravel sudah mendukung SQLite in-memory:
  ```bash
  cd ~/Projects/ams/apps/api && composer test
  ```

---

## 5. Setup Database di DBeaver (Hemat RAM)

1. Pastikan PostgreSQL berjalan: `sudo systemctl start postgresql`.
2. Buka **DBeaver** → klik ikon **New Database Connection** (`+`) → pilih **PostgreSQL** → **Next**.
3. Isi parameter koneksi:
   - **Host**: `127.0.0.1`
   - **Port**: `5432`
   - **Database**: `edutech`
   - **Username**: `edutech_user`
   - **Password**: `secretpassword` *(sesuai yang dibuat di Bagian 4.2)*
4. Klik **Test Connection...** (jika diminta download driver JDBC, klik **Download**), lalu **Finish**.
5. Buka `edutech → Databases → edutech → Schemas → public → Tables`.
6. Query cek cepat di SQL Editor (`Ctrl + ]`):
   ```sql
   SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' ORDER BY table_name;
   SELECT id, name, slug, status, base_price FROM programs;
   SELECT id, email, name FROM users;
   SELECT id, user_id, program_id, status, source_type FROM program_accesses;
   ```
7. **Pengaturan DBeaver hemat RAM** (tambahkan/ubah di file `/usr/share/dbeaver-ce/dbeaver.ini` atau biarkan default lalu tutup tab yang tidak dipakai):
   - Tutup SQL Editor & ERD Diagram setelah selesai dilihat.
   - Jangan centang "Read all schemas/tables metadata on connect" jika tidak diperlukan.
   - Tutup aplikasi DBeaver saat menjalankan `npm run build` di Next.js!

*(Alternatif super ringan tanpa RAM Java DBeaver — pakai `psql` langsung di terminal:)*
```bash
psql -h 127.0.0.1 -U edutech_user -d edutech
# Perintah berguna:
# \dt                -> daftar semua tabel
# \d programs        -> struktur kolom tabel programs
# SELECT id, name FROM programs LIMIT 10;
# \q                 -> keluar
```

---

## 6. Pengaturan VS Code Agar Ringan di RAM 4 GB

Tambahkan pengaturan berikut di VS Code (`Ctrl + ,` → ikon **Open Settings JSON**):
```json
{
  "files.watcherExclude": {
    "**/.git/objects/**": true,
    "**/node_modules/**": true,
    "**/.next/**": true,
    "**/apps/api/vendor/**": true,
    "**/apps/api/storage/**": true
  },
  "search.exclude": {
    "**/node_modules": true,
    "**/.next": true,
    "**/vendor": true,
    "**/storage": true
  },
  "editor.minimap.enabled": false,
  "telemetry.telemetryLevel": "off"
}
```
Ini drastis mengurangi pemakaian CPU & RAM file watcher VS Code di monorepo Laravel + Next.js.

---

## 7. Flow Coding Terintegrasi: Google AI Studio ↔ GitHub ↔ VS Code ↔ Repo Lokal

Manfaatkan **Google AI Studio** untuk memindahkan beban *vibe coding* / eksperimen ke cloud sehingga laptop 4 GB RAM Anda tetap ringan.

### 7.1 Diagram Alur End-to-End

```text
  ┌─────────────────────────────────────────────────────────────────┐
  │ 1. Tentukan Tugas / Issue (berdasarkan blueprint.md & PR)       │
  └──────────────────────────────┬──────────────────────────────────┘
                                 │
                 ┌───────────────┴───────────────┐
                 ▼                               ▼
  ┌────────────────────────────┐   ┌────────────────────────────────┐
  │ 2A. Google AI Studio       │   │ 2B. VS Code (Linux Mint XFCE)  │
  │     (Cloud Vibe Coding)    │   │     (Ringan, Tanpa Docker)     │
  │  - Draft komponen UI       │   │  - Edit apps/api (Laravel)     │
  │  - Draft logic / SQL / API │   │  - Edit apps/web (Next.js)     │
  │  - Analisis & dokumentasi  │   │  - Tes PHP + Postgres lokal    │
  └─────────────┬──────────────┘   └───────────────┬────────────────┘
                │ Push ke branch terpisah          │ Push ke branch
                │ `ai-studio/<topik>`              │ `feature/<domain>-<desc>`
                ▼                                  │
  ┌────────────────────────────┐                   │
  │ 3. GitHub Repository       │◄──────────────────┘
  │    - main (stabil)         │
  │    - ai-studio/<topik>     │
  │    - feature/<domain>-<desc>
  └─────────────┬──────────────┘
                │ git fetch origin & review diff di VS Code
                ▼
  ┌─────────────────────────────────────────────────────────────────┐
  │ 4. Integrasi & Uji Lokal (PostgreSQL + PHP + Next.js + DBeaver) │
  │  - Ambil hanya file yang dibutuhkan (`git checkout ... -- file`)│
  │  - Jalankan migrate / test / build ringan                       │
  └─────────────────────────────┬───────────────────────────────────┘
                                │ Conventional Commit & Push
                                ▼
  ┌─────────────────────────────────────────────────────────────────┐
  │ 5. GitHub Pull Request → Merge ke main                          │
  └─────────────────────────────────────────────────────────────────┘
```

### 7.2 Aturan Branching (Selaras `blueprint.md`)
- `main` : branch stabil Laravel + Next.js.
- `feature/<domain>-<desc>` : branch kerja lokal di VS Code (contoh: `feature/cbt-autosave`, `feature/workspace-progress`).
- `ai-studio/<topik>` : **branch khusus** hasil push dari Google AI Studio. Jangan push langsung dari AI Studio ke `main` agar file preview Node.js (`server.js`, `src/`, root `package.json`) tidak menimpa backend Laravel.

### 7.3 Membereskan Sisa Merge Conflict di `README.md`
Konflik `package.json` sudah dibereskan. Jika `README.md` masih memiliki marker `<<<<<<< HEAD` ... `>>>>>>>`:
```bash
cd ~/Projects/ams
# Buka README.md di VS Code, hapus marker konflik, simpan, lalu:
git add README.md
git commit -m "chore: resolve merge conflict in README.md"
```

### 7.4 Siklus Kerja Harian (Copy-Paste)
1. **Mulai fitur di lokal:**
   ```bash
   cd ~/Projects/ams
   git checkout main
   git pull origin main
   git checkout -b feature/<domain>-<desc>
   ```
2. **Kerjakan draft / vibe coding di Google AI Studio** → klik tombol **GitHub** → push ke branch **`ai-studio/<topik>`**.
3. **Tarik hasil AI Studio di VS Code (selektif, paling aman):**
   ```bash
   git fetch origin
   git diff --stat HEAD..origin/ai-studio/<topik>

   # Ambil HANYA file yang kamu butuhkan (hindari merge buta ke main):
   git checkout origin/ai-studio/<topik> -- apps/web/src/path/file.tsx
   ```
4. **Uji & verifikasi lokal** (sesuai tabel **Bagian 8**), cek tabel di DBeaver/`psql` bila ada migrasi baru.
5. **Commit & push ke GitHub:**
   ```bash
   git status
   git add .
   git commit -m "feat(domain): deskripsi singkat perubahan"
   git push -u origin feature/<domain>-<desc>
   ```
6. Buat **Pull Request** di GitHub → merge ke `main` → di lokal `git checkout main && git pull origin main && git branch -d feature/<domain>-<desc>`.

---

## 8. Tabel Build & Rebuild Saat Ada Perubahan (Native Tanpa Docker)

| Apa yang Berubah? | Perintah di Linux Mint XFCE |
| :--- | :--- |
| Kode PHP biasa (`apps/api/app/**`) | Otomatis terbaca saat request berikutnya. Jika route/config berubah: `cd apps/api && php artisan optimize:clear` |
| `apps/api/composer.json` / `.lock` | `cd apps/api && composer install --prefer-dist` |
| File migration (`apps/api/database/migrations/**`) | `cd apps/api && php artisan migrate` *(cek tabel di DBeaver/`psql`)* |
| File seeder (`apps/api/database/seeders/**`) | `cd apps/api && php artisan db:seed --class=NamaSeeder` |
| Reset total DB dev (data lokal hilang) | `cd apps/api && php artisan migrate:fresh --seed` |
| Job/Queue handler (hanya jalankan saat perlu) | `cd apps/api && php artisan queue:work --once` *(hemat RAM daripada jalan terus)* |
| Cek daftar route API | `cd apps/api && php artisan route:list --path=api/v1` |
| Jalankan test backend (SQLite in-memory, ringan) | `cd apps/api && composer test` |
| `apps/web/package.json` | `cd apps/web && npm install --no-audit --no-fund` |
| Cek build frontend (hemat RAM) | `cd apps/web && NODE_OPTIONS="--max-old-space-size=1536" npm run build` |
| Cek kontrak program frontend | `cd apps/web && npm run test:program-contract` |
| Selesai ngoding (bebaskan RAM) | Hentikan server (`Ctrl+C`), lalu `sudo systemctl stop postgresql` |

---

## 9. Troubleshooting Khusus Spec Rendah (4 GB RAM)

1. **`Killed` / `JavaScript heap out of memory` saat `npm run build` atau `npm run dev`**
   - Tutup browser tab & DBeaver terlebih dahulu.
   - Pastikan zram/swap aktif (`free -h`).
   - Jalankan dengan batas memori: `NODE_OPTIONS="--max-old-space-size=1536" npm run build`.
2. **`could not find driver` saat `php artisan migrate`**
   - Install ekstensi PostgreSQL untuk PHP: `sudo apt install -y php-pgsql` (atau `php8.3-pgsql` sesuai versi PHP Anda), lalu cek dengan `php -m | grep pgsql`.
3. **DBeaver gagal connect (`Connection refused` di `127.0.0.1:5432`)**
   - PostgreSQL belum nyala: `sudo systemctl start postgresql && sudo systemctl status postgresql`.
4. **Error izin tulis di `apps/api/storage` atau `bootstrap/cache`**
   - `chmod -R 775 ~/Projects/ams/apps/api/storage ~/Projects/ams/apps/api/bootstrap/cache`.
5. **Frontend gagal panggil API (CORS / Network Error)**
   - Pastikan `apps/web/.env.local` berisi `NEXT_PUBLIC_API_URL=http://localhost:8000` (tanpa `/api/v1`).
   - Pastikan `php artisan serve --host=127.0.0.1 --port=8000` sedang berjalan.
   - Jalankan `cd apps/api && php artisan optimize:clear` setelah mengubah `.env`.
6. **Disk cepat penuh**
   - Jalankan berkala: `composer clear-cache`, `npm cache clean --force`, dan `rm -rf apps/web/.next` (bisa di-build ulang kapan saja).
   - Jangan jalankan `npm install` di root project jika Anda hanya mengembangkan `apps/api` dan `apps/web`.
