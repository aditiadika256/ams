# Alur Bisnis & Perilaku Website AMS — Analisis Kode

Dokumen ini mendokumentasikan perilaku website AMS berdasarkan kode aktual pada backend Laravel dan frontend Next.js. Dokumen ini bukan klaim bahwa seluruh menu sudah benar atau siap produksi; bagian yang berasal dari pola kode, asumsi implementasi, dan celah yang perlu diverifikasi ditandai secara eksplisit.

## 1. Ringkasan arsitektur

AMS merupakan monorepo dengan dua aplikasi utama:

- Frontend: `apps/web`, Next.js App Router, Zustand, dan API client Axios/fetch berbasis `apps/web/src/lib/api.ts`.
- Backend: `apps/api`, Laravel, Sanctum, Spatie Permission/Role, Eloquent, dan OpenAPI annotations.
- Integrasi utama: frontend memanggil API `/api/v1/*`; identitas berbasis Bearer token yang disimpan frontend.
- Pembatasan: otorisasi backend didukung Sanctum, permission middleware, policy/action, dan cek kepemilikan; navigasi frontend bukan satu-satunya boundary keamanan.

```mermaid
flowchart LR
    Guest["Guest"] --> Public["Halaman publik\nBeranda, katalog, detail, store"]
    Member["Member terautentikasi"] --> Account["Dashboard, profil, order, wallet"]
    Member --> Catalog["Program/store"]
    Catalog --> Checkout["Checkout"]
    Checkout --> Payment["Pembayaran / gateway / manual"]
    Payment --> Order["Order paid"]
    Order --> Access["ProgramAccess"]
    Access --> Workspace["Workspace/Siswa"]
    Workspace --> Learning["Materi, jadwal, CBT, presensi"]
    Learning --> Completion["Progress & sertifikat"]

    Staff["Role staf/admin/mentor"] --> Admin["Admin console"]
    Staff --> Mentor["Mentor workspace"]
    Proctor["Proctor"] --> Monitor["Live proctoring"]
    Finance["Finance"] --> Reconcile["Order, transaksi, withdrawal"]
```

## 2. Entry point frontend dan navigasi global

### 2.1 Root layout

File utama:

- `apps/web/src/app/layout.tsx`
- `apps/web/src/components/layout/MainLayout.tsx`
- `apps/web/src/components/layout/TopBar.tsx`
- `apps/web/src/components/layout/BottomNavigation.tsx`
- `apps/web/src/components/theme-provider.tsx`
- `apps/web/src/components/ThemeInitializer.tsx`
- `apps/web/src/components/auth/IdleTimerProvider.tsx`

`RootLayout` membungkus seluruh halaman dengan theme, alert, idle timer, dan `MainLayout`.

`MainLayout` menyembunyikan TopBar/BottomNavigation pada:

- halaman auth;
- sesi exam `/exams/session`;
- seluruh `/admin`.

Pada halaman biasa, konten diberi offset atas dan container standar. Footer hanya ditampilkan di beranda.

### 2.2 Navigasi desktop dan mobile

TopBar dan BottomNavigation:

- mengambil menu dari API menu berdasarkan layout `users`;
- menggunakan daftar default jika data dinamis kosong;
- menyembunyikan `/workspace` untuk guest;
- menampilkan menu tambahan akun/statistik hanya untuk user terautentikasi.

Default desktop saat ini adalah Beranda, Workspace, Programs, dan Store. Default mobile adalah Beranda, Programs, Workspace, Store, dan Notification.

Guest dapat membuka halaman publik; frontend menyembunyikan Workspace tetapi bukan menggantikan proteksi backend.

## 3. Autentikasi

### 3.1 File terkait

Frontend:

- `apps/web/src/app/auth/login/page.tsx`
- `apps/web/src/app/auth/register/page.tsx`
- `apps/web/src/app/auth/google/callback/page.tsx`
- `apps/web/src/store/useAuthStore.ts`
- `apps/web/src/types/auth.ts`
- `apps/web/src/components/ProtectedRoute.tsx`
- `apps/web/src/lib/session.ts`
- `apps/web/src/lib/api.ts`, bagian `auth`

Backend:

- `apps/api/routes/api.php`, route `auth/*`
- `apps/api/app/Domain/Auth/AuthController.php`
- `apps/api/app/Http/Requests/Auth/RegisterRequest.php`
- `apps/api/app/Http/Requests/Auth/LoginRequest.php`
- `apps/api/app/Http/Resources/UserResource.php`
- `apps/api/app/Models/User.php`
- `apps/api/database/seeders/RolesSeeder.php`

### 3.2 Registrasi

Form registrasi memvalidasi:

- nama minimal 3 karakter pada frontend;
- email valid;
- password minimal 8 karakter;
- password confirmation harus sama.

Backend `RegisterRequest` mensyaratkan:

