# Audit Component Tool - Media Library

> Status: Aktif lokal
> Tanggal: 2 Januari 2027
> Rujukan: [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa Media Library dan media asset pada Component Tool serta akses media Student/Mentor.

## Route utama

- GET /api/v1/admin/media-library
- POST /api/v1/admin/media-library/upload
- DELETE /api/v1/admin/media-library/{mediaAsset}
- POST /api/v1/admin/programs/{program}/media-assets
- DELETE /api/v1/admin/programs/{program}/media-assets/{mediaAsset}
- GET /api/v1/workspace/accesses/{access}/media-assets/{asset}

## Aksi UI

Upload, daftar, filter/pencarian, preview, dan hapus tersedia.

Backend memblokir executable, oversized file, referensi media yang masih dipakai, dan hanya mengizinkan media published/referenced pada workspace.

## Peran

- Member/Student hanya mengunduh media dari entitlement Workspace yang sah.
- Mentor dapat melihat media terkait teaching bila permission dan assignment mengizinkan.
- Admin memakai media upload/delete permission.

## Bukti

ComponentMediaAssetTest lulus untuk private storage, MIME/size, referenced delete, dan cross-user download.

Belum diuji: storage production/R2, virus/malware scanning, signed URL expiry, dan browser mobile.
