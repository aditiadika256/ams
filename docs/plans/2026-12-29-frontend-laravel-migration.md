# Frontend-to-Laravel Migration and Sync Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Migrasikan UI-nih ke apps/web monorepo sambil mengimplementasikan atau menyesuaikan perilaku Laravel 11 yang dibutuhkan, tanpa memindahkan Express, mock data, atau database UI-nih.

**Architecture:** `07-github-arkanin-ams-ui-nih` adalah sumber referensi UI/UX, alur fitur, dan API expectation. Implementasi aktual berada di monorepo: Laravel di `apps/api` dan Next.js di `apps/web`. Setiap perubahan dimulai dari contract-first/backend, lalu frontend menerima API Resource resmi. Express, backend mock, dan fixture UI-nih tidak menjadi source of truth.

**Tech Stack:** Next.js 16, React 19, TypeScript, Tailwind CSS, Radix UI, Zustand, TanStack-style API client existing, Laravel 11 API.

---

## Phase 0: Baseline dan aturan integrasi

**Execution precedence (approved):**
- Kerjakan sinkronisasi UI terlebih dahulu.
- Backend landing/public yang sudah dibuat tetap dipertahankan, tetapi implementasi backend domain berikutnya ditunda sampai UI batch yang relevan selesai.
- Backend hanya disentuh untuk membuka perilaku yang benar-benar dibutuhkan UI, bukan sebagai workstream terpisah yang mendahului frontend.
- Urutan UI: landing → shell/navigation → katalog/Program detail → Workspace → Exam/profile/settings → Admin → kemudian P0/P1 backend.

**Files:**
- Reference: `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/src`
- Reference: `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/roni-*.md`
- Reference: `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/docs/web/UI-style.md`
- Reference: `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/docs/plans`
- Target: `/media/roni/Local Disk/www/07_github-arkanin-ams-repoadit/apps/web/src`
- Contract: `/media/roni/Local Disk/www/07_github-arkanin-ams-repoadit/docs/program-workspace-api.md`

**Rules:**
- Jangan menyalin `server.mjs`, `backend/`, atau dependency Express/Multer/mock.
- Jangan mengganti endpoint Laravel dengan URL atau respons fixture UI-nih.
- Gunakan implementasi monorepo sebagai sumber routing dan API type.
- Gunakan dokumentasi UI-nih sebagai handoff fitur; setiap endpoint harus divalidasi pada route Laravel aktual dan schema database.
- Sinkronkan visual/UX hanya bila tidak melanggar kontrak API aktif.
- Backend-first untuk perubahan perilaku; frontend hanya mengaktifkan UI setelah contract test backend hijau.
- Jalankan perubahan per domain, bukan satu copy seluruh source tree.
- Untuk konflik, backend contract dan type monorepo lebih otoritatif daripada mock UI-nih.

**Gate:**
- Baseline harus mencatat layar yang sama, berbeda, dan hanya ada pada satu repository.
- Baseline harus memisahkan perbaikan UI dari penambahan fitur backend.
- Setiap fitur baru harus punya route, request schema, resource/response shape, permission, migration, dan test.
- Worktree harus bersih atau perubahan pengguna yang ada sudah dicatat sebelum edit.

**Reference documents:**
- `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/docs/api/ai-studio-ui-api-spec.md`
- `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/docs/plans/2026-12-27-ai-studio-next16-api-port.md`
- `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/docs/plans/2026-08-20-program-workspace-refactor-implementation.md`
- `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/docs/plans/2026-08-21-program-workspace-prd-closure-implementation.md`
- `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/docs/plans/2026-11-15-cbt-master-assessment-spec.md`
- `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/docs/plans/PRD-ams-admin-menus.md`

## Task 1: Crosscheck route Laravel aktual

**Files:**
- Reference: `apps/api/routes/api.php`
- Reference: `apps/api/app/Domain`
- Reference: `apps/api/database/migrations`
- Reference: `docs/api/ai-studio-ui-api-spec.md`

**Step 1: Crosscheck P0**

Bandingkan route aktual UI-nih dan Laravel untuk:
- missions dan gamification;
- points PIN;
- program tags public;
- checkout configuration dan voucher;
- order cancellation/refund;
- store cancel/confirm/refund;
- wallet transaction detail.