- nama;
- email unik dan valid;
- password dengan minimal 8 karakter, huruf, dan angka;
- password confirmation.

Alur:

```mermaid
sequenceDiagram
    actor Guest
    participant UI as Register Page
    participant Store as useAuthStore
    participant API as AuthController
    participant DB as users + RBAC

    Guest->>UI: Isi nama/email/password
    UI->>Store: register(data)
    Store->>API: POST /api/v1/auth/register
    API->>DB: Validasi email dan buat user
    API->>DB: assignRole('member')
    API->>API: Terbitkan Sanctum token
    API-->>Store: user, roles, permissions, token
    Store-->>UI: Simpan token/session dan redirect dashboard
```

Registrasi langsung member, bukan student. Ini penting: akun baru yang terdaftar bukan otomatis dianggap peserta program. Status “siswa” dalam website dapat bermakna memiliki `ProgramAccess`, sekaligus dapat bermakna memiliki role `student`; implementasi saat ini tidak menyinkronkan keduanya secara otomatis.

### 3.3 Login

Login memvalidasi email dan password. Setelah sukses:

- backend mengeluarkan Sanctum token;
- frontend menyimpan token pada `localStorage`;
- state Zustand menyimpan user dan status autentikasi;
- `IdleTimerProvider`/session logic mengelola masa sesi;
- pengguna dengan role admin diarahkan frontend ke `/admin`;
- role non-admin diarahkan ke `/dashboard`.

Daftar role admin yang dikenali frontend login meliputi `superadmin`, `admin`, `direktur`, `manajer_cabang`, `admin_keuangan`, `admin_cabang`, `admin_kemitraan`, `admin_operasional`, `admin_teknologi`, dan `admin_pemasaran`. `admin` tidak tampak dalam role seeder utama, sehingga harus dianggap variasi kompatibilitas atau data dinamis, bukan role seeded standar.

### 3.4 Google OAuth

Frontend mengarahkan browser ke URL Google dari backend. Callback menerima token dan memanggil callback handler auth store, kemudian memuat user.

Backend route yang terhubung:

- `GET /api/v1/auth/google`
- `GET /api/v1/auth/google/callback`

Perilaku sukses bergantung pada konfigurasi Google dan user matching/creation backend.

### 3.5 ProtectedRoute

`apps/web/src/components/ProtectedRoute.tsx`:

- mengarahkan ke login jika tidak ada token/user;
- mencoba `fetchUser` jika token ada;
- dapat memeriksa permission atau roles jika diberikan;
- menampilkan PageLoader saat auth loading.

Halaman seperti workspace dan dashboard membungkus konten dengan protected route. `/admin` saat ini hanya menggunakan `ProtectedRoute` tanpa role/permission prop, sehingga UI gate dasar tidak setara dengan otorisasi backend per route.

### 3.6 Skenario auth

| Skenario | Perilaku |
| --- | --- |
| Guest membuka `/workspace` | Workspace disembunyikan pada nav dan route protected mengarahkan login |
| Member membuka detail program berbayar | Bisa diarahkan login atau checkout sesuai `isAuthenticated` |
| Member membuka program gratis | Endpoint free enrollment dapat membuat/menghubungkan akses |
| Sesi berakhir | Frontend dapat mengarahkan ke login dengan reason session_expired |
| Registrasi sukses | Akun mendapat role `member` |
| Login admin | Frontend mengarahkan `/admin`; hak akhir tetap ditentukan permission backend |

## 4. Role, permission, dan guest

### 4.1 Guest

Guest tidak merupakan role RBAC terdaftar. Guest adalah state frontend ketika `isAuthenticated === false`.

Akses publik yang tampak:

- beranda;
- katalog program;
- detail program publik;
- store katalog;
- detail produk store publik;
- halaman verifikasi sertifikat;
- register/login dan beberapa halaman public lainnya.

Frontend:

- menyembunyikan Workspace;
- mengarahkan checkout ke login;
- dapat menampilkan katalog dan detail.

Backend juga harus menjaga visibility/status program/product; frontend tidak boleh dianggap sebagai access control.

### 4.2 Role seeded

`RolesSeeder.php` mendefinisikan role berikut:

- superadmin;
- direktur;
- manajer_cabang;
- admin_keuangan;
- admin_cabang;
- admin_operasional;
- admin_akademik;
- proctor;
- mentor_utama;
- mentor_harian;
- admin_kemitraan;
- admin_teknologi;
- admin_pemasaran;
- member;
- student.

Kemungkinan ada variasi legacy seperti `mentor`, `admin`, atau `super_admin` pada kode tertentu; ini adalah risiko konsistensi dan perlu diselaraskan.

### 4.3 Matriks perilaku ringkas

