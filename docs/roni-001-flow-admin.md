# Alur Pengelolaan Admin & Gap Bisnis AMS

Dokumen ini menurunkan sidebar admin yang diberikan Roni menjadi flow operasional dan membandingkannya dengan implementasi frontend/backend saat ini. Status:

- **Ada**: route/view/action terdeteksi.
- **Sebagian**: ada UI/backend tetapi flow lintas menu atau state belum lengkap.
- **Placeholder/Belum jelas**: menu belum dipetakan ke view/action yang nyata.
- **Gap**: kebutuhan bisnis disebut sidebar/PRD tetapi belum terbukti ada alur utuh.

## 1. Sidebar yang dipahami

Struktur admin yang dipahami:

1. Dashboard
2. Personal: Role Permission, Branch, User, Mentor
3. Landing Page: Content Page, Layout Page
4. Master Assessment: Context Bank, Question Bank
5. Schedule: Available Time, Physical Room
6. Component: Media Library, Assessment Blueprint, Certificate, Forum, Participant, Schedule, Link
7. Workspace: Component catalog (belum dibuat), Tag, Program, Enrollment
8. Monitor: Live Proctoring, Assessment Sessions, Assessment Result, Assessment Analysis, Certificate Validation, Schedule Evaluation
9. Materials: Learning Topic, Classification Support, Support for Learning Topic, Educational
10. Finance: Voucher, Order, Invoice, Transaction, Hold Balances, Report
11. Store: E-Catalog Produk Fisik, Point, Shipment
12. System: Menu Management, Appearance/Color Palette, Documentation, Telescope Monitoring
13. Database: Data Manager, Backup

Interpretasi utama:

- Sidebar adalah kombinasi master data, content builder, delivery operations, monitoring, finance, dan system administration.
- Personal/Workspace/Monitor/Finance perlu dibedakan berdasarkan cakupan global, cabang, dan role.
- Program adalah entitas catalog/content lifecycle; Batch dan Session adalah entitas delivery/operasi. Status program “sedang berjalan” tidak boleh disamakan otomatis dengan status program PUBLISHED.

## 2. Entry admin dan boundary otorisasi

File utama:

- Frontend: `apps/web/src/app/admin/page.tsx`
- Shell: `apps/web/src/components/admin/layout/AdminLayout.tsx`
- Sidebar: `apps/web/src/components/admin/layout/AdminSidebar.tsx`
- Route guard: `apps/web/src/components/ProtectedRoute.tsx`
- Sidebar seed: `apps/api/database/seeders/MenuSeeder.php`
- Permission seed: `apps/api/database/seeders/RolesSeeder.php`

Halaman `/admin` hanya memakai `ProtectedRoute` dasar pada saat pemeriksaan, bukan `roles`/`permissions` yang eksplisit. Hak menu/view lebih lanjut ditentukan AdminLayout dan backend.

Risiko:

- Frontend dapat menampilkan/menyembunyikan menu tetapi backend route tetap boundary utama.
- Permission beberapa view adalah OR-list dan dapat berbeda dengan permission route backend.
- `superadmin`/`direktur` bypass pada frontend; backend juga perlu konsisten.
- Role UI dan route memiliki variasi legacy yang perlu disatukan.

## 3. Peta implementasi sidebar admin saat ini