**Step 2: Crosscheck P1**

Bandingkan route aktual untuk:
- workspace schedule preferences;
- schedule note dan undo/redo;
- schedule quotas;
- available mentor slots;
- student/mentor/admin booking requests;
- workspace schedules dan certificates.

**Step 3: Klasifikasikan hasil**

Setiap endpoint diberi status `exists`, `shape-differs`, `missing`, atau `deferred`.
Catat ownership, permission, database source, dan resource shape untuk setiap endpoint.

**Verification:**
```bash
cd apps/api
php artisan route:list --path=api/v1
php artisan migrate:status
```

Expected: baseline route dan database diketahui; tidak ada endpoint dialihkan ke mock.

## Task 2: Implementasi backend P0 contract

**Files:**
- Create: feature tests and supporting migrations/models/actions/resources per domain
- Modify: `apps/api/routes/api.php`
- Modify: `apps/api/app/Domain`
- Modify: matching frontend API client and types after backend is verified

**Step 1: Missions dan gamification**

Tambah contract dan feature test untuk:
- `GET /api/v1/missions/me`
- `POST /api/v1/missions/streak/check-in`
- `POST /api/v1/missions/{missionId}/claim`

Gunakan unique guards, transaction, server-authoritative rank/exp/streak/badge state, dan ownership check.

**Step 2: Checkout, voucher, dan order transitions**

Tambah contract untuk checkout config, voucher validation, order cancel/refund, dan store cancel/confirm/refund.
Server wajib memvalidasi subtotal, scope, voucher, ownership, status transition, dan idempotency.

**Step 3: Points PIN dan wallet detail**

Tambahkan `POST /api/v1/points/pin` dan `GET /api/v1/wallet/transactions/{id}`.
Hash PIN, jangan mengembalikan plaintext PIN, dan batasi detail ke pemilik transaksi.

**Verification:**
```bash
cd apps/api
php artisan test --testsuite=Feature
./vendor/bin/pint --test
php artisan route:list --path=api/v1
```

Expected: P0 feature tests hijau, route memiliki auth/permission yang tepat, dan response shape konsisten.

## Task 3: Implementasi backend P1 scheduling dan booking

**Files:**
- Create: migrations/models/actions/requests/resources/controllers/tests
- Modify: `apps/api/routes/api.php`
- Reference: schedule and booking UI documentation in UI-nih

**Step 1: Workspace preferences dan notes**

Implementasikan schedule preferences, schedule note save/undo/redo, dan schedule quotas.

**Step 2: Mentor slots dan booking lifecycle**

Implementasikan mentor slot listing, student booking create/list/cancel, mentor review, serta admin review.

**Step 3: Transaction and concurrency**

Gunakan database transaction, row lock, unique constraint, and idempotency keys for slot/capacity mutations.
PostgreSQL race test wajib untuk overlap, slot exhausted, and duplicate booking.

**Verification:**
```bash
cd apps/api
php artisan test
./vendor/bin/pint --test
```

Untuk concurrency:
```bash
docker compose -p ams_program_workspace -f ops/docker-compose.yml exec -T -e DB_CONNECTION=pgsql -e DB_DATABASE=edutech_test api php vendor/bin/pest --configuration phpunit.pgsql.xml --compact
```

## Task 4: Buat matriks perbedaan route dan komponen

**Files:**
- Create: `docs/frontend-sync-inventory.md`

**Step 1: Inventory route**

Bandingkan `src/app` pada kedua repository dan catat:
- route identik;
- route hanya ada pada UI-nih;
- route hanya ada pada monorepo;
- route identik yang file implementation-nya berbeda.

**Step 2: Inventory komponen**

Bandingkan `src/components`, `src/store`, `src/types`, `src/lib`, dan `public`.
Catat komponen UI yang benar-benar perlu dipindahkan, komponen yang sudah setara, serta komponen yang masih bergantung pada mock backend.

**Step 3: Inventory kontrak**

Untuk setiap perbedaan domain, catat endpoint monorepo yang relevan, expected response, permission, dan status/field aktif.
Prioritas pembanding:
- Programs dan Workspace;
- Checkout dan Order;
- Store dan Wallet;
- Exams;
- Profile dan Settings;
- Admin.