| Role/state | Kemampuan inti menurut kode |
| --- | --- |
| Guest | Melihat halaman publik, katalog, detail; checkout memerlukan login |
| Member | Dashboard, profil, bisa membeli/menjadi owner order dan membuka fitur akun |
| Student | Role baseline pembelajaran/presensi/CBT, tetapi pada data aktual status peserta sering ditentukan oleh `ProgramAccess`, bukan role saja |
| Mentor utama/harian | Dashboard learning, siswa, konten, jadwal, operasi mentor |
| Proctor | Monitor/proctoring, sesi, hasil sesuai permission |
| Admin akademik | Assessment, blueprint, materi, program sesuai permission |
| Admin cabang/manajer cabang | Branch, users, schedule/room/evaluasi sesuai permission |
| Admin keuangan | Finance report/order/invoice/transaction/withdrawal/installment |
| Admin operasional | Operasi program/batch/session/enrollment/monitor/certificate |
| Admin teknologi | Settings, menu, documentation, database |
| Admin pemasaran | CMS, landing, voucher, store |
| Superadmin/direktur | Semua permission pada seeder |

### 4.4 “Member” versus “Student”

Tidak ada konversi otomatis yang ditemukan dari role `member` ke `student` ketika order dibayar atau program gratis didaftarkan. Pendaftaran program menghasilkan `ProgramAccess`, sedangkan role `student` harus diberikan melalui mekanisme user management atau proses lain.

Dengan demikian model perilaku yang paling aman untuk dokumentasi adalah:

- **Member:** akun login dengan role umum.
- **Peserta/Student secara bisnis:** member yang memiliki `ProgramAccess` aktif untuk program tertentu.
- **Student sebagai RBAC role:** role khusus yang mungkin diberikan untuk permission tertentu.

Business UI seharusnya memutuskan hak workspace dari ProgramAccess/entitlement, bukan hanya nama role. Namun tidak semua controller/menu saat ini menjamin hal itu; perlu audit.

## 5. Beranda

File:

- `apps/web/src/app/page.tsx`
- `apps/web/src/components/layout/MainLayout.tsx`
- `apps/web/src/components/layout/Footer.tsx`

Beranda memanggil katalog program untuk menampilkan program unggulan maksimal empat.

Perilaku guest/member:

- sama untuk konten publik utama;
- TopBar dapat menampilkan status dan menu akun berbeda;
- CTA dapat mengarah ke login atau area pengguna sesuai auth state.

Skenario: Guest membuka beranda → melihat promosi/program → membuka detail program → bila akan mengambil program berbayar, diarahkan login dan kembali ke rute yang dituju.

## 6. Program

### 6.1 File frontend

- `apps/web/src/app/programs/page.tsx`
- `apps/web/src/app/programs/[id]/page.tsx`
- `apps/web/src/components/programs/ProgramCard.tsx`
- `apps/web/src/components/programs/ProgramPreviewModal.tsx`
- `apps/web/src/components/programs/ProgramLearningPathView.tsx`
- `apps/web/src/store/useSalesStore.ts`
- `apps/web/src/store/useCartStore.ts`
- `apps/web/src/types/sales.ts`

### 6.2 File backend

- `apps/api/routes/api.php`, route `programs/*`
- `apps/api/app/Domain/Sales/ProgramController.php`
- `apps/api/app/Queries/ProgramCatalogQuery.php`
- `apps/api/app/Models/Program.php`
- `apps/api/app/Enums/ProgramStatus.php`
- `apps/api/app/Enums/ProgramVisibility.php`

### 6.3 Perilaku katalog

Katalog memuat filter pencarian, kategori, mode, tag database, sorting, pagination, dan view grid/list.

Backend catalog action membatasi program yang dapat dibeli berdasarkan:

- status Published;
- visibility Public atau Unlisted;
- tidak archived.

Halaman publik dapat menampilkan program tanpa authentication.

### 6.4 Detail dan enrollment

Detail program dapat memilih batch terbuka. Harga efektif berasal dari `batch.price_override` atau `program.base_price`.

```mermaid
flowchart TD
    A["Buka detail program"] --> B{"Sudah login?"}
    B -->|Belum| C["Redirect login dengan redirect rute"]
    B -->|Ya| D{"Harga efektif?"}
    D -->|"0"| E["POST free enrollment"]
    E --> F["Buat/resolve ProgramAccess"]
    F --> G["Buka Workspace Access"]
    D -->|"> 0"| H["Buat parameter program/batch"]
    H --> I["Buka checkout"]
```

Program gratis diarahkan langsung ke free enrollment. Program berbayar diarahkan ke checkout.

Guest dapat melihat detail tetapi tindakan akuisisi memerlukan login.

## 7. Checkout dan order

### 7.1 File frontend

