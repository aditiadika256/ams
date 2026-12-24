# Roni-001 - Panduan Inisiasi dan Pengujian di Linux Mint XFCE

Panduan ini menjalankan repository `roniyansyah/ams-23-des` secara native di Linux Mint XFCE, tanpa Docker. Sasaran utamanya adalah laptop sekitar 4 GB RAM dan penyimpanan terbatas.

## 1. Gambaran arsitektur lokal

```text
Browser
  ├── http://127.0.0.1:3000
  │     └── Next.js 16 / apps/web
  │           NEXT_PUBLIC_API_URL=http://127.0.0.1:8000
  │
  └── http://127.0.0.1:8000
        └── Laravel 11 / apps/api
              ├── PostgreSQL 127.0.0.1:5432 / database edutech
              ├── cache dan session: database
              ├── queue: database
              └── storage: local
```

Untuk pengujian awal, layanan yang dibutuhkan hanya PostgreSQL, satu server Laravel, dan satu server Next.js. Jangan jalankan Redis, MinIO, Docker, Nginx lokal, DBeaver, atau queue worker jika fitur yang diuji tidak membutuhkannya.

## 2. Persyaratan dan pemeriksaan awal

Perangkat minimum:

- Git dan akses GitHub.
- PHP 8.2+ beserta ekstensi PostgreSQL dan SQLite.
- Composer.
- Node.js 20.9+ dan npm.
- PostgreSQL.
- VS Code dan DBeaver, opsional untuk inspeksi.
- Browser.

Periksa sumber daya sebelum instalasi:

```bash
free -h
df -h
php -v
php -m | grep -E 'pdo_pgsql|pgsql|sqlite'
node --version
npm --version
composer --version
psql --version
```

Pastikan swap atau zram tersedia, khususnya untuk proses `npm install`, `npm run build`, atau `composer install`. `free -h` harus menunjukkan ruang swap/zram atau memory yang tersedia sebelum menjalankan proses berat.

## 3. Pasang tool

Pasang paket dasar dari repository sistem Linux Mint:

```bash
sudo apt update
sudo apt install -y git curl ca-certificates unzip software-properties-common \
  postgresql postgresql-client \
  php-cli php-pgsql php-sqlite3 php-mbstring php-xml php-curl php-zip \
  php-bcmath php-intl
```

Pasang Composer, VS Code, dan Node.js 20.x menggunakan sumber resmi atau paket tepercaya yang kompatibel dengan rilis Linux Mint. Hindari pemasangan beberapa versi PHP atau Node yang tidak diperlukan.

Untuk DBeaver, cukup instal melalui paket resmi Linux jika GUI benar-benar dipakai. Koneksi terminal `psql` adalah alternatif yang jauh lebih ringan.

Matikan PostgreSQL saat tidak dipakai untuk menghemat RAM:

```bash
sudo systemctl disable postgresql
sudo systemctl start postgresql
sudo systemctl status postgresql --no-pager
```

## 4. Ambil repository

Untuk clone baru:

```bash
mkdir -p ~/Project
cd ~/Project
git clone https://github.com/roniyansyah/ams-23-des.git
cd ams-23-des
code .
```

Untuk workspace yang sudah ada:

```bash
cd "/media/roni/Local Disk/www/07_github-arkanin-ams-repoadit"
git status
git fetch origin
git switch main
git pull --ff-only origin main
code .
```

Jangan melakukan pull atau switch branch jika ada perubahan lokal yang belum dipahami. Buat branch fitur dari `main` yang sudah diperbarui:

```bash
git switch -c feature/<domain>-<deskripsi>
```

## 5. Siapkan PostgreSQL lokal

Aktifkan PostgreSQL dan masuk sebagai superuser lokal:

```bash
sudo systemctl start postgresql
sudo -u postgres psql
```

Periksa apakah role dan database sudah ada sebelum membuatnya:

```sql
\du
\l
```

Jika belum ada, buat role dan database khusus pengembangan:

```sql
CREATE ROLE edutech_user LOGIN PASSWORD 'secretpassword';
CREATE DATABASE edutech OWNER edutech_user;
\q
```

Gunakan password lokal yang kuat. Jangan mengubah password atau database milik lingkungan lain. Untuk pengujian PostgreSQL terpisah, buat database `edutech_test` dan jangan pernah mengarahkan suite pengujian ke database development:

```bash
sudo -u postgres createdb -O edutech_user edutech_test
```

## 6. Konfigurasi API Laravel

Dari root repository:

```bash
cd apps/api
composer install --no-interaction --prefer-dist
cp .env.example .env
php artisan key:generate
```