| Area | Menu | Kondisi kode saat ini | Status |
| --- | --- | --- | --- |
| Personal | Role Permission | Ada view dan route | Ada |
| Personal | Branch | Sidebar ke `admin://view/branches`, tetapi view terpetakan ke ConsolidationView | Sebagian |
| Personal | User | Ada UsersView dan route | Ada |
| Personal | Mentor | Ada MentorsView | Ada |
| Landing Page | Content Page | Ada CMS pages | Ada |
| Landing Page | Layout Page | Tidak ada ViewMap utama; kemungkinan Placeholder | Gap |
| Master Assessment | Context Bank | Ada view | Ada |
| Master Assessment | Question Bank | Ada view | Ada |
| Schedule | Available Time | Ada view | Ada |
| Schedule | Physical Room | Ada view | Sebagian |
| Component | Media Library | Ada view | Ada |
| Component | Assessment Blueprint | Ada view | Ada |
| Component | Certificate | Ada view | Ada |
| Component | Forum | Tidak ada view nyata terpetakan | Gap/Placeholder |
| Component | Participant | Tidak ada view nyata terpetakan | Gap/Placeholder |
| Component | Schedule | Ada view | Ada |
| Component | Link | Ada view | Ada |
| Workspace | Component catalog | Tidak ada menu seed terpisah; Component root mengeksekusi `admin://view/components`, ada ComponentsView | Sebagian |
| Workspace | Tag | Ada view | Ada |
| Workspace | Program | Ada view/action | Ada |
| Workspace | Enrollment | Ada view | Ada |
| Monitor | Semua enam menu utama | Sebagian besar ada view; perlu audit route/permission | Sebagian |
| Materials | Empat menu | Tidak ada ViewMap nyata dan masuk Placeholder | Gap |
| Finance | Voucher | Tidak ada view nyata terpetakan | Gap/Placeholder |
| Finance | Order/Invoice/Transaction/Holds/Report | Ada view | Ada/Sebagian |
| Store | Catalog/Shipment | Ada view | Ada |
| Store | Point | Tidak ada view nyata terpetakan | Gap/Placeholder |
| System | Menu, Appearance, Documentation | Menu/Appearance ada; Documentation kemungkinan placeholder | Sebagian |
| System | Telescope Monitoring | Permission ada, tidak ada menu seed terdeteksi | Gap |
| Database | Data Manager | Ada view | Sebagian |
| Database | Backup | Tidak ada view nyata terpetakan | Gap/Placeholder |

Catatan: `MenuSeeder.php` adalah sumber seed sidebar. User menyebut Telescope sebagai menu System; menu tersebut belum terlihat dalam MenuSeeder yang diperiksa. Di `AdminLayout` ada permission key `telescope-monitoring`, tetapi belum membuktikan menu/view route aktif.

## 4. Flow admin cabang

### 4.1 Tujuan bisnis

Flow cabang perlu menjawab:

1. Cabang mana yang tersedia dan statusnya.
2. Siapa admin/manajer cabang.
3. Pengguna, mentor, ruangan, dan program mana yang berada di cabang.
4. Batch/sesi mana berjalan di cabang.
5. Cabang mana dapat melihat dan mengubah data.
6. Bagaimana laporan dan keuangan konsolidasi pusat ditetapkan.

### 4.2 Kondisi implementasi saat ini

Saat ini:

- sidebar Branch mengarah ke `admin://view/branches`;
- `AdminLayout` memetakan `branches` ke `ConsolidationView`;
- `AmsConsolidationController` memberikan dashboard konsolidasi global/per cabang;
- route admin memiliki `GET admin/branches` untuk memilih cabang pada user management;
- tidak ditemukan dedicated Branch CRUD controller/route `apiResource('branches')` pada route admin yang diperiksa.
- tidak ditemukan `BranchController.php` pada Domain/Admin.

Flow yang dapat disimpulkan:

```mermaid
flowchart TD
    S["Superadmin/Direktur"] --> C["Buka Branch / Consolidation"]
    C --> G["GET admin/consolidation"]
    G --> CM["Metri global"]
    G --> BP["Performa per cabang"]
    U["Admin cabang"] --> UM["User Branch"]
    UM --> BR["Pilih cabang"]
    BR --> DATA["User/schedule/room scoped cabang"]
```

### 4.3 Flow cabang yang ideal

```mermaid
sequenceDiagram
    actor Central as Admin Pusat
    participant BranchUI as Menu Branch
    participant API as Branch Admin API
    participant RBAC as Role/Permission
    participant DB as Branch & Scope

    Central->>BranchUI: Buat/update cabang
    BranchUI->>API: Branch CRUD
    API->>RBAC: permission manage_branches
    API->>DB: Validasi code/name/status
    Central->>BranchUI: Assign manajer cabang
    BranchUI->>API: assign branch + role
    API->>DB: Simpan user.branch_id dan role
    Central->>BranchUI: Buka konsolidasi
    API->>DB: Aggregate lintas cabang
```

Alur operasional cabang:

1. Pusat membuat cabang dan menentukan status aktif/nonaktif.
2. Pusat/role berwenang menetapkan manajer dan admin cabang.
3. Admin cabang mengelola user cabangnya.
4. Admin cabang mengatur mentor, available time, physical room, dan jadwal dalam cakupan cabangnya.
5. Peserta/mentor diberi branch assignment yang konsisten.
6. Pusat melihat konsolidasi; admin cabang melihat dashboard/operasi cabangnya.
7. Perubahan cabang mempengaruhi batch, ruangan, schedule, order, dan reporting.

