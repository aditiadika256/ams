# Audit Component Tool - Forum

> Status: Aktif lokal
> Tanggal: 2 Januari 2027
> Rujukan: [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa daftar link forum WhatsApp yang terikat pada Program dan Student.

## Route

- GET /api/v1/admin/component-forum-options
- GET/POST /api/v1/admin/component-forums
- PUT/DELETE /api/v1/admin/component-forums/{id}

Permission: component-forum.manage/component-definition.view/manage_learning_content/manage_global_settings.

## Aksi UI

Cari, filter status/program, buat entri, isi WhatsApp link, edit, dan hapus tersedia.

Backend hanya menerima active student, link HTTPS, dan memiliki summary pending/active.

## Peran

- Student dapat menggunakan forum sebagai konten terkait enrollment.
- Mentor dapat memakai forum sebagai teaching link bila route Workspace mengarahkannya.
- Member tidak boleh mendapat active forum tanpa entitlement Student/ProgramAccess.

## Bukti

LearningMenuEndpointsTest lulus untuk student-only options, HTTPS, create/update/delete, dan permission.
