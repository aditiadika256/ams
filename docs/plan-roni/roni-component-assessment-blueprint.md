# Audit Component Tool - Assessment Blueprint

> Status: Aktif lokal
> Tanggal: 2 Januari 2027
> Rujukan: [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa Assessment Blueprint pada Component Tool sebagai pengikat Bank Soal ke komponen delivery.

## Route

- GET/POST /api/v1/assessment/blueprints
- GET/PUT/PATCH/DELETE /api/v1/assessment/blueprints/{id}

Permission: assessment-blueprint.view/manage dan component-definition.view.

## Aksi UI

Blueprint wizard, search/filter, section, scoring, passing grade, publish state, dan review prerequisites tersedia.

Backend menolak question belum approved dan lintas branch. Archive bank yang dipakai blueprint aktif juga ditolak.

## Peran

- Student hanya menjalankan blueprint melalui exam/package yang sudah diberi entitlement.
- Mentor hanya mengelola bila mempunyai permission create/review/manajemen.
- Member tidak boleh mengakses blueprint Admin tanpa entitlement dan permission.

## Bukti

AssessmentBlueprintTest lulus untuk approved question, ordered sections, branch isolation, dan active bank protection.

Belum diuji: browser wizard lengkap, publish readiness, IRT, dan attempt end-to-end.
