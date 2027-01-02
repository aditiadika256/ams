# Audit Component Tool - Certificate

> Status: Aktif lokal; validasi issuance terbuka
> Tanggal: 2 Januari 2027
> Rujukan: [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa master Certificate Template dan lifecycle sertifikat pada Component Tool.

## Route

- GET/POST /api/v1/admin/certificates/templates
- PUT/DELETE /api/v1/admin/certificates/templates/{id}
- GET /api/v1/admin/certificates
- Route issue, approve, revoke, restore tersedia pada certificate admin.

Permission template view/manage; validation view/approve.

## Aksi UI

Daftar template, tambah/edit/hapus, pilih program, background, layout, dan metadata tersedia.

Template delete adalah soft delete. Public verify mengecek revoked dan approval status.

## Peran

- Student dapat claim/verifikasi sertifikat melalui Workspace/Public Verify.
- Mentor tidak menerbitkan sertifikat kecuali memiliki approval permission.
- Member tidak mengklaim sertifikat tanpa entitlement dan completion criteria.

## Gap

- Claim, manual issue, approval, restore, dan public verification kini memakai satu eligibility gate untuk payment, CBT, attendance, dan approval.
- Browser preview/template belum diuji.
- PDF generation dan deployment belum diverifikasi.