Sesuaikan `apps/api/.env`:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
FRONTEND_URL=http://127.0.0.1:3000

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=edutech
DB_USERNAME=edutech_user
DB_PASSWORD=ganti_password_lokal

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

SANCTUM_STATEFUL_DOMAINS=localhost,127.0.0.1,localhost:3000
SESSION_SECURE_COOKIE=false
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

TELESCOPE_ENABLED=false
```

Pastikan `.env` tidak ikut di-commit:

```bash
git check-ignore -v apps/api/.env
git status --short
```

Atur izin folder runtime:

```bash
chmod -R 775 storage bootstrap/cache
```

Jalankan migrasi dan seeder:

```bash
php artisan migrate --seed
```

`php artisan migrate:fresh --seed` hanya boleh dipakai pada database development/test yang benar-benar boleh dibuat ulang. Perintah ini menghapus seluruh tabel dan data pada database tujuan.

Jalankan cache/session/queue dengan database sehingga tidak memerlukan Redis. Jalankan queue worker hanya saat menguji fitur asynchronous:

```bash
php artisan queue:work --tries=1 --once
```

## 7. Sambungkan DBeaver

Di DBeaver, buat **New Database Connection** → **PostgreSQL**:

- Host: `127.0.0.1`
- Port: `5432`
- Database: `edutech`
- Username: `edutech_user`
- Password: password yang sama dengan `.env`

Pilih **Test Connection**, lalu simpan. DBeaver dipakai untuk inspeksi dan query. Perubahan struktur database harus dilakukan melalui migration, bukan mengubah tabel secara manual.

Alternatif terminal yang ringan:

```bash
psql -h 127.0.0.1 -U edutech_user -d edutech
\dt
\d programs
\q
```

Jika gagal tersambung:

```bash
sudo systemctl status postgresql --no-pager
pg_isready -h 127.0.0.1 -p 5432
```

## 8. Konfigurasi frontend Next.js

Repository tidak menyediakan `.env.example` di `apps/web`. Dari root repository:

```bash
cd apps/web
npm ci --no-audit --no-fund
```

Buat `apps/web/.env.local`:

```dotenv
NEXT_PUBLIC_API_URL=http://127.0.0.1:8000
```

`NEXT_PUBLIC_API_URL` harus berisi origin API tanpa `/api/v1`; client pada aplikasi menambahkan prefix tersebut sendiri. Jangan commit `.env.local`.

Untuk mengurangi penggunaan memori Next.js, gunakan batas heap saat proses dev atau build:

```bash
NODE_OPTIONS="--max-old-space-size=1536" npm run dev -- --hostname 127.0.0.1
```

## 9. Jalankan dan verifikasi aplikasi

Terminal 1:

```bash
cd apps/api
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000
```

Terminal 2:

```bash
cd apps/web
npm run dev -- --hostname 127.0.0.1
```

Alamat aplikasi:

- Web: `http://127.0.0.1:3000`
- API root: `http://127.0.0.1:8000`
- API v1: `http://127.0.0.1:8000/api/v1`

Verifikasi dari terminal lain:

```bash
curl -I http://127.0.0.1:8000
curl -I http://127.0.0.1:3000
curl -i http://127.0.0.1:8000/api/v1/programs
```

## 10. Pengaturan VS Code hemat RAM

Gunakan konfigurasi berikut pada `Settings JSON` VS Code:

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

Pasang hanya ekstensi yang diperlukan, misalnya PHP Intelephense, Tailwind CSS IntelliSense, dan ESLint saat benar-benar dipakai. Tutup DBeaver, browser tab berat, dan server yang tidak diperlukan saat menjalankan build.

## 11. Test, build, dan rebuild

Jalankan satu proses pada satu waktu untuk menghindari swap aktif terus-menerus.

API, suite default SQLite in-memory:

```bash
cd apps/api
composer test
```

Test PostgreSQL hanya pada database test yang terpisah:

```bash
cd apps/api
DB_CONNECTION=pgsql DB_DATABASE=edutech_test php vendor/bin/pest tests/Postgres --compact
```

Web:

```bash
cd apps/web
npm run test:program-contract
npm exec tsc -- --noEmit
NODE_OPTIONS="--max-old-space-size=1536" npm run build
```

Tabel tindakan sesuai jenis perubahan:

