# Audit Material Tool - Learning Topic

> **Status:** Sebagian berfungsi lokal
>
> **Tanggal audit:** 2 Januari 2027
>
> **Rujukan:** [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa menu Admin **Learning Topic** pada sidebar **Material Tool**, dari child menu sampai CRUD API dan pengguna Member, Student, serta Mentor.

## Status singkat

Learning Topic merupakan satu-satunya child Material Tool yang mempunyai UI aktif.

UI mendukung:

- Daftar topik.
- Pencarian nama, kode, dan grup.
- Tambah topik.
- Edit topik.
- Nonaktifkan topik.
- Status aktif/nonaktif.
- Urutan dan deskripsi.

Backend mendukung CRUD dan permission khusus.

## UI dan tombol

| Aksi | UI | API | Status |
| --- | --- | --- | --- |
| Buka halaman | Tersedia | Tidak memakai API saat render awal | Berjalan |
| Cari | Tersedia | `GET /api/v1/learning/topics?search=...&include_inactive=true` | Berjalan |
| Tambah Topik | Tersedia | `POST /api/v1/learning/topics` | Berjalan |
| Edit | Tersedia | `PUT /api/v1/learning/topics/{id}` | Berjalan |
| Nonaktifkan | Tersedia | `DELETE /api/v1/learning/topics/{id}` | Berjalan sebagai deactivation |
| Aktifkan kembali | Tersedia lewat form edit | `PUT` dengan `is_active=true` | Berjalan |
| Ganti kode saat edit | Tidak tampil | Update backend tidak menerima `code` | Sesuai |

## Route Backend

- `GET|HEAD /api/v1/learning/topics`
- `POST /api/v1/learning/topics`
- `PUT /api/v1/learning/topics/{id}`
- `DELETE /api/v1/learning/topics/{id}`

Permission:

- Read: `materials-topic.view|materials-topic.manage|manage_learning_content|manage_global_settings`
- Create/update/delete: `materials-topic.manage|manage_learning_content|manage_global_settings`

## Alur data

1. Admin membuka Learning Topic.
2. UI memanggil `/api/v1/learning/topics?include_inactive=true`.
3. Backend memfilter `row_status=1`.
4. Admin menambah atau mengubah topik.
5. Topik aktif dipakai sebagai pilihan pada form dan profil Mentor.
6. Nonaktif hanya mengubah `is_active=false`; record tidak dihapus.

## Temuan

### 1. UI dan API sudah terhubung

**Lokasi**

- UI: `apps/web/src/components/admin/views/LearningTopics/view.tsx`
- API client: `apps/web/src/lib/api.ts`
- Controller: `apps/api/app/Domain/Learning/LearningTopicController.php`
- Route: `apps/api/routes/api.php`

**Bukti**

Create, search, update, dan deactivate lulus feature test.

**Risiko tersisa**

- Browser smoke login dan klik tombol belum dijalankan.
- Tidak ada paginasi; dataset Learning Topic diperkirakan kecil tetapi perlu dipantau.

### 2. Ganti kode sengaja tidak disediakan saat edit

**Lokasi**

- UI form edit
- `LearningTopicController::update`

**Masalah**

UI tidak menampilkan kode saat edit dan backend tidak menerima field `code`.

**Keputusan saat ini**

Kode dianggap identifier tetap setelah topik dibuat.

**Dampak jika berubah**

Jika kebutuhan produk mengizinkan ganti kode, test uniqueness dan penggunaan referensi existing wajib ditambah.

## Dampak per role

### Member

- Tidak menerima menu Learning Topic tanpa permission material.
- Hanya dapat memakai topik lewat profil atau tampilan yang memperlihatkan topik Mentor.

### Student

- Tidak mengelola Learning Topic.
- Topik dapat menjadi metadata pada Mentor atau materi terkait.
- Tidak boleh mengubah topik melalui endpoint Admin.

### Mentor

- Aktif sebagai pilihan pada form mentor/topic.
- Tidak dapat mengelola katalog kecuali memiliki permission learning content/material.
- Topik aktif dapat dipilih; topik nonaktif harus hilang sebagai opsi baru.

## Perbaikan yang masih terbuka

- [ ] Tambah pagination jika daftar topik tumbuh besar.
- [ ] Tambah browser smoke tambah/edit/search/nonaktifkan.
- [ ] Pastikan topik nonaktif tidak masih dipilih oleh Mentor yang sudah tersimpan.
- [ ] Tambah test role member/student/mentor menolak create/update/delete.
- [ ] Verifikasi branch scope jika topik nantinya tidak bersifat global.

## Bukti verifikasi

- `LearningMenuEndpointsTest`: **9 test lulus** pada suite target.
- `MenuSeederTest`: **5 test lulus** pada suite target.
- Route Learning Topics terdaftar dengan permission.

Belum diuji:

- Browser live.
- Viewport responsive.
- PostgreSQL.
- Deployment.
