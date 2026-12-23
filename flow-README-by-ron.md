superadmin@arkanin.com
password

Buka terminal di apps/api
php artisan serve --host=127.0.0.1 --port=8000

Buka terminal di apps/web
NODE_OPTIONS="--max-old-space-size=1536" npm run dev


Web (Next.js): http://localhost:3000
API (Laravel): http://localhost:8000/api/v1
PostgreSQL (untuk DBeaver): 127.0.0.1:5432 (db: edutech, user: edutech_user)

SETTING di ENV WEB
NEXT_PUBLIC_API_URL=http://127.0.0.1:8000
NEXT_PUBLIC_APP_NAME=arkanin-backend