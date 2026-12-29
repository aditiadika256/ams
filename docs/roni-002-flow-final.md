# Flow Final Bisnis AMS — Pusat, Cabang, Role, dan Lifecycle Program

Dokumen ini merupakan proposal flow final untuk memperbaiki flow yang sudah ada. Bukan redesign dari nol dan bukan klaim bahwa implementasi saat ini sudah memenuhi flow ini. Analisis menggabungkan:

- frontend Next.js;
- route, controller, action, model, dan seeder Laravel;
- sidebar `MenuSeeder`;
- PRD/TODO admin dan flow bisnis terdahulu.

Status implementasi diberi label:

- **Ada**: terbukti ada view/route/action utama.
- **Sebagian**: ada komponen tetapi belum terhubung end-to-end.
- **Gap**: perlu implementasi/perbaikan.
- **Keputusan**: belum dapat ditetapkan tanpa konfirmasi product owner.

## 1. Prinsip flow final

1. AMS membedakan **cakupan pusat** dan **cakupan cabang**.
2. Website membedakan **Guest** dan **Authenticated user**.
3. Setelah login, akun awal adalah **Member**.
4. Pembelian atau pendaftaran program membuat **peserta bisnis** melalui `ProgramAccess`, bukan semata-mata mengubah nama role.
5. Role RBAC dan status bisnis diperbolehkan berbeda:
   - RBAC `student` = hak/role teknis jika memang diperlukan;
   - Peserta Program = member yang memiliki entitlement aktif/tertunda untuk program tertentu.
6. Admin dapat mengangkat Member menjadi Mentor Utama atau Mentor Harian melalui proses aplikasi/review.
7. Program memiliki lifecycle katalog terpisah dari Batch, Session, dan ProgramAccess.
8. Sidebar admin adalah navigasi operasional; alur lintas menu harus memiliki ownership, permission, cabang, dan state transition yang jelas.

## 2. Model organisasi pusat dan cabang

### 2.1 Entitas konseptual

```mermaid
flowchart TD
    P["Pusat AMS"] --> B1["Cabang"]
    P --> B2["Cabang"]
    B1 --> U1["User/member"]
    B1 --> M1["Mentor"]
    B1 --> R1["Room"]
    B1 --> D1["Batch/session"]
    B2 --> U2["User/member"]
    B2 --> M2["Mentor"]
    B2 --> R2["Room"]
    B2 --> D2["Batch/session"]
```

Cabang harus memiliki minimal:

- identitas/nama/kode;
- wilayah/timezone;
- status aktif/nonaktif;
- manajer cabang;
- admin cabang;
- daftar user/mentor/ruangan;
- kebijakan operasional dan approval.

### 2.2 Kewenangan pusat dan cabang

| Area | Pusat | Cabang |
| --- | --- | --- |
| Buat/ubah master Branch | Ya, direkomendasikan | Tidak/batasan keputusan |
| Buat program master | Ya; kebijakan akademik pusat | Bisa jika diberi permission, atau hanya clone |
| Publish program | Pusat/role akademik berwenang | Menyesuaikan approval |
| Buat batch/sesi cabang | Pusat atau operasi berwenang | Ya dalam scope cabangnya |
| Assign mentor | Pusat/cabang sesuai policy | Ya untuk mentor cabang/eligible |
| Ruangan | Konfigurasi pusat dan cabang | Kelola room cabangnya |
| Keuangan | Konsolidasi/global | Operasional cabang; approval bergantung role |
| Data user | Global sesuai permission | Hanya branch scope |
| Konsolidasi laporan | Ya | Hanya cabangnya |

**Keputusan produk:** Apakah cabang boleh membuat program sendiri atau hanya menjalankan program pusat? Jawaban ini menentukan ownership Program, Batch, Branch, dan visibility.

### 2.3 Kondisi aktual