| Perubahan | Tindakan |
|---|---|
| Kode PHP `app/**` | Request berikutnya membaca perubahan; jalankan `php artisan optimize:clear` jika route/config/cache berubah |
| `composer.json` atau `composer.lock` | `composer install --prefer-dist --no-interaction` |
| Migration baru | `php artisan migrate` |
| Seeder baru | `php artisan db:seed --class=NamaSeeder` |
| Reset database development/test aman | `php artisan migrate:fresh --seed` |
| Job atau queue handler | `php artisan queue:work --once` untuk satu eksekusi |
| Route API | `php artisan route:list --path=api/v1` |
| `package.json` atau `package-lock.json` | `npm ci --no-audit --no-fund` |
| Kontrak program frontend | `npm run test:program-contract` |
| Perubahan tipe frontend | `npm exec tsc -- --noEmit` |
| Pemeriksaan build frontend | `NODE_OPTIONS="--max-old-space-size=1536" npm run build` |

## 12. Alur kerja Git dan integrasi

Alur aman untuk perubahan biasa:

1. Mulai dari `main` yang bersih dan terbaru.
2. Buat branch `feature/<domain>-<deskripsi>`.
3. Ubah kode, jalankan test yang relevan, lalu periksa `git diff`.
4. Commit ke branch fitur dan push ke GitHub.
5. Buat Pull Request dan review diff sebelum merge ke `main`.

Jika memakai Google AI Studio:

1. Gunakan branch khusus `ai-studio/<topik>`.
2. Jangan push hasil preview Node.js AI Studio langsung ke `main`.
3. Ambil perubahan secara selektif:

```bash
git fetch origin
git diff --stat HEAD..origin/ai-studio/<topik>
git checkout origin/ai-studio/<topik> -- apps/web/src/path/file.tsx
git status
git diff -- apps/web/src/path/file.tsx
```

4. Uji hasil di lingkungan native.
5. Commit ke branch fitur dan buka Pull Request.

Jangan menggabungkan seluruh riwayat atau root AI Studio ke monorepo Laravel/Next.js tanpa review. Periksa terutama `package.json`, `package-lock.json`, `server.js`, dan folder `src/` milik preview.

Setelah merge selesai:

```bash
git switch main
git pull --ff-only origin main
git branch -d feature/<domain>-<deskripsi>
```

## 13. Pemecahan masalah

**API tidak dapat connect PostgreSQL**

- Pastikan `DB_HOST=127.0.0.1`, role, database, dan password `.env` benar.
- Jalankan `sudo systemctl start postgresql`.
- Jalankan `pg_isready -h 127.0.0.1 -p 5432`.
- Jalankan `php artisan optimize:clear`.

**Ekstensi PostgreSQL tidak terbaca**

```bash
php -m | grep -E 'pdo_pgsql|pgsql'
composer check-platform-reqs
sudo apt install -y php-pgsql
```

**Frontend tidak dapat memanggil API**

- Periksa `NEXT_PUBLIC_API_URL=http://127.0.0.1:8000`.
- Pastikan `php artisan serve` masih berjalan.
- Restart Next.js setelah mengubah `.env.local`.
- Jangan menambahkan `/api/v1` pada variabel origin API.

**Build atau dev Next.js crash**

- Tutup DBeaver dan browser tab yang tidak perlu.
- Periksa `free -h` dan `df -h`.
- Jalankan proses satu per satu.
- Gunakan `NODE_OPTIONS="--max-old-space-size=1536"`.
- Untuk pembangunan sementara, berhenti di test dasar jika build penuh belum mendesak.

**Disk cepat penuh**

```bash
df -h
du -sh apps/api/vendor apps/web/node_modules apps/web/.next
composer clear-cache
npm cache clean --force
rm -rf apps/web/.next
```

Jangan menghapus `node_modules`, `vendor`, atau `.next` dalam proses yang sedang berjalan.

**Migration mengubah database yang salah**

- Hentikan perintah yang masih berjalan.
- Pastikan `DB_DATABASE` pada `.env` atau environment perintah menunjuk database yang benar.
- Larang `migrate:fresh --seed` pada database produksi atau data yang harus dipertahankan.

## 14. Checklist siap pengujian

- [ ] Branch dan perubahan yang diuji sudah dipahami.
- [ ] PHP 8.2+, Composer, PostgreSQL, dan Node.js 20.9+ terpasang.
- [ ] PostgreSQL aktif dan database `edutech` development sudah dibuat.
- [ ] `.env` API berisi kredensial lokal dan tidak masuk ke Git.
- [ ] Migration dan seeder berhasil.
- [ ] DBeaver atau `psql` dapat terhubung ke database development.
- [ ] API `:8000` dan Web `:3000` dapat dibuka.
- [ ] Prefix API memakai `/api/v1`.
- [ ] Test relevan dijalankan satu per satu.
- [ ] Hasil test/build dicatat.
- [ ] Database production tidak pernah digunakan untuk pengujian lokal.
