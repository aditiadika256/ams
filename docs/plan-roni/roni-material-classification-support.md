# Audit Material Tool - Classification Support

> **Status:** Placeholder / belum tersedia
>
> **Tanggal audit:** 2 Januari 2027
>
> **Rujukan:** [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa menu Admin **Classification Support** pada sidebar **Material Tool** untuk Member, Student, Mentor, dan Admin.

## Hasil audit

Child menu terdaftar pada sidebar tetapi tidak mempunyai UI fungsional.

Jika dibuka, AdminLayout menampilkan `PlaceholderView` bertanda:

- Fitur Dalam Pengembangan (Roadmap).
- Layanan & Antarmuka Sedang Disiapkan.
- Rujukan PRD.

Tidak ada route API khusus Classification Support yang terdaftar pada audit ini.

## Route menu

- Menu seed: `admin.sidebar.materials.classification-support`
- View key: `materials-classification-support`
- Permission menu: `materials-classification.manage|manage_learning_content`
- Permission View key: `manage_learning_content|manage_global_settings`

## Status tombol/aksi

Tidak ada tombol CRUD fungsional. Tombol yang tersedia pada placeholder:

| Tombol | Status |
| --- | --- |
| Kembali ke Dashboard | Berjalan; pindah tab dashboard |
| Tambah | Tidak tersedia |
| Edit | Tidak tersedia |
| Hapus | Tidak tersedia |
| Cari/filter | Tidak tersedia |

## Ketergantungan yang belum ditetapkan

Sebelum implementasi, perlu mini-PRD untuk:

- Entitas classification.
- Hubungan dengan Learning Topic.
- Klasifikasi per Program atau global.
- Hierarki parent/child.
- Status aktif/nonaktif.
- Permission view/manage.
- Dampak pada pilihan Materi, Mentor, dan Student.

## Dampak per role

### Member

- Tidak ada layanan aktif untuk role ini.
- Tidak boleh mengakses mutation atau data classification.

### Student

- Tidak ada perubahan materi berdasarkan classification sampai mini-PRD dan API disetujui.
- Tidak boleh mengakses Admin menu.

### Mentor

- Belum ada klasifikasi fungsional yang memengaruhi topic atau materi.
- Mentor tidak boleh mengandalkan placeholder sebagai source of truth.

### Admin

- Menu terlihat bila permission route/menu terpenuhi.
- Menu menampilkan placeholder, bukan data.

## Urutan pekerjaan

1. Buat mini-PRD dan keputusan source of truth.
2. Tambah migration/model jika classification bukan hanya UI.
3. Tambah route list/create/update/deactivate.
4. Tambah permission view/manage khusus.
5. Tambah UI terpisah pada `AdminLayout` view map.
6. Tambah feature test 401/403 dan branch jika classification bersifat cabang.
7. Tambah browser smoke Admin, Member, Student, dan Mentor.

## Gate selesai

- [ ] Bukan placeholder.
- [ ] Ada route, controller, resource, dan migration.
- [ ] Semua tombol berfungsi.
- [ ] Permission dan ownership teruji.
- [ ] Learning Topic atau materi terkait sinkron.
- [ ] Browser responsive smoke lulus.
- [ ] Dokumentasi API dan user/developer guide diperbarui.