- `Branch` dan `AmsConsolidationController` ada.
- Sidebar Branch mengarah ke `ConsolidationView`, bukan view CRUD Branch yang jelas.
- Tidak ditemukan dedicated `BranchController` pada `app/Domain/Admin` yang diperiksa.
- Route admin hanya memiliki `GET branches` untuk daftar opsi user; belum terbukti memiliki CRUD Branch end-to-end.
- `AmsConsolidationController` melakukan agregasi pusat/per cabang dan memiliki enforcement role/scope dasar.
- Scope `branch_id` perlu diterapkan konsisten pada program, batch, room, order, access, finance, mentor, dan reporting.

## 3. Role final yang perlu dibedakan

Role seeder aktual memiliki:

- `superadmin`
- `direktur`
- `manajer_cabang`
- `admin_keuangan`
- `admin_cabang`
- `admin_operasional`
- `admin_akademik`
- `proctor`
- `mentor_utama`
- `mentor_harian`
- `admin_kemitraan`
- `admin_teknologi`
- `admin_pemasaran`
- `member`
- `student`

### 3.1 Matrix canonical yang disarankan

| Persona | Konteks | Hak inti | Tidak boleh |
| --- | --- | --- | --- |
| Guest | Publik | Beranda, katalog, detail, store, verifikasi public | Workspace/account/checkout API |
| Member | Terautentikasi | Dashboard/profil/order/wallet sesuai permission | Mengakses workspace jika belum punya entitlement |
| Peserta Program | Member + ProgramAccess | Konten/sesi/CBT sesuai entitlement | Program lain tanpa access |
| Student RBAC | Technical role jika dipakai | Permission khusus student | Otomatis = punya semua program |
| Mentor Utama | Staff pengajar | Mentor workspace, assignment, penilaian | Admin global |
| Mentor Harian | Staff pengajar | Jadwal/presensi scope sesuai assignment | Admin global |
| Proctor | Assessment operations | Sesi, live proctor, action sesuai permission | Akademik/finance global |
| Admin Akademik | Pusat/cabang sesuai scope | Content/assessment/blueprint/program composition | Keputusan finance branch kecuali diberi |
| Admin Operasional | Pusat/cabang sesuai scope | Batch/session/enrollment/schedule | Publish global/finance tanpa permission |
| Admin Cabang | Cabang | Operasional cabang/user/schedule/room | Global configuration |
| Manajer Cabang | Cabang | Approval operasional cabang | Global/master finance |
| Admin Keuangan | Pusat/cabang sesuai scope | Finance order/transaction/report/installment | Academic publish |
| Admin Pemasaran | Pusat/cabang sesuai scope | CMS/voucher/store promotion | Finance approval |
| Admin Teknologi | Pusat/system | Menu/theme/docs/database sesuai permission | Bisnis approval bila tidak diberi |
| Direktur/Superadmin | Pusat | Global governance | Tetap perlu audit/log |

### 3.2 Guest dan member

Guest adalah state frontend, bukan role seeder. Guest dapat:

- beranda;
- katalog program dan detail;
- store katalog/detail;
- halaman publik lain.

Guest akan diarahkan login untuk:

- checkout;
- workspace;
- order/wallet/profile;
- endpoint auth-protected.

Member adalah akun login default dari registrasi. Registrasi saat ini mengassign role `member`.

### 3.3 Member, Student, dan Peserta

Implementasi saat ini:

- registrasi mendapat role `member`;
- pembelian/paid confirmation/free enrollment memberi `ProgramAccess`;
- tidak ditemukan promotion otomatis member menjadi student;
- role `student` adalah role terpisah.

**Flow final yang direkomendasikan:**

1. Registrasi membuat Member.
2. Checkout paid/free membuat entitlement `ProgramAccess`.
3. Status peserta bisnis diturunkan dari adanya access dan status entitlement.
4. Assign role `student` hanya bila sistem perlu permission role-spesifik; jangan jadikan role sebagai satu-satunya indikator enrollment.
5. Jika produk tetap mengharuskan role student, prosesnya harus ditrigger terpisah dan bisa diberi pada user yang memiliki access.

**Gap:** semua flow ini perlu menjadi satu keputusan untuk menghindari role dan entitlement drift.

### 3.4 Mentor utama dan mentor harian

Flow final:

```mermaid
sequenceDiagram
    actor Member
    actor Admin as Admin/Reviewer
    participant App as Mentor Application
    participant DB as User/Mentor/RBAC

    Member->>App: Ajukan mentor application
    Admin->>App: under_review / assessment / interview
    Admin->>App: hired + assigned_role
    App->>DB: Buat/link Mentor record
    App->>DB: Assign mentor_utama atau mentor_harian
    App->>DB: Catat cabang/specialization/status
```

Kondisi aktual:

- application menerima `assigned_role` `mentor_utama` atau `mentor_harian`;
- saat hired, implementasi controller mencoba assign role `mentor`, bukan `mentor_utama`/`mentor_harian`;
- seeder tidak memiliki role `mentor` pada matriks yang diperiksa.

**Gap kritis:** Mentor dapat dibuat tetapi role yang ditetapkan tidak sinkron dengan pilihan assigned role.

## 4. Model keputusan “sudah login” vs role

```mermaid
flowchart TD
    G["Guest"] -->|"Login/register"| M["Member"]
    M -->|"Beli/free enroll"| PA["ProgramAccess"]
    PA -->|"WAITING"| W["Peserta menunggu periode"]
    PA -->|"ACTIVE"| ST["Peserta aktif"]
    PA -->|"SUSPENDED/REVOKED/EXPIRED"| NS["Tidak aktif"]
    PA -->|"COMPLETED"| CP["Peserta selesai"]
    M -->|"Apply mentor + hired"| MT["Mentor"]
```

Hak menu tidak boleh hanya berasal dari `isAuthenticated`, dan hak program tidak boleh hanya berasal dari role `student`.

## 5. Flow Guest

### 5.1 Akses

- Beranda.
- Katalog dan detail program.
- Katalog dan detail Store.
- Sertifikat public verify.
- CMS/public content.

### 5.2 Aksi berbayar

1. Guest membuka program.
2. Untuk program berbayar, frontend redirect login/register.
3. Setelah login, rute/checkout dapat dilanjutkan.
4. Untuk program gratis, login/free enrollment diperlukan.

### 5.3 Backend boundary

Route public catalog tetap harus memvalidasi:

- Program status PUBLISHED;
- visibility Public/Unlisted sesuai context;
- tidak archived;
- batch availability bila diperlukan.

## 6. Flow Member

### 6.1 Member dapat

- dashboard dan profil;
- melihat katalog;
- membuat order dan checkout;
- melihat order miliknya;
- wallet/store/missions sesuai fitur dan permission;
- mendaftar program gratis;
- apply mentor.

### 6.2 State awal

Member baru:

- role `member`;
- belum tentu student RBAC;
- belum tentu memiliki ProgramAccess.

## 7. Flow dari beli program sampai selesai

### 7.1 Diagram end-to-end

```mermaid
flowchart TD
    A["Member pilih program/batch"] --> B["Checkout"]
    B --> C["Create pending Order"]
    C --> D{"Payment"}
    D -->|"Belum bayar"| C
    D -->|"Paid/confirmed"| E["ConfirmPaidOrder"]
    E --> F["Grant ProgramAccess"]
    F --> G{"Periode"}
    G -->|"Belum mulai"| H["WAITING"]
    G -->|"Sudah mulai"| I["ACTIVE"]
    H -->|"Masuk periode"| I
    I --> J["Materi/sesi/CBT/presensi"]
    J --> K["Evaluate completion"]
    K -->|"Lulus"| L["COMPLETED"]
    K -->|"Belum"| I
    L --> M{"Certificate rules"}
    M -->|"Otomatis"| N["Issued"]
    M -->|"Manual"| O["Approval queue"]
```

### 7.2 Pembuatan Order

`CreateOrder` memvalidasi:

- program PUBLISHED;
- visibility Public/Unlisted;
- tidak archived;
- batch OPEN jika dipilih;
- batch milik program;
- quantity/unit price.

Order dibuat dengan status awal `pending`.

### 7.3 Pembayaran

Pending Order tidak otomatis memberi access.

Payment/provider/manual confirmation harus:

- memeriksa order ownership;
- memeriksa nominal;
- bersifat idempotent;
- menangani callback ulang;
- melakukan paid confirmation atomik.
- mencatat payment audit.

### 7.4 Pemberian access

