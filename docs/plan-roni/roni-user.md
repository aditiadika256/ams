# Audit Menu Admin User dan Alur Pengguna

> **Status:** Terbuka
>
> **Tanggal audit:** 2 Januari 2027
>
> **Rujukan backlog:** [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Mengecek menu Admin User dari UI sampai API dan membandingkannya dengan route yang digunakan oleh `member`, `student`, dan `mentor`.

Audit mencakup:

- Daftar user, pencarian, filter, pagination, dan statistik.
- Tambah, edit, detail, status, verifikasi, reset password, dan hapus.
- Route Admin dan permission backend.
- Branch scope untuk admin pusat dan admin cabang.
- Profil, password, cabang, workspace, dan entitlements pada sisi non-admin.

## Ringkasan

UI menu Admin User sudah tersedia dan build frontend lulus, tetapi beberapa tombol utama belum mempunyai endpoint backend yang cocok.

Temuan yang wajib ditutup terlebih dahulu:

1. Verifikasi profil dan reset password memanggil route yang tidak ada.
2. Edit profil detail mengirim `branch_id`, padahal backend melarang perubahan langsung melalui endpoint tersebut.
3. Field phone, profil tambahan, dan verifikasi tidak dipersistkan oleh endpoint user saat ini.
4. Branch scope belum konsisten untuk setiap role yang mempunyai permission user cabang.
5. Hapus UI memakai label soft delete, tetapi model User belum menggunakan soft delete.
6. Filter status, verifikasi, inactive 6 bulan, dan sorting belum diproses backend.

## Komparasi UI dan API Admin

### Tombol pada daftar user

| Tombol / aksi | UI | API route aktual | Hasil audit |
| --- | --- | --- | --- |
| Cari dan pagination | Tersedia | `GET /api/v1/admin/users` | Sebagian berjalan |
| Filter role dan branch | Tersedia | `GET /api/v1/admin/users` | Sebagian berjalan |
| Filter status | Tersedia | Tidak diproses controller | Terbuka |
| Filter verifikasi | Tersedia | Tidak diproses controller | Terbuka |
| Filter inactive 6 bulan | Tersedia | Tidak diproses controller | Terbuka |
| Sorting | Tersedia | Tidak diproses controller | Terbuka |
| Tambah User | Tersedia | `POST /api/v1/admin/users` | Sebagian berjalan |
| Edit User | Tersedia | `PUT/PATCH /api/v1/admin/users/{id}` | Sebagian berjalan |
| Lihat detail/profil | Tersedia | `GET /api/v1/admin/users/{id}` | UI tersedia, profil belum lengkap |
| Copy link statistik | Tersedia | Route profil publik terpisah | Belum diverifikasi live |
| Ubah status | Tersedia | `POST /api/v1/admin/users/{id}/status` | Berjalan |
| Verificate/Buka verifikasi | Tersedia | `/admin/users/{id}/verify` dipanggil frontend | Tidak ada route backend |
| Reset Password | Tersedia | `/admin/users/{id}/reset-password` dipanggil frontend | Tidak ada route backend |
| Hapus | Tersedia | `DELETE /api/v1/admin/users/{id}` | Berjalan sebagai hard delete |

Route Admin yang ada saat ini adalah:

- `GET|HEAD /api/v1/admin/users`
- `POST /api/v1/admin/users`
- `GET|HEAD /api/v1/admin/users/{user}`
- `PUT|PATCH /api/v1/admin/users/{user}`
- `DELETE /api/v1/admin/users/{user}`
- `POST /api/v1/admin/users/{id}/status`

Semua route memakai permission `manage_users_global|manage_users_branch` dan autentikasi Sanctum.

### Tambah dan edit

Backend mendukung nama, email, password, role web, branch awal, dan status.

Backend belum menerima atau menyimpan seluruh field yang dikirim oleh UI detail:

- `phone`
- `is_verified`
- `profile`
- field TTL, orang tua/wali, sekolah, alamat, kota, provinsi, dan kode pos

Form tambah juga mengirim `is_verified`, tetapi endpoint create tidak menyimpan data tersebut.

Halaman detail mengirim `branch_id` saat menyimpan profil. Backend memakai `branch_id => prohibited`, sehingga pengiriman tersebut dapat menghasilkan HTTP 422. Perubahan cabang harus tetap memakai flow Branch Change Request.

## Temuan

### 1. Aksi verifikasi dan reset password putus

**Lokasi**

- Frontend: `apps/web/src/lib/api.ts:1865-1871`
- Frontend action: `apps/web/src/components/admin/views/Users/view.tsx`
- Backend: `apps/api/routes/api.php:431-433`

**Masalah**

Frontend memanggil:

- `POST /api/v1/admin/users/{id}/verify`
- `POST /api/v1/admin/users/{id}/reset-password`

Kedua route tidak tersedia pada Laravel.

**Perbaikan terkecil**

Tambah route permission-protected beserta controller method dan feature test untuk guest, member, student, mentor, admin cabang, dan admin global.

**Dampak jika dilewati**

Dua tombol pada UI gagal dengan respons 404.

### 2. Branch scope Admin Users tidak konsisten

**Lokasi**

- `apps/api/app/Domain/Admin/UserController.php:43`
- `apps/api/app/Domain/Admin/UserController.php:115`
- `apps/api/app/Domain/Admin/UserController.php:168`
- `apps/api/app/Domain/Admin/UserController.php:244`
- `apps/api/app/Domain/Admin/UserController.php:328`

**Masalah**

Pembatasan controller hanya mengecek role `manajer_cabang` dan pengecualian `superadmin`. Pengguna cabang lain yang mempunyai `manage_users_branch` tidak otomatis terikat branch scope dari controller.

**Perbaikan terkecil**

Satu helper/guard menentukan:

- Global: `superadmin`, `super_admin`, dan `direktur`.
- Cabang: semua role non-global dengan `branch_id`, dibatasi pada cabang tersebut.
- Tanpa cabang: hanya record tanpa cabang.

Gunakan aturan yang sama pada index, show, update, status, dan destroy.

**Dampak jika dilewati**

Admin dengan permission cabang dapat membaca atau mengubah user lintas cabang.

### 3. Edit detail mengirim field branch_id yang dilarang

**Lokasi**

- `apps/web/src/app/admin/users/[id]/page.tsx:240`
- `apps/api/app/Domain/Admin/UserController.php:194`

**Masalah**

Frontend mengirim `branch_id`, tetapi backend mencegah perubahan langsung lewat `prohibited`.

**Perbaikan terkecil**

Hapus `branch_id` dari payload edit detail. Ubah branch hanya melalui:

- Permintaan user melalui `/api/v1/auth/branch-change-requests`
- Persetujuan admin melalui route branch-change-request

**Dampak jika dilewati**

Tombol Simpan dapat gagal HTTP 422 meskipun field lain valid.

### 4. Field profil Admin User tidak terintegrasi

**Lokasi**

- `apps/web/src/components/admin/views/Users/form.tsx`
- `apps/web/src/app/admin/users/[id]/page.tsx`
- `apps/api/app/Domain/Admin/UserController.php`
- `apps/api/app/Domain/Auth/AuthController.php:349-390`

**Masalah**

UI mengirim field profil yang tidak diproses oleh `UserController`. Sisi user memakai `UserProfile`, tetapi admin belum mempunyai kontrak sinkron yang lengkap.

**Perbaikan terkecil**

Pisahkan aksi yang benar-benar didukung. Jika field harus diadmin:

- Validasi field di backend.
- Update/create `UserProfile`.
- Sinkronkan `profile_verified_at` atau `is_verified` sebagai satu source of truth.
- Tambahkan response resource yang konsisten.

**Dampak jika dilewati**

Admin mendapat pesan berhasil tetapi data tidak berubah.

### 5. Hapus UI tidak sama dengan soft delete

**Lokasi**

- `apps/web/src/components/admin/views/Users/view.tsx`
- `apps/api/app/Models/User.php`
- `apps/api/app/Domain/Admin/UserController.php:328`

**Masalah**

UI menyebut “Soft Delete”, tetapi `User` tidak memakai `SoftDeletes` dan controller memanggil `$user->delete()`.

**Perbaikan terkecil**

Gunakan `SoftDeletes`, migration `deleted_at`, dan test restore/list hanya aktif. Jika soft delete tidak menjadi keputusan produk, ubah label UI menjadi `Hapus Permanen` dan tambahkan konfirmasi risiko.

**Dampak jika dilewati**

Data riwayat user dapat hilang atau foreign key dapat diblokir.

### 6. Filter Admin User belum menjadi kontrak backend

**Lokasi**

- `apps/web/src/components/admin/views/Users/view.tsx:280`
- `apps/api/app/Domain/Admin/UserController.php:43`

**Masalah**

Frontend mengirim:

- `status`
- `verified`
- `inactive_6m`
- `sort`

Backend belum memproses field tersebut. Statistik dan scope juga belum konsisten sebagai response server.

**Perbaikan terkecil**

Tambahkan filter, sorting, statistik, dan scope pada `index()` melalui query terpisah yang testable.

**Dampak jika dilewati**

Filter tampak aktif tetapi hasilnya tidak sesuai.

## Perbandingan Peran Pengguna

### Member

- Registrasi otomatis menetapkan role `member`.
- Memiliki profil melalui `/profile`.
- Dapat mengganti nama dan mengajukan perubahan cabang.
- Dapat mengubah password melalui `/settings?tab=password`.
- Hak Workspace ditentukan oleh `ProgramAccess`, bukan hanya role.

### Student

- `student` adalah role teknis terpisah.
- Hak enrollment dan workspace memakai `ProgramAccess`.
- Siswa tetap dapat mengakses enrollment miliknya lintas cabang.
- UI profil dan workspace perlu memakai role sekaligus entitlement.

### Mentor

- Mentor dapat mempunyai role `mentor_utama` atau `mentor_harian`.
- Hiring mempertahankan role lama dan menambahkan role mentor yang dipilih.
- Mentor mempunyai route profil khusus, specialization, available time, workspace, dan jadwal.
- Mentor tidak boleh mendapat akses recruitment hanya karena memiliki permission learning content.

## Route Sisi Non-Admin

Route profil dan keamanan yang tersedia:

- `GET /api/v1/auth/profile`
- `PUT /api/v1/auth/profile`
- `POST /api/v1/auth/change-password`
- `POST /api/v1/auth/profile/upload-house-photo`
- `GET /api/v1/auth/branch-change-requests`
- `POST /api/v1/auth/branch-change-requests`

Halaman frontend yang relevan:

- `/profile`
- `/settings`
- `/settings?tab=password`
- `/workspace`
- `/workspace/accesses/{accessId}`
- `/achievements`
- `/wallet`
- `/saldo-dan-points`

## Urutan Pekerjaan

### Task 1: Branch scope dan permission

**Files:**

- Modify: `apps/api/app/Domain/Admin/UserController.php`
- Modify: `apps/api/tests/Feature/AdminRouteAuthorizationTest.php`
- Add: feature test untuk global, branch, user tanpa branch, guest, member, student, dan mentor.

**TDD step**

1. Tambah test bahwa role `manage_users_branch` lintas cabang ditolak.
2. Tambah test bahwa global role dapat lintas cabang.
3. Jalankan test dan pastikan gagal sebelum implementasi.
4. Terapkan guard yang sama pada seluruh method UserController.
5. Jalankan suite target dan pastikan hijau.

### Task 2: Tambahkan verifikasi dan reset password

**Files:**

- Modify: `apps/api/routes/api.php`
- Modify: `apps/api/app/Domain/Admin/UserController.php`
- Modify: `apps/web/src/lib/api.ts`
- Modify: `apps/web/src/components/admin/views/Users/view.tsx`
- Modify: `apps/web/src/app/admin/users/[id]/page.tsx`
- Add: feature test backend untuk kedua endpoint.

**TDD step**

1. Tambah feature test untuk 200/403/404 dan minimum password.
2. Jalankan test dan pastikan route belum tersedia.
3. Implementasi route dan controller.
4. Sinkronkan field request frontend.
5. Uji ulang kedua aksi dari UI.

### Task 3: Sinkronkan profil dan branch

**Files:**

- Modify: `apps/api/app/Domain/Admin/UserController.php`
- Modify: `apps/api/app/Http/Resources/UserResource.php`
- Modify: `apps/api/app/Models/User.php`
- Modify: `apps/api/app/Models/UserProfile.php`
- Modify: `apps/web/src/app/admin/users/[id]/page.tsx`
- Modify: `apps/web/src/components/admin/views/Users/form.tsx`

**TDD step**

1. Tambah test create/update profile dan larangan branch_id.
2. Hapus `branch_id` dari payload detail update.
3. Persist field profil dan verifikasi yang disetujui.
4. Pastikan perubahan profil terlihat pada `/auth/profile`.

### Task 4: Tentukan soft delete

**Files:**

- Modify: `apps/api/app/Models/User.php`
- Add: migration `deleted_at` bila soft delete dipilih
- Modify: `apps/api/app/Domain/Admin/UserController.php`
- Modify: `apps/web/src/components/admin/views/Users/view.tsx`
- Add: feature test index/delete/restore.

**TDD step**

1. Tambah test bahwa user terhapus tidak muncul pada list.
2. Tambah test bahwa riwayat foreign key tetap tersedia.
3. Implementasi soft delete atau ubah label menjadi hard delete.

### Task 5: Lengkapi filter backend

**Files:**

- Modify: `apps/api/app/Domain/Admin/UserController.php`
- Modify: `apps/web/src/components/admin/views/Users/view.tsx`
- Add: feature test filter status, verified, inactive 6 bulan, role, branch, search, dan sorting.

**TDD step**

1. Tambah test untuk setiap filter dengan dataset kecil.
2. Pastikan filter menggabungkan branch scope.
3. Implementasi query backend dan response stats.
4. Verifikasi pagination tidak mengubah hasil filter.

### Task 6: Browser smoke per peran

**Files:**

- `apps/web/src/app/admin/users/[id]/page.tsx`
- `apps/web/src/components/admin/views/Users/view.tsx`
- `apps/web/src/app/profile/page.tsx`
- `apps/web/src/app/settings/page.tsx`
- `apps/web/src/app/workspace/page.tsx`

**Langkah verifikasi**

1. Jalankan API dan Next.js lokal.
2. Login sebagai superadmin, admin cabang, member, student, dan mentor.
3. Uji tombol Admin: tambah, edit, detail, status, verifikasi, reset, dan hapus.
4. Uji branch lintas cabang dan route 401/403/422.
5. Uji viewport 1440, 1024, 390, dan 360.
6. Uji profil, password, workspace, dan entitlement dari sisi non-admin.

## Bukti Saat Ini

Verifikasi yang sudah dijalankan:

- Laravel targeted: **31 test, 135 assertion lulus**.
- Frontend program contract: **33 test lulus**.
- Next.js build: compile, TypeScript, dan 33 route generation lulus.
- Route `/admin/users` terdaftar dengan middleware permission.
- Route `/auth/profile` terdaftar dengan Sanctum.
- Tidak ada server web/API aktif pada localhost saat browser check dilakukan.

Belum diverifikasi:

- Browser smoke login dan klik tombol nyata.
- Viewport mobile dan tablet.
- PostgreSQL untuk branch scope dan race data.
- Persistensi field verifikasi dan profil melalui endpoint Admin.
- Implementasi verifikasi dan reset password.

## Gate Selesai

Audit ini dianggap selesai hanya jika:

- [ ] Semua route user mempunyai test guest/role negatif/role positif.
- [ ] Branch scope konsisten untuk semua action.
- [ ] Semua tombol UI mempunyai endpoint dan status error yang jelas.
- [ ] Profil dan verifikasi mempunyai satu source of truth.
- [ ] Reset password mempunyai validasi minimum dan audit action.
- [ ] Soft delete atau hard delete sudah diputuskan dan konsisten.
- [ ] Filter dan sorting server-side lulus test.
- [ ] Member, student, dan mentor lulus browser smoke.
- [ ] PostgreSQL dan responsive smoke tersedia.
