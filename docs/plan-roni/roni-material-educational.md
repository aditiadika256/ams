# Audit Material Tool - Educational

> **Status:** Placeholder / belum tersedia
>
> **Tanggal audit:** 2 Januari 2027
>
> **Rujukan:** [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa menu Admin **Educational** pada sidebar **Material Tool**, termasuk keterhubungannya dengan Member, Student, dan Mentor.

## Hasil audit

Child menu terdaftar, tetapi tidak mempunyai implementasi UI atau route backend khusus.

AdminLayout menampilkan `PlaceholderView` pada view key:

`materials-educational`

Halaman hanya menampilkan indikasi roadmap dan tombol kembali ke Dashboard.

## Route menu

- Menu seed: `admin.sidebar.materials.educational`
- View key: `materials-educational`
- Permission menu: `materials-educational.manage|manage_learning_content`
- Permission View key: `manage_learning_content|manage_global_settings`

## Status tombol/aksi

| Tombol | Status |
| --- | --- |
| Kembali ke Dashboard | Berjalan |
| Tambah konten edukasi | Tidak tersedia |
| Edit konten | Tidak tersedia |
| Hapus/arsip | Tidak tersedia |
| Publish/unpublish | Tidak tersedia |
| Preview | Tidak tersedia |
| Cari/filter | Tidak tersedia |

## Kontrak yang harus ditetapkan

Mini-PRD wajib memutuskan:

- Jenis konten: artikel, video, material, assignment, atau kurasi.
- Entitlement: public, Member, Student, atau Mentor.
- Hubungan ke Program/Batch/Component.
- Lifecycle draft/published/archived.
- Owner cabang atau pusat.
- Media storage, preview, dan publish readiness.
- Dampak perubahan terhadap konten yang sudah diakses.

## Dampak per role

### Member

- Belum ada Educational content yang teruji sebagai konten Member.
- Tidak boleh mengakses mutation Admin.

### Student

- Belum ada kontrak entitlement atau progress untuk konten edukasi.

### Mentor

- Belum ada jalur create/review educational content.
- Tidak boleh mengandalkan permission learning content sebagai bukti entitlement Student.

### Admin

- Menu tampil tetapi hanya placeholder.

## Urutan pekerjaan

1. Buat mini-PRD dan acceptance criteria.
2. Tentukan canonical lifecycle dan owner.
3. Tambah migration/model/resource.
4. Tambah permission view/manage/publish.
5. Tambah UI list/detail/editor/preview.
6. Sinkronkan entitlement ke Program/Workspace.
7. Tambah API, browser, dan permission test.

## Gate selesai

- [ ] Bukan placeholder.
- [ ] Draft/publish/archive teruji.
- [ ] Media dan preview aman.
- [ ] Entitlement Member/Student/Mentor teruji.
- [ ] Tidak ada hard-delete data historical.
- [ ] 401/403 lintas role lulus.
- [ ] Browser responsive smoke lulus.