- `apps/web/src/app/checkout/page.tsx`
- `apps/web/src/app/checkout/program/page.tsx`
- `apps/web/src/components/checkout/StepCheckoutFlow.tsx`
- `apps/web/src/store/useCartStore.ts`
- `apps/web/src/store/useSalesStore.ts`

### 7.2 File backend

- `apps/api/routes/api.php`, `orders/*`, `payments/*`, `access/*`, `checkout/*`
- `apps/api/app/Domain/Sales/OrderController.php`
- `apps/api/app/Actions/Orders/CreateOrder.php`
- `apps/api/app/Actions/Access/ConfirmPaidOrder.php`
- `apps/api/app/Actions/Access/GrantProgramAccess.php`
- `apps/api/app/Actions/Access/GrantCollectionAccesses.php`
- `apps/api/app/Models/Order.php`
- `apps/api/app/Models/OrderItem.php`

Checkout program memiliki langkah:

1. tentukan program;
2. catatan pesanan;
3. voucher;
4. pembayaran;
5. rincian akhir.

Checkout akan redirect guest ke login sambil menyimpan rute checkout pada query `redirect`.

### 7.3 Create order

`CreateOrder` memvalidasi:

- program Published, visibility Public/Unlisted, tidak archived;
- batch Open;
- batch milik program yang dipilih;
- unit price dan quantity;
- membuat `Order` dengan status awal pending.

Skenario:

```mermaid
sequenceDiagram
    actor Member
    participant UI as Checkout
    participant API as OrderController
    participant Create as CreateOrder
    participant DB as Orders
    participant Payment as Gateway/Manual

    Member->>UI: Pilih program/batch/voucher/payment
    UI->>API: POST /api/v1/orders
    API->>Create: handle(data,user)
    Create->>DB: Lock/validate program & batch
    Create->>DB: Create pending order + items
    DB-->>UI: Order
    UI->>Payment: Proses provider/manual
    Payment-->>API: Callback/status
```

Order pending belum berarti peserta mempunyai akses. Akses diberikan saat pembayaran terkonfirmasi atau manual confirmation berhasil.

### 7.4 Pembayaran terkonfirmasi

`ConfirmPaidOrder`:

- mengunci Order;
- memeriksa total Order sama dengan nominal callback;
- untuk setiap item, memanggil grant access;
- memberi collection child access bila program memiliki relasi outgoing collection;
- mengubah order menjadi paid bila belum;
- mencoba award cashback points.

`GrantProgramAccess`:

- mengunci/validasi user dan program;
- menyelesaikan periode akses;
- mengunci batch dan mengecek kapasitas;
- menentukan status Waiting atau Active;
- membuat `ProgramAccess`;
- mencatat audit/event.

Transition `WAITING -> ACTIVE/EXPIRED/REVOKED`, `ACTIVE -> COMPLETED/EXPIRED/SUSPENDED/REVOKED`, dan `SUSPENDED -> ACTIVE/REVOKED`. Tidak ada transition dari COMPLETED/EXPIRED/REVOKED.

### 7.5 State machine order ringkas

Dokumen backend mencantumkan status pending/paid/expired/failed pada endpoint orders. Cancel/refund di endpoint lain perlu dicek terhadap implementasi aktual dan tidak boleh diasumsikan konsisten jika route belum memiliki test/state machine.

## 8. Free enrollment

Route:

- `POST /api/v1/access/free-enrollments`
- `POST /api/v1/access/redeem-voucher`
- `POST /api/v1/access/redeem-enrollment-code`

Frontend detail program memanggil `apiClient.access.freeEnroll` untuk program dengan harga efektif nol.

Skenario:

1. Member login membuka program gratis.
2. Frontend memanggil free enrollment.
3. Backend memvalidasi availability dan membuat/resolve access.
4. Frontend membuka rute `/workspace/accesses/{accessId}`.

Guest tidak dapat langsung mendaftar; guest diarahkan login.

## 9. Workspace dan peserta

### 9.1 File frontend

- `apps/web/src/app/workspace/page.tsx`
- `apps/web/src/app/workspace/accesses/[accessId]/page.tsx`
- `apps/web/src/components/workspace/**`
- `apps/web/src/store/useWorkspaceStore.ts`
- `apps/web/src/types/workspace.ts`

### 9.2 File backend

- `apps/api/routes/api.php`, prefix `workspace/*`
- `apps/api/app/Domain/Workspace/**`
- `apps/api/app/Actions/Access/**`
- `apps/api/app/Queries/WorkspaceQuery.php`
- `apps/api/app/Models/ProgramAccess.php`
- `apps/api/app/Policies/ProgramAccessPolicy.php`

Workspace protected. Halaman utama menampilkan program access, status, progress, jadwal, materi, dan tab lain sesuai komponen.

Status access frontend adalah:

- WAITING;
- ACTIVE;
- COMPLETED;
- EXPIRED;
- SUSPENDED;
- REVOKED.