`ConfirmPaidOrder`:

- mengunci order;
- memeriksa gross amount;
- grant access tiap item;
- mengubah order menjadi paid;
- mencoba award cashback.

`GrantProgramAccess`:

- mengunci user/program;
- memeriksa batch capacity;
- menghitung periode;
- membuat access;
- mencatat audit/event.

### 7.5 Peserta aktif

Peserta aktif dapat:

- workspace;
- curriculum/material;
- schedule/presensi;
- CBT;
- submission/evaluation;
- progress/certificate sesuai entitlement.

Hak ini harus diperiksa backend dengan:

- kepemilikan access;
- status ACTIVE;
- periode;
- policy cicilan jika ada;
- batch/program scope.

### 7.6 Program selesai

Program selesai bukan satu state tunggal. Final flow membedakan:

- **Program catalog**: PUBLISHED/UNPUBLISHED/ARCHIVED.
- **Batch**: RUNNING/COMPLETED.
- **Session**: ONGOING/COMPLETED.
- **ProgramAccess**: ACTIVE/COMPLETED/EXPIRED/REVOKED.
- **Certificate**: pending/issued/revoked.

Keputusan yang direkomendasikan:

- Batch selesai jika manual close atau end date/cancellation policy terpenuhi.
- Session selesai berdasarkan attendance/session completion.
- ProgramAccess selesai ketika completion rules terpenuhi.
- Program dianggap “selesai” pada Dashboard jika paket closure policy semua branch/batch/access/assessment/certificate terpenuhi.

**Keputusan produk:** siapa yang dapat menutup batch/program dan apakah criteria dihitung per batch atau per seluruh program.

## 8. Flow free enrollment

1. Member membuka program dengan effective price 0.
2. Frontend memanggil free enrollment.
3. Backend memvalidasi availability/batch.
4. ProgramAccess dibuat.
5. Peserta dibuka ke Workspace.

Jika program gratis tidak memiliki batch:

- access dapat dibuat langsung;
- status period/lifecycle ditentukan mode self-paced.

## 9. Flow admin membuat program hingga publish

### 9.1 Lifecycle program

```mermaid
flowchart TD
    N["Need/brief"] --> D["Program DRAFT"]
    D --> B["Basic, price, visibility, branch"]
    B --> T["Tag"]
    T --> C["Components"]
    C --> CT["Content/curriculum/media"]
    CT --> AS["Assessment"]
    AS --> DV["Schedule/batch/session/mentor"]
    DV --> R["Readiness checklist"]
    R -->|"Pass"| P["PUBLISHED"]
    R -->|"Fail"| D
    P --> SAL["Catalog/checkout"]
    P -->|"Unpublish"| UP["UNPUBLISHED"]
    P -->|"Archive"| AR["ARCHIVED"]
```

Program state:

- DRAFT → PUBLISHED/ARCHIVED
- PUBLISHED → UNPUBLISHED/ARCHIVED
- UNPUBLISHED → PUBLISHED/ARCHIVED
- ARCHIVED → DRAFT

Publication guard:

- completion rule valid;
- required component aktif dan tersedia;
- assessment completion memerlukan exam package;
- catalog cache diputar.

### 9.2 Penggunaan menu sidebar

Urutan rekomendasi:

1. **Personal → User/Mentor/Branch**
   - tentukan owner, branch, reviewer, mentor eligible.
2. **Workspace → Tag**
   - buat taxonomy program.
3. **Component → Media Library**
   - master media/content reusable.
4. **Master Assessment → Context/Question**
   - buat dan review soal.
5. **Component → Assessment Blueprint**
   - susun package/section/scoring.
6. **Component → Certificate/Schedule/Link/Participant/Forum**
   - konfigurasi komponen yang dipakai.
7. **Schedule → Available Time/Physical Room**
   - tentukan kapasitas ruangan dan mentor.
8. **Workspace → Program**
   - buat master program dan composition.
9. **Workspace → Enrollment**
   - grant/suspend/revoke/extend/access and installment.
10. **Monitor**
    - sessions, proctor, results, analysis, certificate, attendance.
11. **Finance**
    - order, invoice, transaction, hold, report.