### 4.4 Gap cabang

1. Menu Branch mencampurkan master branch dan dashboard konsolidasi.
2. Tidak ada CRUD branch jelas pada route yang diperiksa.
3. Tidak ada lifecycle cabang: Draft/Active/Suspended/Closed.
4. Tidak ada flow transfer user/mentor/peserta antar cabang.
5. Scope branch ada pada role/scope, tetapi source of truth dan enforcement perlu diaudit per endpoint.
6. Admin cabang/Manajer cabang belum jelas perbedaan permission dan approval level.
7. Tidak ada flow “user belongs to branch” yang konsisten untuk order, program access, batch, room, dan certificate.
8. Consolidation menghitung role `user` sebagai student fallback dan kemudian menghitung semua user; definisi student perlu diselaraskan dengan role `student/member/ProgramAccess`.
9. Tidak jelas apakah cabang dapat membuat program sendiri atau hanya menjalankan program pusat.

## 5. Flow pengelolaan program dari draft sampai selesai

### 5.1 Dua lifecycle yang harus dibedakan

**Lifecycle Catalog Program**

File:

- `apps/api/app/Actions/Programs/TransitionProgram.php`
- `apps/api/app/Enums/ProgramStatus.php`
- `apps/api/app/Domain/Admin/ProgramController.php`

State:

- DRAFT → PUBLISHED atau ARCHIVED
- PUBLISHED → UNPUBLISHED atau ARCHIVED
- UNPUBLISHED → PUBLISHED atau ARCHIVED
- ARCHIVED → DRAFT

Publication:

- DRAFT/UNPUBLISHED dapat dipublish;
- completion rule divalidasi;
- komponen assessment dan completion rule diperiksa;
- `published_at` diisi dan catalog cache diputar.

**Lifecycle Delivery**

- Batch: DRAFT → OPEN; OPEN → RUNNING atau CANCELLED; RUNNING → COMPLETED.
- Session: DRAFT → SCHEDULED; SCHEDULED → ONGOING atau CANCELLED; ONGOING → COMPLETED.
- ProgramAccess: WAITING → ACTIVE/EXPIRED/REVOKED; ACTIVE → COMPLETED/EXPIRED/SUSPENDED/REVOKED.

File:

- `apps/api/app/Actions/Programs/TransitionBatch.php`
- `apps/api/app/Actions/Programs/TransitionSession.php`
- `apps/api/app/Actions/Access/TransitionProgramAccess.php`

Program PUBLISHED tidak otomatis berarti batch RUNNING atau program delivery sedang berjalan.

### 5.2 Flow admin ideal

```mermaid
flowchart TD
    Idea["Usulan program"] --> Draft["Program DRAFT"]
    Draft --> Basic["Basic & pricing"]
    Basic --> Tags["Tag/taksonomi"]
    Tags --> Components["Component composition"]
    Components --> Content["Materials/contents"]
    Content --> Assess["Assessment blueprint"]
    Assess --> Delivery["Batch/session & mentor"]
    Delivery --> QA["Review/publish checklist"]
    QA -->|"Lulus"| Pub["Program PUBLISHED"]
    QA -->|"Gagal"| Draft
    Pub --> Sales["Catalog & checkout"]
    Sales --> BatchOpen["Batch OPEN"]
    BatchOpen --> Running["Batch RUNNING"]
    Running --> Sessions["Sessions SCHEDULED/ONGOING"]
    Sessions --> DoneSessions["Sessions COMPLETED"]
    DoneSessions --> BatchDone["Batch COMPLETED"]
    BatchDone --> AccessDone["Eligible access COMPLETED"]
    AccessDone --> Cert["Certificate/completion"]
    Pub -->|"Tarik/arsip"| Unpub["UNPUBLISHED / ARCHIVED"]
```

### 5.3 Flow operasional detail

1. **Initiation**
   - Admin akademik/program membuat Program DRAFT.
   - Menentukan nama, slug, pricing, visibility, branch/cakupan, periode, dan owner.
   - Status belum dapat dibeli.

2. **Composition**
   - Tag dan relasi ditetapkan.
   - Component definitions ditambahkan ke program.
   - Isi media/material/content dan struktur curriculum dibuat.
   - Blueprint assessment ditautkan jika completion rule membutuhkan assessment.
   - Kebutuhan certificate ditentukan.