### 9.3 Business meaning peserta

ProgramAccess adalah unit entitlements:

- siapa user;
- program/batch mana;
- source akses;
- status;
- periode aktif;
- progress;
- program/batch metadata.

Karena itu, seorang member yang memiliki access aktif adalah “peserta” dalam konteks program meskipun role RBAC belum menjadi `student`.

Workspace seharusnya memeriksa kepemilikan access dan policy; frontend route guard saja tidak cukup.

### 9.4 Skenario peserta

```mermaid
flowchart TD
    A["Member login"] --> B["Workspace"]
    B --> C["List ProgramAccess milik user"]
    C --> D{"Status access?"}
    D -->|WAITING| E["Belum mulai / tunggu periode"]
    D -->|ACTIVE| F["Akses materi dan sesi"]
    D -->|SUSPENDED| G["Akses dibatasi"]
    D -->|COMPLETED| H["Progress selesai/certificate rules"]
    D -->|EXPIRED/REVOKED| I["Tidak dapat mengakses konten"]
    F --> J["Materi, progress, jadwal, CBT"]
```

## 10. Materi, progress, dan jadwal

Workspace mengakses komponen program dan kontennya:

- `GET /workspace/accesses/{programAccess}/curriculum`
- `GET /workspace/accesses/{programAccess}/components/{programComponent}/contents`
- submit konten;
- complete lesson;
- media asset;
- mentor reservations;
- session updates.

Backend/Action terkait:

- `apps/api/app/Actions/Access/CalculateProgramProgress.php`
- `apps/api/app/Actions/Access/RecordProgramActivity.php`
- `apps/api/app/Actions/Access/EvaluateProgramCompletion.php`
- `apps/api/app/Actions/Components/**`
- `apps/api/app/Domain/Workspace/**`

Skenario: peserta membuka lesson → backend mencatat aktivitas/progress → completion dapat dievaluasi → certificate rules dan status access dapat dipengaruhi.

Jadwal dan presensi juga memiliki flow terpisah:

- mentor memiliki available time;
- student dapat reservasi/booking;
- schedule component menghasilkan sesi;
- check-in QR/PIN/manual;
- attendance dan evaluation dapat memengaruhi completion.

File utama:

- `apps/api/app/Domain/Learning/ScheduleComponentController.php`
- `apps/api/app/Domain/Learning/SessionAttendanceController.php`
- `apps/api/app/Domain/Learning/MentorScheduleController.php` bila ada;
- `apps/api/app/Models/PhysicalRoom.php`
- `apps/api/app/Models/ProgramSessionDefinition.php`
- `apps/api/app/Models/ScheduledClassSession.php`
- `apps/api/app/Models/SessionAttendanceRecord.php`

## 11. CBT dan exam

### 11.1 Frontend

- `apps/web/src/app/exams/page.tsx`
- `apps/web/src/app/exams/[packageId]/page.tsx`
- `apps/web/src/app/exams/session/[attemptId]/page.tsx`
- `apps/web/src/app/exams/result/[attemptId]/page.tsx`
- `apps/web/src/store/useExamStore.ts`

### 11.2 Backend

- `apps/api/routes/api.php`, prefix `assessment/*` dan `exams/*`
- `apps/api/app/Domain/CBT/**`
- `apps/api/app/Support/CBT/QuestionScorer.php`
- `apps/api/app/Models/Question.php`
- `apps/api/app/Models/QuestionBank.php`
- `apps/api/app/Models/ProctorLog.php`
- `apps/api/app/Models/ProctorEvent.php`

Exam flow umum:

1. peserta melihat package;
2. memulai exam;
3. mendapatkan attempt dan questions;
4. menyimpan answers;
5. mengirim submit;
6. melihat result.

ProtectedRoute mengamankan halaman exam. Backend juga perlu memeriksa entitlement, attempt ownership, attempt status, dan token/session.

### 11.3 Assessment admin

Prefix `assessment/*` mencakup:

- contexts;
- question banks;
- questions;
- blueprints;
- sessions;
- proctor;
- reporting;
- item analysis.

Sebagian route sudah memiliki permission middleware, tetapi seluruh prefix tidak boleh diasumsikan aman dari satu middleware grup. Audit per route perlu memeriksa context, sessions, proctor, reporting, dan analysis.

Question `$hidden` default tidak ditemukan pada model; exposure answer_key harus ditangani Resource/serialization agar tidak bocor ke endpoint siswa.

### 11.4 Live proctor

Flow:

- proctor membuka live grid;
- backend menyajikan active attempts/incidents;
- proctor dapat melakukan action terhadap attempt;
- participant heartbeat/proctor event mencatat status;
- token/seat/session memiliki mekanisme check-in.

File utama:

- `apps/api/app/Domain/CBT/LiveProctorController.php`
- `apps/api/app/Domain/CBT/ProctorController.php`
- `apps/api/app/Domain/CBT/AssessmentSessionController.php`
- `apps/api/app/Domain/CBT/AssessmentReportController.php`
- `apps/api/app/Domain/CBT/ItemAnalysisController.php`

## 12. Store

### 12.1 Frontend

- `apps/web/src/app/store/page.tsx`
- `apps/web/src/app/store/[slug]/page.tsx`
- `apps/web/src/app/store/orders/page.tsx`
- `apps/web/src/app/store/orders/[id]/page.tsx`
- `apps/web/src/app/checkout/store/page.tsx`
- `apps/web/src/store/useCartStore.ts`

### 12.2 Backend

- `apps/api/app/Domain/Store/StoreController.php`
- `apps/api/app/Domain/Store/StoreAdminController.php`
- `apps/api/app/Models/StoreProduct.php`
- `apps/api/app/Models/StoreOrder.php`
- `apps/api/app/Models/StoreOrderItem.php`
- `apps/api/routes/api.php`

Store public memungkinkan browsing; checkout dan order memerlukan autentikasi. Flow store memiliki item, alamat, shipping, voucher, payment, summary, order, dan order lifecycle.

Skenario cancel/refund/confirm received harus mengikuti state transition backend aktual dan ownership user.

## 13. Wallet, transaksi, dan finance

### 13.1 Frontend

- `apps/web/src/app/wallet/page.tsx`
- `apps/web/src/app/wallet/[id]/page.tsx`
- `apps/web/src/app/saldo-dan-points/page.tsx`
- `apps/web/src/components/wallet/PayWithWalletModal.tsx`
- `apps/web/src/components/admin/views/finance/**`
- `apps/web/src/store/useFinanceStore.ts`

### 13.2 Backend

- `apps/api/app/Domain/Finance/WalletController.php`
- `apps/api/app/Domain/Finance/WalletService.php`
- `apps/api/app/Domain/Finance/TransactionController.php`
- `apps/api/app/Domain/Finance/WalletHoldController.php`
- `apps/api/app/Domain/Finance/ReportController.php`
- `apps/api/app/Models/Wallet.php`
- `apps/api/app/Models/WalletTransaction.php`
- `apps/api/app/Models/Transaction.php`
- `apps/api/app/Models/WalletHold.php`

Wallet mencakup:

- saldo dan pending balance;
- PIN/set PIN;
- pay order;
- withdrawal;
- holds/dispute;
- approval/reject transaksi.

Keuangan sensitif terhadap race condition dan state transition. Operasi pembayaran, withdrawal, approval, dan hold perlu row lock/transaction dan test concurrency.

## 14. Points, missions, achievements

Frontend:

- `apps/web/src/app/points/page.tsx`
- `apps/web/src/app/missions/page.tsx`
- `apps/web/src/app/mission/page.tsx`
- `apps/web/src/app/achievements/page.tsx`
- `apps/web/src/app/saldo-dan-points/page.tsx`

Backend:

- `apps/api/app/Domain/Gamification/**`
- `apps/api/app/Models/PointWallet.php`
- `apps/api/app/Models/PointTransaction.php`
- mission/streak controllers/models sesuai implementasi aktual.

Poin dapat diperoleh dari purchase cashback dan attendance; mission/achievement dapat memengaruhi user progression. Konversi dan expiry perlu audit terhadap ledger aktual.

## 15. Mentor

Frontend:

- `apps/web/src/app/become-mentor/page.tsx`
- workspace/mentor area;
- `apps/web/src/components/workspace/MentorWorkspaceView.tsx`
- `apps/web/src/components/workspace/ScheduleWorkspaceShell.tsx`

Backend:

- `apps/api/app/Domain/Learning/MentorApplicationController.php`
- `apps/api/app/Domain/Learning/MentorController.php`
- `apps/api/app/Domain/Learning/SessionAttendanceController.php`
- `apps/api/routes/api.php`, route `mentor-applications/*` dan `mentor/*`

Skenario mentor application:

1. Guest/member mengajukan mentor application.
2. Admin/reviewer melihat dan memperbarui status.
3. Setelah approval backend dapat membuat mentor profile dan assignment role pada proses tertentu.
4. Mentor mengelola schedule/available time, session, attendance, dan payslip.

Seeder menggunakan `mentor_utama` dan `mentor_harian`, sedangkan controller/application legacy dapat menyebut role `mentor`; konsistensi role perlu diverifikasi.

## 16. Dashboard dan admin

Dashboard member:

- `apps/web/src/app/dashboard/page.tsx`
- komponen dashboard.

Admin:

- `apps/web/src/app/admin/page.tsx`
- `apps/web/src/components/admin/layout/AdminLayout.tsx`
- `apps/web/src/components/admin/views/**`

