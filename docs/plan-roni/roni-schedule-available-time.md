# Audit Schedule Tool - Available Time

> Status: Aktif lokal
> Tanggal: 2 Januari 2027
> Rujukan: [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa Available Time pada sidebar Schedule Tool, termasuk bulk generate, edit, delete, branch, mentor, room, dan alur Student/Mentor.

## Route

- GET /api/v1/learning/available-times
- POST /api/v1/learning/available-times/bulk-generate
- PATCH /api/v1/learning/available-times/{id}
- DELETE /api/v1/learning/available-times/{id}

Permission: schedule-available-time.view/manage dan view_dashboard_learning.

## Aksi UI

Daftar/filter/pagination, pilih mentor, generate rentang waktu berulang, ubah status, edit metadata, dan delete tersedia.

Generate memvalidasi overlap, branch mentor, dan branch room. Delete merupakan soft delete.

## Peran

- Member/Student tidak boleh memakai endpoint Admin.
- Mentor memakai route mentor/schedules dan workspace sesuai assignment.
- Admin cabang dibatasi mentor/room cabangnya; global role lintas branch.

## Bukti

ScheduleAndLinkFlowTest dan AdminRouteAuthorizationTest lulus untuk overlap, branch guard, dan permission.

Belum diuji: browser live, bulk throughput PostgreSQL, 390/360, dan source-of-truth booking terpisah.