3. **Delivery setup**
   - Membuat batch.
   - Menentukan capacity, periode, price override, cabang, dan enrollment policy.
   - Membuat session SCHEDULED.
   - Menentukan mode, room/meeting, mentor assignment.

4. **Pre-publication review**
   - Semua required completion components aktif dan tersedia.
   - Assessment package wajib jika completion rule meminta assessment.
   - Konten dan biaya konsisten.
   - Batch dan schedule valid.
   - Permission/branch scope dan visibility dicek.

5. **Publication**
   - Program transition ke PUBLISHED.
   - Catalog cache diputar.
   - Program muncul berdasarkan visibility/status.

6. **Acquisition**
   - Member membuat order untuk program/batch.
   - Pembayaran terkonfirmasi atau free enrollment.
   - ProgramAccess dibuat; batch dapat penuh dan guard diperlukan.
   - Access WAITING jika belum mulai atau ACTIVE jika periode sudah masuk.

7. **Running**
   - Batch OPEN dapat menjadi RUNNING.
   - Session dijadwalkan, berlangsung, dan selesai.
   - Peserta mengakses materi, presensi, CBT, dan komponen lain.
   - Progres dan activity direkam.

8. **Completion**
   - Batch RUNNING menjadi COMPLETED.
   - Sessions COMPLETED.
   - Access ACTIVE dievaluasi untuk completion rules.
   - Eligible access menjadi COMPLETED.
   - Certificate rules ditinjau dan diterbitkan/manual approval bila diperlukan.

9. **Closure/archival**
   - Program PUBLISHED dapat UNPUBLISHED atau ARCHIVED.
   - Program ARCHIVED dapat dipulihkan ke DRAFT.
   - Tidak semua batch/access perlu otomatis ditutup saat program di-unpublish/archive; kebijakan masa akses perlu dirancang.

### 5.4 State matrix yang perlu menjadi SOP

| Entitas | State awal | State berikut yang sah | Dipengaruhi oleh |
| --- | --- | --- | --- |
| Program | DRAFT | PUBLISHED, ARCHIVED | content readiness, completion rule |
| Program | PUBLISHED | UNPUBLISHED, ARCHIVED | sales/catalog policy |
| Batch | DRAFT | OPEN | capacity/program |
| Batch | OPEN | RUNNING, CANCELLED | enrollment/program/schedule |
| Batch | RUNNING | COMPLETED | sessions/end date/manual closure |
| Session | DRAFT | SCHEDULED | batch/room/mentor |
| Session | SCHEDULED | ONGOING, CANCELLED | waktu/check-in |
| Session | ONGOING | COMPLETED | attendance/completion |
| ProgramAccess | WAITING | ACTIVE, EXPIRED, REVOKED | period/payment |
| ProgramAccess | ACTIVE | COMPLETED, EXPIRED, SUSPENDED, REVOKED | progress/rules |

### 5.5 Gap lifecycle program

1. Tidak ada satu layar “Program Lifecycle Cockpit” yang menampilkan readiness, publication, batch, running, completion.
2. Program UI menawarkan Edit, Kelola Isi, Kelola Batch & Sesi, publish/unpublish/archive, tetapi aturan readiness tidak ditampilkan sebagai checklist lengkap.
3. Tidak jelas siapa boleh melakukan publish dan siapa boleh menjalankan batch/cabang.
4. Tidak ada automated/controlled transition dari Batch OPEN ke RUNNING atau dari RUNNING ke COMPLETED; admin harus manual atau perlu trigger waktu.
5. Tidak ada aturan eksplisit apakah program PUBLISHED tetapi batch RUNNING/COMPLETED masih dapat dibeli.
6. Tidak ada rule baku untuk program self-paced: kapan dikatakan running dan completed jika tidak ada batch/session.
7. Tidak jelas hubungan program selesai vs batch selesai vs access selesai vs certificate issued.
8. UNPUBLISHED dan ARCHIVED belum jelas dampaknya pada order, access aktif, refund, dan peserta yang sudah bergabung.
9. Tidak ada dry-run publish checklist dan audit alasan gagal.
10. Clone program belum jelas menyalin components, contents, tags, batches/sessions, assessment, atau hanya master program.

## 6. Alur lintas area admin

### 6.1 Personal → Program