Admin frontend adalah shell dinamis berbasis permission/menu; AdminLayout memuat view sesuai `admin://view/*`.

Backend admin mencakup:

- users/role/menu/branch;
- programs/access/enrollment;
- finance;
- store;
- CBT;
- system/database;
- CMS.

Admin route protection harus diperiksa per resource; route yang diproteksi frontend belum otomatis aman di backend.

## 17. Diagram alur lintas persona

### 17.1 Guest

```mermaid
flowchart TD
    G["Guest"] --> H["Beranda"]
    G --> P["Katalog Program"]
    G --> PD["Detail Program"]
    G --> S["Katalog Store"]
    G --> SD["Detail Produk"]
    G --> C["Sertifikat verify"]
    PD -->|"Aksi berbayar"| L["Login/Register"]
    SD -->|"Checkout"| L
    H --> P
```

Guest tidak dapat menganggapnya sebagai akun siswa; guest tidak memiliki entitlements.

### 17.2 Member

```mermaid
flowchart TD
    M["Member login"] --> D["Dashboard"]
    M --> H["Beranda"]
    M --> P["Katalog program"]
    P --> PD["Detail program"]
    PD -->|"Berbayar"| CO["Checkout"]
    PD -->|"Gratis"| FE["Free enrollment"]
    CO --> O["Order pending"]
    O --> PAY["Payment"]
    PAY --> PAID["Order paid"]
    PAID --> ACC["ProgramAccess"]
    FE --> ACC
    ACC --> W["Workspace"]
```

### 17.3 Peserta/student bisnis

```mermaid
flowchart TD
    S["Member + ProgramAccess"] --> WS["Workspace"]
    WS --> MAT["Materi"]
    WS --> SCH["Jadwal"]
    WS --> CBT["CBT"]
    WS --> ATT["Presensi"]
    MAT --> PRO["Progress"]
    SCH --> ATT
    CBT --> RES["Result"]
    ATT --> PRO
    RES --> PRO
    PRO --> CER{"Completion & certificate rules"}
    CER -->|Ya| ISS["Sertifikat"]
    CER -->|Tidak| CONT["Lanjutkan"]
```

“Student” sebagai role RBAC dapat berbeda dari “peserta program”. Penamaan dokumen dan UI perlu membedakan keduanya untuk menghindari bug otorisasi.

### 17.4 Mentor

```mermaid
flowchart TD
    X["User"] --> MA["Ajukan mentor"]
    MA --> RV["Admin review"]
    RV -->|"Approve"| MP["Mentor profile + role/permission"]
    MP --> AT["Atur available time"]
    AT --> BK["Booking/request"]
    BK --> SS["Sesi"]
    SS --> PRE["Presensi"]
    PRE --> LOG["Session log/payslip"]
```

### 17.5 Admin/proctor/finance

```mermaid
flowchart LR
    A["Admin"] --> CFG["Program, assessment, materials, menus"]
    P["Proctor"] --> SES["Assessment sessions"]
    SES --> LIVE["Live proctor grid"]
    F["Finance"] --> ORD["Orders"]
    F --> TX["Transactions"]
    F --> WD["Withdrawals"]
    F --> REP["Reports"]
```

## 18. Skenario perilaku end-to-end

### 18.1 Guest melihat dan membeli program

1. Guest membuka `/programs`.
2. Backend mengembalikan katalog Published/Public/Unlisted yang acquirable.
3. Guest membuka detail.
4. Bila program gratis, klik daftar; frontend mengarahkan login.
5. Setelah login sebagai member, free enrollment membuat access.
6. Bila berbayar, frontend membuka checkout.
7. Guest/member membuat order pending.
8. Setelah paid callback/manual confirmation, access diberikan.
9. Member dapat membuka Workspace.

### 18.2 Member membeli tetapi belum membayar

Order berada pending dan tidak boleh dianggap entitlement. Ketergantungan pada callback/payment provider harus diuji; user dapat melihat order sendiri.

### 18.3 Peserta mengerjakan CBT

1. Peserta memiliki access atau entitlement yang sah.
2. Membuka exam package dan memulai attempt.
3. Backend memvalidasi package/session/attempt.
4. Jawaban disimpan dan submit.
5. Attempt dihitung dan ditampilkan.
6. Proctor dapat memantau sesi dan mencatat incident.

### 18.4 Jadwal dan presensi

Peserta dapat memiliki batch/sesi; mentor mengatur slot atau assignment; student check-in via QR/PIN atau proses lain; attendance dicatat dan dievaluasi.

### 18.5 Store

Member browsing store; menambahkan produk; checkout mencakup alamat/shipping/voucher/payment; order store dibuat; status/confirm received/refund mengikuti state backend.

### 18.6 Wallet payment

Member membayar order melalui wallet jika entri/payment method tersedia. Operasi perlu idempoten agar double debit tidak terjadi.