**Verification:**
- Jalankan diff yang dituju dan pastikan daftar inventory dapat ditelusuri ke file aktual.
- Jangan mulai port sampai tidak ada lagi ambiguity tentang endpoint atau field.

## Task 5: Sahkan baseline global dan design system

**Files:**
- Reference: `apps/web/src/app/globals.css`
- Reference: `apps/web/src/components/ui`
- Reference: `apps/web/src/components/layout`
- Reference: `/media/roni/Local Disk/www/07-github-arkanin-ams-ui-nih/docs/web/UI-style.md`
- Test: `apps/web/tests`

**Step 1: Sahkan perbedaan shell**

Bandingkan layout, header, footer, bottom navigation, theme, loading, dan alert provider.
Daftar perubahan visual yang akan diterapkan ke monorepo tanpa mengubah route.

**Step 2: Sahkan design system**

Bandingkan komponen dasar dan variannya.
Gunakan komponen monorepo sebagai base; port styling atau variant UI-nih hanya bila tidak menambah dependency.

**Step 3: Sahkan assets**

Pindahkan hanya aset publik yang tidak ada di monorepo dan benar-benar dirujuk UI target.
Jangan menyalin folder aset secara membabi-buta.

**Verification:**
```bash
cd apps/web
npm run test:program-contract
npm run lint
npm run build
```

Expected: baseline monorepo lulus sebelum sinkronisasi.

## Task 6: Sinkronkan domain public dan user

**Priority order:**
1. Landing and layout.
2. Programs and catalog.
3. Checkout and orders.
4. Store and wallet.
5. Workspace and scheduling.
6. Profile, settings, notifications, and missions.
7. Exams.
8. Admin.

**Per domain steps:**
1. Buat atau update test kontrak untuk route/domain yang akan berubah.
2. Bandingkan page, store, type, dan child components terhadap UI-nih.
3. Implementasikan perubahan minimal di monorepo.
4. Ganti mock-only behavior dengan API monorepo.
5. Periksa loading, empty, error, permission, dan unauthorized states.
6. Jalankan test domain dan build.
7. Commit domain secara terpisah.

**Verification per domain:**
```bash
cd apps/web
npm run test:program-contract
npm run lint
npm run build
```

Untuk domain yang memiliki Playwright atau test browser, jalankan test terkecil yang mencakup happy path dan satu error state.

## Task 7: Sinkronkan fitur admin

**Files:**
- Target: `apps/web/src/app/admin`
- Target: `apps/web/src/components/admin`
- Reference: matching UI-nih routes and views
- Contract: Laravel admin endpoint, permission, and audit reason

**Step 1: Map admin menu**

Pastikan menu UI-nih tidak menambahkan route yang belum didukung backend.
Untuk menu tidak didukung, statusnya `deferred` dengan dokumentasi yang jelas.

**Step 2: Port shell dan layout**

Sinkronkan sidebar, header, tabs, breadcrumb, dan responsiveness terlebih dahulu.

**Step 3: Port CRUD domain**

Urutan:
- Programs;
- Components and content;
- Assessment;
- Users, roles, permissions;
- Mentors;
- Store and finance;
- Media and CMS;
- Schedule and monitoring.

**Step 4: Preserve backend behavior**

Pertahankan:
- optimistic locking bila ada;
- audit reason;
- permission checks;
- decimal string untuk uang;
- machine-readable conflict response;
- idempotency key untuk action sensitif.

**Verification:**
- Build pass.
- Test kontrak pass.
- Tidak ada route admin baru yang memanggil endpoint mock atau Express.

## Task 8: Sinkronkan API types dan state

**Files:**
- Target: `apps/web/src/lib/api.ts`
- Target: `apps/web/src/store`
- Target: `apps/web/src/types`

**Step 1: Audit drift**

Bandingkan shape response UI-nih dengan API type monorepo.
Hapus asumsi field yang tidak ada pada contract aktif.

**Step 2: Normalize money and dates**

Pastikan nilai uang tetap decimal string dan convert hanya pada presentation.
Pastikan field datetime tidak dikonversi secara in-repository dengan timezone asumsi.

**Step 3: Normalize errors**