```mermaid
flowchart LR
    P["Personal"] --> R["Role/permission"]
    P --> B["Branch"]
    P --> U["User"]
    P --> M["Mentor"]
    R --> Program["Program permissions"]
    B --> Scope["Branch scope"]
    U --> Enrollment["Enrollment"]
    M --> Delivery["Batch/session assignment"]
```

Plot hole:

- Branch → Program/Batch tidak terlihat sebagai relasi CRUD utama.
- Role `member/student/mentor` dan entitlement ProgramAccess tidak sinkron otomatis.
- Mentor admin menu dan mentor application approval belum menjadi satu lifecycle yang jelas.

### 6.2 Assessment → Component → Program

```mermaid
flowchart LR
    Context["Context Bank"] --> Question["Question Bank"]
    Question --> Blueprint["Assessment Blueprint"]
    Blueprint --> Component["Assessment component"]
    Component --> Program["Program composition"]
    Program --> Enrollment["Participant/Access"]
    Enrollment --> Monitor["Assessment sessions/results"]
```

Gap:

- Question/Context/Blueprint tidak terlihat sebagai flow guided dari Program Builder.
- Completion assessment hanya mengecek exam_package_ids pada component; validasi soal approved/status lain perlu audit.
- Blueprint, component, dan program dapat digunakan lintas cabang tetapi ownership/branch scope belum jelas.

### 6.3 Schedule/Room → Session → Attendance

```mermaid
flowchart LR
    Room["Physical Room"] --> Session["Program/Component Schedule"]
    Mentor["Available Time"] --> Assignment["Mentor assignment"]
    Assignment --> Session
    Session --> Checkin["QR/PIN/check-in"]
    Checkin --> Monitor["Schedule evaluation"]
```

Gap:

- Dua konsep Schedule ada: Schedule Tool dan Component Schedule. Hubungan yang mengikat keduanya belum dijelaskan.
- Physical Room dan Available Time belum terbukti punya single source of truth untuk conflict checking lintas batch/session.
- Room capacity, mentor availability, student quota, and branch scope perlu dicek atomik.

### 6.4 Finance → Enrollment/Certificate

Order paid dapat membuat ProgramAccess, tetapi installment/cicilan, hold, refund, dan certificate blocking perlu dipastikan sebagai satu state machine.

Gap:

- Kapan access dibuka untuk partial payment dan kapan dilock?
- Siapa yang boleh approve bypass?
- Apakah refund/revoke mengubah access/certificate?
- Apakah certificate dapat diterbitkan sebelum fully paid?
- Hold balance dan withdrawal tidak terlihat terhubung ke delivery completion/revenue split end-to-end.

## 7. Daftar plot hole/sidebar gap

### Kritis

1. Branch memiliki menu tetapi tidak ada alur CRUD branch nyata pada route yang diperiksa.
2. Admin page tidak memiliki role/permission prop eksplisit pada `/admin`.
3. Program PUBLISHED dan batch running/completed tidak terhubung sebagai lifecycle Cockpit.
4. Tidak ada sistem state yang jelas untuk program running/finished lintas self-paced dan scheduled.
5. Role `member/student/participant` belum sinkron dengan enrollment.
6. Component catalog memiliki dua konteks: menu Component root dan Workspace Component yang disebut belum dibuat.
7. Forum, Participant, Materials, Voucher, Store Point, Landing Layout, Documentation/Backup dapat menjadi placeholder.
8. Telescope disebut sidebar tetapi tidak ada seed menu terdeteksi.
9. Branch scope tidak terbukti konsisten lintas program, batch, room, order, and reporting.

### Tinggi

10. Admin pusat, admin cabang, manajer cabang, admin operasional memiliki batas tanggung jawab yang belum jelas.
11. Publish checklist tidak menampilkan dependency gap secara terstruktur.
12. Batch/sesi transition tidak memiliki guard waktu/room/mentor yang cukup jelas.
13. UNPUBLISH/ARCHIVE dampaknya pada peserta aktif, access, order, dan refund belum jelas.
14. Kapan certificate blocking dan issuance terjadi belum menjadi satu flow.
15. Assessment blueprint/component/program ownership lintas branch tidak jelas.
16. Schedule Tool dan Component Schedule dapat membuat dua sumber jadwal.
17. Menu sidebars dapat berbeda dari ViewMap; menu aktif dapat jatuh ke Placeholder.
18. Documentation tidak jelas apakah docs viewer internal atau CMS.

