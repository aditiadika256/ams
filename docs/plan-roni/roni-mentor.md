# Audit Menu Admin Mentor dan Alur Pengajar

> **Status:** Terbuka
>
> **Tanggal audit:** 2 Januari 2027
>
> **Rujukan backlog:** [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Mengecek menu Admin Mentor, rekrutmen mentor, profil mentor, jadwal, dan workspace mentor dari UI sampai API.

Audit mencakup:

- Daftar mentor, pencarian, filter, sorting, pagination, dan statistik.
- Tambah, edit, detail, aktif/nonaktif, dan hapus mentor.
- Learning Topic, jenis mentor, WhatsApp, CV, branch, dan role mentor.
- Lamaran publik dan pipeline rekrutmen Admin.
- Hak mentor utama dan mentor harian pada workspace, booking, jadwal, attendance, dan payout.

## Ringkasan

UI menu mentor tersedia, form lamaran publik tersedia, dan pipeline rekrutmen Admin tersedia.

Temuan yang wajib ditutup:

1. Filter daftar frontend belum diterapkan penuh oleh backend.
2. Field jenis mentor, Learning Topic, phone, CV, dan beberapa data profil belum dipersistkan oleh MentorController.
3. Status mentor punya dua jalur UI tetapi satu route `/status` belum terdaftar.
4. Add mentor mengirim `specialization` yang tidak diwajibkan secara konsisten oleh UI.
5. Delete UI memakai label arsip, tetapi backend menghapus mentor record langsung.
6. Branch scope dan role `mentor_utama`/`mentor_harian` perlu diuji lintas cabang.
7. Recruitment public tidak membuat akun atau role user sebelum status hired; perilaku bergantung pada email yang sudah terdaftar.

## Route Backend Mentor

Route aktif saat ini:

- `GET|HEAD /api/v1/learning/mentors`
- `POST /api/v1/learning/mentors`
- `GET|HEAD /api/v1/learning/mentors/{mentor}`
- `PUT|PATCH /api/v1/learning/mentors/{mentor}`
- `DELETE /api/v1/learning/mentors/{mentor}`
- `GET|HEAD /api/v1/learning/mentors/{mentor}/schedules`
- `POST /api/v1/learning/mentors/{mentor}/schedules`
- `PUT /api/v1/learning/mentors/{mentor}/schedules/{schedule}`
- `DELETE /api/v1/learning/mentors/{mentor}/schedules/{schedule}`
- `POST /api/v1/mentor-applications`
- `GET|HEAD /api/v1/admin/mentor-applications`
- `GET|HEAD /api/v1/admin/mentor-applications/{id}`
- `PATCH /api/v1/admin/mentor-applications/{id}/status`

Route mentor workspace tersedia:

- `GET /api/v1/mentor/schedules`
- `GET /api/v1/mentor/booking-requests`
- `POST /api/v1/mentor/booking-requests/{id}/respond`
- `POST /api/v1/mentor/booking-requests/{id}/complete`
- `GET /api/v1/mentor/session-logs`
- `GET /api/v1/mentor/payslips/{id}`
- `GET|POST /api/v1/mentor/sessions/{session}/attendances`
- `POST /api/v1/mentor/sessions/{session}/complete-and-log`
- `GET /api/v1/mentor/sessions/{session}/participants`

## Matriks Aksi Admin Mentor

| Aksi | UI | API route aktual | Hasil audit |
| --- | --- | --- | --- |
| Cari mentor | Tersedia | `GET /api/v1/learning/mentors` | Sebagian; backend belum memakai search |
| Filter status | Tersedia | `GET /api/v1/learning/mentors` | Terbuka; parameter belum diproses |
| Filter Learning Topic | Tersedia | `GET /api/v1/learning/mentors` | Terbuka; parameter belum diproses |
| Filter cabang | Tersedia | `GET /api/v1/learning/mentors` | Sebagian; branch scope belum konsisten |
| Sorting | Tersedia | `GET /api/v1/learning/mentors` | Terbuka; backend belum menerapkan |
| Pagination | Tersedia | `GET /api/v1/learning/mentors` | Berjalan |
| Tambah mentor | Tersedia | `POST /api/v1/learning/mentors` | Sebagian; field UI tidak sinkron |
| Edit mentor | Tersedia | `PUT/PATCH /api/v1/learning/mentors/{mentor}` | Sebagian; field UI tidak sinkron |
| Lihat detail/profil | Tersedia | `GET /api/v1/learning/mentors/{mentor}` | Sebagian |
| Aktifkan/nonaktifkan | Tersedia | UI memanggil `/learning/mentors/{id}/status` | Route tidak terdaftar |
| Hapus/arsipkan | Tersedia | `DELETE /api/v1/learning/mentors/{mentor}` | Hard delete oleh backend |
| WhatsApp | Tersedia | UI mengirim `phone` | `phone` belum dipersistkan oleh MentorController |
| Learning Topic | Tersedia | UI mengirim `topic_ids` | Belum diproses oleh MentorController |
| Jenis mentor | Tersedia | UI mengirim `employment_type` | Belum dipetakan ke role/backend |
| Lampiran CV | Tersedia | UI mengirim `cv_url` | Tidak ada field mentor aktif |
| Branch | Tersedia | Create menerima branch | Update melarang perubahan direct |

## Matriks Aksi Lamaran Mentor

| Aksi | UI | API route aktual | Hasil audit |
| --- | --- | --- | --- |
| Kirim lamaran publik | Tersedia | `POST /api/v1/mentor-applications` | Berjalan |
| Cari lamaran | Tersedia | `GET /api/v1/admin/mentor-applications` | Berjalan |
| Filter status | Tersedia | `GET /api/v1/admin/mentor-applications` | Berjalan |
| Evaluasi pelamar | Tersedia | Modal Admin tersedia | Berjalan |
| Nilai tes tulis | Tersedia | `PATCH /api/v1/admin/mentor-applications/{id}/status` | Berjalan |
| Catatan wawancara | Tersedia | `PATCH .../status` | Berjalan |
| Pilih role mentor | Tersedia | `PATCH .../status` | Berjalan |
| Terima pelamar | Tersedia | `PATCH .../status` dengan `hired` | Berjalan untuk user berdasarkan email/user_id |
| Tolak pelamar | Tersedia | `PATCH .../status` | Berjalan |
| CV/sertifikat/video | Tersedia sebagai link | `apply` menyimpan URL/upload | Perlu test file size/MIME/storage |

## Temuan

### 1. Filter daftar mentor tidak sinkron

**Lokasi**

- Frontend: `apps/web/src/components/admin/views/Mentors/view.tsx`
- Backend: `apps/api/app/Domain/Learning/MentorController.php:29`

**Masalah**

Frontend mengirim `search`, `status`, `topic_id`, `branch_id`, dan `sort`. Backend hanya memproses `specialization` dan pagination.

**Perbaikan terkecil**

Terapkan filter yang benar-benar dipakai UI pada query Mentor. Pisahkan cache key dari seluruh parameter filter dan branch scope.

**Dampak jika dilewati**

Filter tampak aktif tetapi hasil tidak berubah.

### 2. Field profil mentor UI belum sinkron

**Lokasi**

- `apps/web/src/components/admin/views/Mentors/form.tsx`
- `apps/web/src/app/admin/mentors/[id]/page.tsx`
- `apps/api/app/Domain/Learning/MentorController.php`
- `apps/api/app/Models/Mentor.php`

**Masalah**

UI mengirim:

- `topic_ids`
- `employment_type`
- `phone`
- `cv_url`

Backend validasi/persistence utama hanya memakai specialization, branch, bio, experience, social_links, dan is_active.

**Perbaikan terkecil**

Tambah field/migration atau model relation yang memang canonical:

- `phone` dapat disimpan pada `UserProfile`.
- `cv_url` dapat menjadi bagian dari mentor profile atau application.
- `employment_type` dipetakan ke role `mentor_utama`/`mentor_harian`.
- `topic_ids` disimpan melalui relation yang sudah dipakai backend jika ada.

**Dampak jika dilewati**

UI menampilkan sukses tetapi data tidak tersimpan atau sinkron.

### 3. Aktifkan/nonaktifkan memanggil route tanpa backend

**Lokasi**

- Frontend: `apps/web/src/lib/api.ts`
- Route: `apps/api/routes/api.php`

**Masalah**

Frontend memanggil `POST /api/v1/learning/mentors/{id}/status`, tetapi route tersebut tidak terdaftar.

**Perbaikan terkecil**

Tambahkan route status atau tetap memakai PUT update dengan `is_active`. Jangan tetap mempertahankan dua kontrak yang berbeda.

**Dampak jika dilewati**

Tombol status aktif/nonaktif gagal.

### 4. Create/edit tidak memiliki specialization dari form

**Lokasi**

- `apps/web/src/components/admin/views/Mentors/form.tsx`
- `apps/api/app/Domain/Learning/MentorController.php`

**Masalah**

Backend create mewajibkan `specialization`, tetapi form utama tidak memiliki field specialization yang jelas. Field tersebut bergantung pada data kandidat atau harus ditambahkan ke payload.

**Perbaikan terkecil**

Tambah field specialization pada form atau ambil specialization canonical dari Learning Topic kandidat. Validasi backend harus konsisten.

**Dampak jika dilewati**

Tambah mentor dapat menghasilkan HTTP 422 meskipun form terlihat lengkap.

### 5. Delete dinyatakan arsip tetapi hard delete

**Lokasi**

- `apps/web/src/components/admin/views/Mentors/view.tsx`
- `apps/api/app/Domain/Learning/MentorController.php`
- `apps/api/app/Models/Mentor.php`

**Masalah**

UI menyebut “Hapus / Arsipkan”, tetapi controller memanggil `$mentor->delete()` pada model tanpa soft delete.

**Perbaikan terkecil**

Putuskan hard delete atau soft delete. Jika soft delete dipilih, tambahkan `deleted_at`, filter list, dan test.

**Dampak jika dilewati**

Riwayat assignment dan jadwal mentor dapat hilang atau terblokir.

### 6. Rekrutmen mentor memerlukan canonical role dan account

**Lokasi**

- `apps/api/app/Domain/Learning/MentorApplicationController.php`
- `apps/api/tests/Feature/MentorApplicationRoleAssignmentTest.php`

**Masalah**

Saat `hired`, mentor record dibuat bila ada user yang cocok berdasarkan email atau `user_id`. Jika pelamar belum punya akun, lamaran tidak otomatis membuat account.

**Perbaikan terkecil**

Tetapkan lifecycle terdaftar:

- Pelamar account exists.
- Pelamar guest application.
- Admin membuat/menautkan account.
- Role mentor ditambahkan tanpa menghapus role lama.

**Dampak jika dilewati**

Status hired tidak konsisten dengan user yang mempunyai workspace mentor.

### 7. Upload lamaran belum teruji end-to-end

**Lokasi**

- `apps/api/app/Domain/Learning/MentorApplicationController.php`
- `apps/web/src/app/become-mentor/page.tsx`

**Masalah**

Backend mendukung file PDF/gambar/video, tetapi UI saat ini lebih dominan URL.

**Perbaikan terkecil**

Putuskan URL-only atau file upload menjadi canonical. Uji MIME, size, storage public/private, dan penghapusan lama.

**Dampak jika dilewati**

Link/berkas dapat tidak aman atau tidak dapat dibuka.

## Komparasi Peran

### Member

- Dapat membuka formulir menjadi mentor.
- Lamaran bisa ditautkan ke akun yang sudah login atau dicocokkan berdasarkan email.
- Tidak boleh mengakses pipeline recruitment atau Admin Mentor.

### Student

- Tetap dapat mempunyai role student saat menjadi mentor.
- Mendapat role mentor harian/utama saat hired melalui recruitment atau saat dibuat admin.
- Student tidak boleh mengelola mentor lain tanpa permission.

### Mentor Harian

- Tidak mendapatkan route booking utama yang dibatasi role `mentor_utama`.
- Dapat mempunyai akses jadwal, session, attendance, participant, dan payslip sesuai permission/rute aktif.
- Perlu diuji assignment mentor hanya pada sesi yang ditugaskan.

### Mentor Utama

- Dapat mengelola booking request melalui route `mentor_utama`.
- Tetap dapat mengakses workspace session dan attendance sesuai assignment.
- Tidak boleh melihat recruitment hanya karena memiliki learning content permission.

## Urutan Pekerjaan

### Task 1: Sinkronkan filter, sorting, dan branch scope Mentor

**Files**

- Modify: `apps/api/app/Domain/Learning/MentorController.php`
- Modify: `apps/web/src/components/admin/views/Mentors/view.tsx`
- Add: feature test branch, search, status, topic, sorting, dan pagination.

**TDD**

1. Tambah test untuk setiap parameter.
2. Pastikan user cabang tidak membaca mentor cabang lain.
3. Implementasikan query server-side.
4. Sinkronkan cache key dan invalidation.

### Task 2: Sinkronkan field create/edit mentor

**Files**

- Modify: `apps/api/app/Domain/Learning/MentorController.php`
- Modify: `apps/api/app/Models/Mentor.php`
- Modify: `apps/web/src/components/admin/views/Mentors/form.tsx`
- Modify: `apps/web/src/app/admin/mentors/[id]/page.tsx`
- Add: migration/model relation bila field UI dipilih sebagai canonical.

**TDD**

1. Tambah test create/update semua field yang UI dukung.
2. Pastikan field tidak dikenal ditolak atau diabaikan secara eksplisit.
3. Sinkronkan role employment type dan topic relation.

### Task 3: Tutup route status mentor

**Files**

- Modify: `apps/api/routes/api.php`
- Modify: `apps/api/app/Domain/Learning/MentorController.php`
- Modify: `apps/web/src/lib/api.ts`
- Add: feature test activate/deactivate.

**TDD**

1. Tambah test route status 200/403.
2. Implementasikan satu contract status atau update.
3. Jalankan UI list/detail/status.

### Task 4: Tentukan delete/soft delete mentor

**Files**

- Modify: `apps/api/app/Models/Mentor.php`
- Modify: `apps/api/app/Domain/Learning/MentorController.php`
- Modify: `apps/web/src/components/admin/views/Mentors/view.tsx`
- Add: migration dan test.

**TDD**

1. Tambah test list tidak menampilkan mentor deleted.
2. Pastikan assignment/riwayat tetap aman.
3. Implementasikan soft delete atau ubah label UI.

### Task 5: Tutup lifecycle recruitment

**Files**

- Modify: `apps/api/app/Domain/Learning/MentorApplicationController.php`
- Modify: `apps/web/src/app/admin/mentor-applications/page.tsx`
- Modify: `apps/web/src/app/become-mentor/page.tsx`
- Add: test guest/registered/hired/rejected/withdrawn.

**TDD**

1. Tambah test pelamar terdaftar dan guest.
2. Pastikan hired selalu menghasilkan mentor role sesuai assigned_role.
3. Pastikan rejected/withdrawn tidak membuat Mentor record.

### Task 6: Browser smoke mentor

**Files**

- `apps/web/src/components/admin/views/Mentors/view.tsx`
- `apps/web/src/app/admin/mentors/[id]/page.tsx`
- `apps/web/src/app/admin/mentor-applications/page.tsx`
- `apps/web/src/app/become-mentor/page.tsx`
- `apps/web/src/components/workspace/MentorWorkspaceView.tsx`

**Langkah**

1. Login sebagai superadmin, admin cabang, member, student, mentor harian, dan mentor utama.
2. Uji add/edit/detail/status/delete dan setiap recruitment action.
3. Uji branch lintas cabang, branch change, booking, attendance, dan payslip.
4. Uji viewport 1440, 1024, 390, dan 360.

## Bukti Saat Ini

Verifikasi yang dijalankan:

- Mentor management: **6 test, 35 assertion lulus** pada test file target.
- Mentor application role assignment: **6 test, 28 assertion lulus**.
- Route Admin Mentor dan recruitment terdaftar.
- Recruitment menolak learning-content mentor tanpa permission recruitment.
- Hiring mempertahankan role lama dan menambahkan role mentor yang dipilih.

Belum diverifikasi:

- Browser smoke add/edit/status/delete mentor.
- Browser smoke recruitment dari formulir publik sampai workspace.
- Filter dan sorting server-side.
- Branch scope seluruh mentor endpoint.
- Upload CV/sertifikat/video pada storage public.
- PostgreSQL, 401/403 lintas role, dan responsive smoke.

## Gate Selesai

Audit dianggap selesai hanya jika:

- [ ] Semua filter dan sorting UI bekerja backend.
- [ ] Semua field form create/edit mempunyai field canonical atau tidak ditampilkan.
- [ ] Route status mentor tersedia atau UI menggunakan PUT canonical.
- [ ] Add/edit/update role mentor konsisten.
- [ ] Delete mengimplementasikan soft delete atau label hard delete.
- [ ] Recruitment guest dan registered mempunyai lifecycle yang jelas.
- [ ] Upload file lolos MIME, size, dan storage test.
- [ ] Mentor utama, mentor harian, member, dan student lolos browser smoke.
- [ ] Branch scope, ownership, dan PostgreSQL terverifikasi.
