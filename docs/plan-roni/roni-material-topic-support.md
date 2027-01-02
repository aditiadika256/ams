# Audit Material Tool - Support for Learning Topic

> **Status:** Placeholder / belum tersedia
>
> **Tanggal audit:** 2 Januari 2027
>
> **Rujukan:** [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa menu Admin **Support for Learning Topic** pada sidebar **Material Tool**, termasuk dukungan kepada Member, Student, dan Mentor.

## Hasil audit

Child menu terdaftar, tetapi tidak memiliki UI fungsional atau route backend khusus.

AdminLayout membuka `PlaceholderView` untuk view key:

`materials-topic-support`

Halaman hanya menyediakan indikator pengembangan dan tombol kembali ke Dashboard.

## Route menu

- Menu seed: `admin.sidebar.materials.topic-support`
- View key: `materials-topic-support`
- Permission menu: `materials-support.manage|manage_learning_content`
- Permission View key: `manage_learning_content|manage_global_settings`

## Status tombol/aksi

| Tombol | Status |
| --- | --- |
| Kembali ke Dashboard | Berjalan |
| Tambah support | Tidak tersedia |
| Edit support | Tidak tersedia |
| Hapus support | Tidak tersedia |
| Status aktif/nonaktif | Tidak tersedia |
| Cari/filter | Tidak tersedia |

## Kontrak yang harus ditetapkan

Mini-PRD wajib memutuskan:

- Apa yang dimaksud support: artikel, FAQ, file, link, mentor, atau kombinasi.
- Hubungan dengan satu atau banyak Learning Topic.
- Visibility untuk public, member, student, dan mentor.
- Ownership cabang atau global.
- Status draft/published/archive.
- Pengendalian lampiran dan link eksternal.

## Dampak per role

### Member

- Belum ada support content aktif.
- Tidak boleh mengakses CRUD Admin.

### Student

- Tidak ada layanan support yang dapat dijadikan source of truth.

### Mentor

- Belum ada jalur support topic yang terhubung ke teaching workload atau profil mentor.

### Admin

- Menu tampil hanya sebagai placeholder dan tidak melakukan mutation.

## Urutan pekerjaan

1. Buat mini-PRD dan acceptance criteria.
2. Tentukan model, migration, dan lifecycle.
3. Tambah permission view/manage.
4. Tambah route dan resource API.
5. Tambah UI CRUD pada AdminLayout.
6. Tautkan support ke Learning Topic atau Workspace.
7. Tambah test API, ownership, dan browser.

## Gate selesai

- [ ] Bukan placeholder.
- [ ] Ada source of truth dan lifecycle.
- [ ] API dan UI sinkron.
- [ ] Student/member/mentor melihat content yang benar.
- [ ] Permission 401/403 lulus.
- [ ] Browser responsive smoke lulus.