Gunakan response/error handling monorepo untuk `400`, `401`, `403`, `409`, dan `422`.
Tampilkan machine-readable code dan context sesuai contract, bukan langsung menampilkan raw payload.

**Verification:**
```bash
cd apps/web
npm run lint
npm run test:program-contract
```

## Task 9: Uji end-to-end dan responsivitas

**Flows:**
- Katalog dan detail Program;
- Checkout dan status Order;
- Free enrollment dan voucher redemption;
- Workspace, component access, dan schedule;
- Exam start dan attempt;
- Profile dan settings;
- Admin Programs dan lifecycle;
- Unauthorized dan forbidden states.

**Desktop:**
- 1440 px;
- 1024 px.

**Mobile:**
- 390 px;
- 360 px.

**Verification:**
```bash
docker compose -p ams_program_workspace -f ops/docker-compose.yml run --rm --no-deps web npm run test:program-contract
docker compose -p ams_program_workspace -f ops/docker-compose.yml run --rm --no-deps web npm run build
docker compose -p ams_program_workspace -f ops/docker-compose.yml exec api php artisan migrate:fresh --seed
```

Catatan: migration fresh hanya dijalankan pada database development/test yang aman dibuat ulang.

## Task 10: Handoff dan review

**Files:**
- Update: `docs/frontend-sync-inventory.md`
- Update: `apps/web/README.md` if run/development behavior changes

**Step 1: Review diff**

Pastikan tidak ada file Express/mock/backend yang tersentuh.
Pastikan hanya perubahan frontend yang benar-benar dibutuhkan.

**Step 2: Review regression**

Pastikan:
- route lama tidak hilang;
- API contract tidak diganti;
- permission tidak dilemahkan;
- tampilan mobile tidak merusak desktop;
- build dan lint lulus.

**Step 3: Final verification**

```bash
cd apps/web
npm run lint
npm run test:program-contract
npm run build
```

## Deliverables

- Rencana inventori per route dan komponen.
- Sinkronisasi visual/UX domain per commit.
- Type/store/API client tetap kompatibel dengan backend monorepo.
- Test kontrak dan browser/Playwright untuk perubahan kritikal.
- Dokumentasi fitur yang sengaja ditunda atau dibatasi backend.

## Rollback

Setiap domain diselesaikan dalam commit atau PR terpisah.
Rollback dilakukan melalui revert commit domain, bukan mengembalikan seluruh source UI-nih.
Jika backend belum mendukung fitur UI-nih, fitur tersebut tetap ditunda daripada memakai fixture atau mock permanen.

## Verification follow-up — 30 December 2026

- Migrations, including `passing_grade`, were applied to the isolated local `edutech_test` PostgreSQL database. No deployment-target migration was run.
- PostgreSQL concurrency suite passed 8 tests (33 assertions), including wallet withdrawal and Store refund races.
- A Store refund race exposed a stale-status issue; the refund now rechecks eligibility under its row lock.
- The full Laravel feature suite passed 234 tests (1313 assertions); the Store/points subset passed 12 tests (60 assertions).
- Remaining: deployment migration, broader route permission/ownership/response-shape checks, workspace booking duplicate/race coverage, admin payload verification, and browser runtime/responsive checks.
- Laravel config cache can override DB environment variables. Use a temporary nonexistent `APP_CONFIG_CACHE` path for local test database commands.

## Booking verification follow-up — 31 December 2026

- Booking contract tests passed: 6 tests / 85 assertions, covering Student/Admin/Mentor ownership and lifecycle, escrow, installment quota, and legacy response compatibility.
- PostgreSQL booking concurrency test passed: 1 test / 14 assertions on the isolated `edutech_test` database, covering one booking per slot, overlapping requests, and competing Admin decisions.
- Frontend TypeScript check and Next.js production build passed; touched PHP files pass Pint.
- Remaining: deployment migration, broader route/branch ownership and admin payload verification, and browser runtime/responsive smoke.

## Assessment authorization follow-up — 31 December 2026

- Live proctor view/control permissions are covered by feature tests.
- Cross-user exam attempt access is denied for questions, autosave, submit,
  and result endpoints.
- The autosave request no longer validates question existence before attempt
  ownership, preventing cross-user validation leakage.
- CBT blueprint and answer-key suites passed 16 tests / 101 assertions.
