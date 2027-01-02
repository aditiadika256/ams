# Audit Component Tool - Link

> Status: Aktif lokal
> Tanggal: 2 Januari 2027
> Rujukan: [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa External Link component pada Component Tool dan visibility-nya untuk Student.

## Route

- GET/POST /api/v1/learning/components/links
- PUT/DELETE /api/v1/learning/components/links/{id}

Permission: component-link.manage/component-definition.view/program-content/view_dashboard_learning.

## Aksi UI

Cari/filter Program, tambah/edit/hapus, target URL, mentor, open-new-tab, visible-to-students, sort, dan installment lock tersedia.

Backend melakukan HTTPS URL validation dan soft delete.

## Peran

- Student hanya melihat link visible dan jika installment entitlement mengizinkan.
- Mentor dapat menjadi owner/filter pada link.
- Admin mengelola link dan lock.

## Bukti

ScheduleAndLinkFlowTest lulus untuk URL validation dan soft delete.

Belum diuji: browser redirect, installment lock end-to-end, dan cross-branch ownership.