### 9.3 Program Builder

Menu Workspace > Program sebaiknya memiliki tab/step:

1. Basic.
2. Tags.
3. Branch/visibility/access.
4. Components.
5. Curriculum/content.
6. Completion rules.
7. Batch/delivery.
8. Schedule/mentor/room.
9. Assessment/certificate.
10. Review/publish.

Publish hanya dari satu readyness summary.

### 9.4 Komposisi readiness

Readiness checklist:

- `[ ]` nama/slug/pricing/visibility;
- `[ ]` owner/branch policy;
- `[ ]` required components aktif;
- `[ ]` required content published;
- `[ ]` required assessment memiliki package;
- `[ ]` certificate rule valid;
- `[ ]` batch/delivery policy lengkap jika scheduled;
- `[ ]` available room/mentor bila offline/onsite;
- `[ ]` permission publish dimiliki;
- `[ ]` catalog preview disetujui.

### 9.5 Menu catalog Component

Menu `Component (root)` dan menu Component registry perlu dipilih satu source of truth:

- Roni menyebut Workspace > Component belum dibuat;
- sidebar actual membuat root Component ke `admin://view/components`;
- `Component` directory berisi reusable media/assessment/certificate/forum/participant/schedule/link.

**Rekomendasi:** tidak ada dua registry. Jadikan Component sebagai registry master/reusable; Workspace Program memilih component instance.

## 10. Flow program sedang berjalan

### 10.1 Batch berjalan

```mermaid
flowchart TD
    PO["Program PUBLISHED"] --> BO["Batch OPEN"]
    BO -->|"Start approved/manual"| BR["Batch RUNNING"]
    BR --> SS["Sessions SCHEDULED"]
    SS --> SO["Sessions ONGOING"]
    SO --> SC["Sessions COMPLETED"]
    SC --> BC["Batch COMPLETED"]
```

Batch state:

- DRAFT → OPEN
- OPEN → RUNNING/CANCELLED
- RUNNING → COMPLETED
- COMPLETED terminal

Session state:

- DRAFT → SCHEDULED
- SCHEDULED → ONGOING/CANCELLED
- ONGOING → COMPLETED

### 10.2 Running policy

Tetapkan:

- siapa memulai batch;
- apakah start otomatis dari date atau manual approval;
- apakah batch dapat running sebelum program published;
- apakah session scheduled dapat running out of branch;
- apakah mentor/room check dilakukan atomik;
- policy cancel dan refund;
- kapan access peserta mulai/completed.

### 10.3 Monitor saat berjalan

- Enrollment capacity.
- Peserta ACTIVE/WAITING/SUSPENDED.
- Session attendance.
- CBT sessions/proctor.
- Progress/material.
- Schedule evaluation.
- Payment/installment lock.
- Incident/abnormal results.

## 11. Flow program selesai

### 11.1 Kondisi selesai

Program dapat ditutup jika:

- semua required sessions/batch sesuai policy selesai;
- completion criteria peserta dievaluasi;
- hasil CBT/presensi/payment/certificate policy terpenuhi;
- certificate pending diputuskan atau kebijakan tidak membutuhkan;
- reason dan actor close dicatat.

Tidak semua peserta harus COMPLETED untuk menutup batch; kebijakan per peserta tetap berbeda.

### 11.2 Closure

```mermaid
sequenceDiagram
    actor Ops as Admin Operasional
    actor Academic as Admin Akademik
    participant Batch as Batch/Session
    participant Access as ProgramAccess
    participant Cert as Certificate

    Ops->>Batch: Complete/cancel batch
    Academic->>Batch: Verifikasi delivery
    Batch->>Access: Evaluate completion
    Access-->>Cert: Eligible/non-eligible
    Cert->>Cert: Auto issue atau approval queue
```

### 11.3 Dampak archive/unpublish

Harus didefinisikan:

- peserta aktif kehilangan akses atau tetap dapat sampai expiry?;
- order baru ditolak;
- batch existing tetap berjalan;
- self-paced access tetap berlaku;
- refund/cancel policy;
- certificate tetap dapat divalidasi;
- program dapat dipulihkan.