### Sedang

19. Clone program, restore program, cancel batch/session, transfer peserta perlu SOP.
20. Admin action harus memiliki confirmation, reason, audit log, and rollback policy.
21. Dashboard belum jelas apakah metrik berasal dari catalog, paid order, access, batch, atau completion.
22. Menu System dan Database perlu privilege separation.
23. Backup menu memiliki risk false-ready jika UI belum menjalankan pg_dump/restore nyata.

## 8. Rekomendasi pemecahan alur admin

### A. Branch operating model

Pisahkan Branch Master dan Branch Operations:

- Branch Master: CRUD, status, region, timezone, active period.
- Branch Operations: users, rooms, mentors, available time, batches/sessions.
- Consolidation: read-only/dashboard aggregate bagi pusat.

Tentukan role:

- Pusat: create/manage branch dan melihat semua.
- Manajer cabang: approval operasional cabang.
- Admin cabang: execute master/operational cabang.
- Admin operasional: menjalankan delivery lintas cabang sesuai permission.

### B. Program Lifecycle Cockpit

Tambahkan satu halaman di Workspace > Program:

- Publication/readiness checklist.
- Component dependency status.
- Batch/sessions list.
- Enrollment count/capacity.
- Running/completion status.
- Certificate rule status.
- Action publish/unpublish/archive dengan reason.

### C. Delivery state machine

Definisikan event triggers:

- OPEN: enrollment dibuka.
- RUNNING: start date tercapai atau admin action.
- COMPLETED: end date tercapai dan eligibility rules terpenuhi atau admin close.
- CANCELLED: reason/refund/access policy.

### D. Role separation

- Academic: compose program/content/assessment.
- Operations: manage batch/session/room/mentor.
- Finance: payment/installment/refund/withdrawal.
- Branch: execution dan approval cabang.
- Central: publish and global governance.

### E. Component Registry

Selaraskan Workspace > Component yang disebut Roni sebagai registry/reusable catalog dengan menu Component. Hindari dua menu yang tampak sama dengan source data berbeda.

## 9. Pertanyaan keputusan yang perlu dijawab sebelum desain final

1. Apakah admin cabang boleh membuat branch baru atau hanya pusat?
2. Apakah admin cabang boleh membuat program sendiri atau hanya menjalankan program pusat?
3. Apa status program yang sedang berjalan: PUBLISHED, batch RUNNING, atau keduanya?
4. Apakah program selesai ditentukan batch end date, completion access, atau manual close?
5. Apakah self-paced course memiliki batch/session atau lifecycle tersendiri?
6. Apakah enrollment ke program self-paced dapat terjadi tanpa batch?
7. Apakah member dapat menjadi student role otomatis setelah paid/free enrollment?
8. Siapa pemilik assessment/component/material secara global/cabang?
9. Apa dampak UNPUBLISH/ARCHIVE pada peserta aktif dan akses?
10. Apakah refunds otomatis menutup/revoke access/certificate?
11. Apa hubungan Schedule Tool dengan Component Schedule?
12. Apakah Telescope akan menjadi embedded menu internal atau external link?

## 10. File terkait utama

- Sidebar seed: `apps/api/database/seeders/MenuSeeder.php`
- Admin shell/view map: `apps/web/src/components/admin/layout/AdminLayout.tsx`
- Admin sidebar: `apps/web/src/components/admin/layout/AdminSidebar.tsx`
- Branch/consolidation: `apps/api/app/Domain/Admin/AmsConsolidationController.php`
- Branch route/options: `apps/api/routes/api.php`, `apps/api/app/Domain/Admin/UserController.php`
- Program: `apps/api/app/Domain/Admin/ProgramController.php`
- Program actions: `apps/api/app/Actions/Programs/**`
- Program transitions: `apps/api/app/Actions/Programs/TransitionProgram.php`, `TransitionBatch.php`, `TransitionSession.php`
- Program access: `apps/api/app/Actions/Access/**`
- Program UI: `apps/web/src/components/admin/views/Programs/**`
- Enrollment: `apps/web/src/components/admin/views/Enrollments/view.tsx`
- Schedule/room: `apps/api/app/Domain/Learning/ScheduleComponentController.php`, `apps/api/app/Domain/Admin/PhysicalRoomController.php`
- Admin routes: `apps/api/routes/api.php`