## 19. Peta file utama per modul

### Auth

Frontend:

- `apps/web/src/app/auth/**`
- `apps/web/src/store/useAuthStore.ts`
- `apps/web/src/components/ProtectedRoute.tsx`
- `apps/web/src/lib/session.ts`

Backend:

- `apps/api/app/Domain/Auth/AuthController.php`
- `apps/api/app/Http/Requests/Auth/**`
- `apps/api/app/Http/Resources/UserResource.php`
- `apps/api/routes/api.php`

### Programs/sales

Frontend:

- `apps/web/src/app/programs/**`
- `apps/web/src/app/checkout/**`
- `apps/web/src/store/useSalesStore.ts`
- `apps/web/src/store/useCartStore.ts`

Backend:

- `apps/api/app/Domain/Sales/**`
- `apps/api/app/Actions/Orders/**`
- `apps/api/app/Actions/Programs/**`
- `apps/api/app/Actions/Access/**`

### Workspace

Frontend:

- `apps/web/src/app/workspace/**`
- `apps/web/src/components/workspace/**`
- `apps/web/src/store/useWorkspaceStore.ts`

Backend:

- `apps/api/app/Domain/Workspace/**`
- `apps/api/app/Queries/WorkspaceQuery.php`
- `apps/api/app/Policies/ProgramAccessPolicy.php`
- `apps/api/app/Actions/Access/**`

### CBT

Frontend:

- `apps/web/src/app/exams/**`
- `apps/web/src/store/useExamStore.ts`

Backend:

- `apps/api/app/Domain/CBT/**`
- `apps/api/app/Support/CBT/**`

### Finance/store/gamification

Backend:

- `apps/api/app/Domain/Finance/**`
- `apps/api/app/Domain/Store/**`
- `apps/api/app/Domain/Gamification/**`

Frontend:

- `apps/web/src/app/wallet/**`
- `apps/web/src/app/store/**`
- `apps/web/src/app/points/**`
- `apps/web/src/app/missions/**`
- `apps/web/src/app/achievements/**`

## 20. Temuan yang perlu dibedakan dari perilaku desain

1. Registrasi selalu mendapat role `member`; pembelian tidak ditemukan sebagai auto-promotion ke `student`.
2. Guest adalah state frontend, bukan role seeded.
3. “Peserta” dapat direpresentasikan sebagai member dengan ProgramAccess aktif, sedangkan student adalah RBAC role; kedua konsep perlu disatukan/dibedakan eksplisit.
4. Admin page frontend hanya ProtectedRoute basic dan belum melewati role/permissions prop pada page utama.
5. Route CBT perlu audit per endpoint meskipun sebagian sudah permission.
6. Question answer_key perlu resource/serializer separation.
7. Banyak status dan permission memiliki variasi/legacy (`admin`, `mentor`, `super_admin`) yang dapat menyebabkan route/UI drift.
8. Kode yang memuat menu dynamic dapat membuat perbedaan nav guest/member karena data menu/API/cache.
9. State order/refund/cancel P0/P1 perlu diverifikasi state machine aktual sebelum dianggap stabil.
10. Kriteria “bisa akses workspace” seharusnya ditentukan entitlement/ProgramAccess dan bukan hanya role.
11. Redirect generik `apps/web/src/app/checkout/page.tsx` saat ini hanya membawa `program_id` pada rute program_id; parameter `batch_id` perlu diverifikasi agar pilihan batch detail tidak hilang pada jalur tersebut.

## 21. Ringkasan perilaku per persona

| Persona | Beranda | Program | Checkout | Workspace | Store | Admin |
| --- | --- | --- | --- | --- | --- | --- |
| Guest | Ya | Lihat katalog/detail | Redirect login | Tidak pada nav/protected | Browsing/checkout perlu login | Tidak |
| Member | Ya | Lihat dan akuisisi | Ya | Ya jika route digunakan dan memiliki access | Ya sesuai auth | Tidak kecuali role |
| Peserta (member + access) | Ya | Ya | Ya untuk pembelian lain | Materi/sesi/CBT sesuai access | Ya sesuai auth | Tidak kecuali role tambahan |
| Student role | Menyesuaikan menu | Menyesuaikan permission | Menyesuaikan auth | Tidak otomatis = memiliki access | Ya sesuai auth | Tidak |
| Mentor | Ya sesuai menu | Bisa melihat sesuai hak | Umumnya tidak sebagai staff | Mentor workspace | Sesuai auth | Sesuai permission |
| Proctor | Ya sesuai menu | Tidak otomatis | Tidak | Tidak otomatis | Tidak otomatis | Monitoring sesuai permission |
| Admin | Ya sesuai menu | Sesuai permission | Tidak menjadi bisnis utama | Sesuai permission | Sesuai permission | Ya |