## 12. Flow per role admin

### 12.1 Superadmin/Direktur

- Global branch/program/policy.
- Publish/restore/archive global sesuai policy.
- Permission/roles.
- Konsolidasi lintas cabang.
- Database/system.
- Approval sensitif.

### 12.2 Manajer Cabang

- Dashboard cabang.
- Approval operasional cabang.
- Monitoring user/mentor/batch/session.
- Eskalasi enrollment/attendance/room.
- Tidak memiliki global finance/system tanpa permission.

### 12.3 Admin Cabang

- Master cabang: user/mentor/room/schedule sesuai scope.
- Operasi batch/session cabangnya.
- Enrollment dan attendance.
- Tidak membuat branch baru/global program tanpa permission.

### 12.4 Admin Akademik

- Context/question/blueprint.
- Program composition/content/completion rules.
- Certificate template jika permission.
- Review publish readiness.
- Tidak mengelola finance/branch master.

### 12.5 Admin Operasional

- Batch/session/delivery.
- Mentor assignment/room/schedule.
- Enrollment operations.
- Monitor sessions/evaluations/certificate.
- Tidak mengubah master akademik/finance tanpa permission.

### 12.6 Admin Keuangan

- Orders/invoices/transactions/withdrawals/holds/reports.
- Installment payment/bypass sesuai permission.
- Tidak mengubah akademik/assessment.

### 12.7 Proctor

- Assessment sessions dan live proctor.
- Action sesuai monitor permission.
- Tidak mengelola question/blueprint/finance.

### 12.8 Admin Pemasaran/Teknologi/Kemitraan

- Pemasaran: CMS/voucher/store promotion.
- Teknologi: system/menu/database/docs sesuai permission.
- Kemitraan: branch/partner scope sesuai permission aktual.

## 13. Peta sidebar final

| Sidebar | Tanggung jawab final | Status kode |
| --- | --- | --- |
| Dashboard | overview role/scope | Ada |
| Personal > Role | role/permission | Ada |
| Personal > Branch | branch master + scope/consolidation | Sebagian |
| Personal > User | user/role/branch | Ada |
| Personal > Mentor | mentor/recruitment | Ada, gap assigned role |
| Landing > Content | CMS | Ada |
| Landing > Layout | landing composer | Gap/placeholder |
| Master Assessment | contexts/questions | Ada |
| Schedule | available time/rooms | Ada/sebagian |
| Component | reusable registry | Ada/sebagian |
| Workspace > Component | registry alias/source of truth | Gap |
| Workspace > Tag/Program/Enrollment | program lifecycle | Ada/sebagian |
| Monitor | session/proctor/results/analysis/certificate/attendance | Ada/sebagian |
| Materials | taxonomy/content support | Gap/placeholder |
| Finance | order/invoice/transaction/hold/report/voucher | Ada/sebagian |
| Store | catalog/point/shipment | Ada/sebagian |
| System | menus/theme/docs/telescope | Ada/sebagian |
| Database | manager/backup | Ada/sebagian |

## 14. Gap flow bisnis lintas frontend/backend

### Kritis

1. Branch tidak memiliki CRUD Branch yang jelas pada route/controller yang diperiksa.
2. Member belum otomatis menjadi Peserta Student melalui access yang terstandard.
3. Mentor application `assigned_role` tidak sinkron dengan role yang assigned saat hired.
4. Program PUBLISHED, Batch RUNNING, dan ProgramAccess ACTIVE tidak menjadi lifecycle cockpit tunggal.
5. Cabang belum menjadi scope konsisten lintas program/batch/room/order/access/report.
6. Admin `/admin` tidak memakai role/permission prop pada page utama.

### Tinggi

7. Tidak ada publish readiness yang ditampilkan end-to-end.
8. Tidak ada SOP unpublish/archive terhadap peserta aktif.
9. Schedule Tool dan Component Schedule dapat menjadi dua sumber jadwal.
10. Component registry memiliki dua konteks/sidebar yang perlu disatukan.
11. Banyak menu menjadi placeholder meskipun permission/menu sudah ada.
12. Self-paced course belum jelas lifecycle running/completion tanpa batch/session.
13. Refund/cancel belum jelas dampaknya pada ProgramAccess/certificate.
14. Role/permission frontend dan backend perlu dibandingkan satu per satu.

