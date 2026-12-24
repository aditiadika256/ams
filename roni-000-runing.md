superadmin@arkanin.com
password

# Buka terminal di apps/api
cd apps/api
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000

# Buka terminal di apps/web
cd apps/web
NODE_OPTIONS="--max-old-space-size=1536" npm run dev -- --hostname 127.0.0.1

# Hasil Build
Web (Next.js): http://localhost:3000
API (Laravel): http://localhost:8000/api/v1
PostgreSQL (untuk DBeaver): 127.0.0.1:5432 (db: edutech, user: edutech_user)