### Sedang

15. Clone program perlu menjelaskan entitas apa yang disalin.
16. Transfer peserta antar batch/cabang perlu state/audit.
17. Dashboard metrics perlu definisi numerik yang konsisten.
18. Telescope dan Documentation perlu tujuan implementasi.
19. Backup perlu dipisahkan dari stub/UI.

## 15. Keputusan produk yang harus ditutup

1. Apakah cabang boleh membuat dan publish program sendiri?
2. Siapa yang boleh publish: academic pusat, central director, atau branch approver?
3. Apakah Member otomatis jadi student RBAC saat beli atau hanya Peserta Program?
4. Mentor assignment role harus `mentor_utama`, `mentor_harian`, atau satu role mentor + level?
5. Apakah admin dapat mengangkat member mentor langsung, atau hanya melalui application?
6. Apakah batch wajib untuk seluruh program?
7. Bagaimana lifecycle self-paced course?
8. Apa trigger Batch RUNNING dan kapan Batch COMPLETED?
9. Siapa yang menutup program/batch dan berdasarkan data apa?
10. Apa dampak UNPUBLISH/ARCHIVE pada peserta aktif?
11. Apa dampak cancel/refund pada access/certificate?
12. Apakah certificate blocking memerlukan fully paid/installment complete/attendance/assessment?
13. Apakah Schedule Tool dan Component Schedule digabung atau hanya reference?
14. Siapa pemilik data Component/Assessment/Materials lintas cabang?

## 16. Implementasi rekomendasi bertahap

### Fase 1 — canon dan guard

- Canonical role matrix.
- Canonical branch scope.
- Route permission audit.
- Student/member/participant model.
- Mentor assigned role fix.
- Branch master CRUD decision.

### Fase 2 — lifecycle cockpit

- Program readiness/publish checklist.
- Program/Batch/Session/Access cockpit.
- Start/complete/cancel policy.
- Archive/unpublish impact.
- Component registry source of truth.

### Fase 3 — operasi

- Branch operations.
- Mentor/room/schedule conflict.
- Enrollment and installment.
- Monitor and certificate.
- Finance refund/hold.

### Fase 4 — reconciliation

- Dashboard consistency.
- Cross-module audit.
- Placeholder menu closure.
- End-to-end tests.
- Documentation/menu sync.

## 17. File referensi utama

### Frontend

- `apps/web/src/store/useAuthStore.ts`
- `apps/web/src/components/ProtectedRoute.tsx`
- `apps/web/src/components/layout/{TopBar,BottomNavigation}.tsx`
- `apps/web/src/app/admin/page.tsx`
- `apps/web/src/components/admin/layout/{AdminLayout,AdminSidebar}.tsx`
- `apps/web/src/components/admin/views/Programs/**`
- `apps/web/src/components/admin/views/Enrollments/view.tsx`
- `apps/web/src/components/admin/views/Schedule*/**`
- `apps/web/src/components/admin/views/Monitor*/**`

### Backend

- `apps/api/routes/api.php`
- `apps/api/database/seeders/RolesSeeder.php`
- `apps/api/database/seeders/MenuSeeder.php`
- `apps/api/app/Domain/Auth/AuthController.php`
- `apps/api/app/Domain/Admin/AmsConsolidationController.php`
- `apps/api/app/Domain/Admin/ProgramController.php`
- `apps/api/app/Actions/Programs/**`
- `apps/api/app/Actions/Access/**`
- `apps/api/app/Domain/Learning/MentorApplicationController.php`
- `apps/api/app/Domain/Admin/InstallmentController.php`
- `apps/api/app/Domain/Finance/**`
- `apps/api/app/Domain/CBT/**`

## 18. Dokumen pendamping

- `docs/roni-000-flow-bisnis.md`: flow website/user.
- `docs/roni-001-flow-admin.md`: analisis gap sidebar admin awal.
- `docs/roni-002-flow-final.md`: flow final yang dirancang untuk penyempurnaan.
