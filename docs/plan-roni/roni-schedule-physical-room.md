# Audit Schedule Tool - Physical Room

> Status: Aktif lokal
> Tanggal: 2 Januari 2027
> Rujukan: [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa CRUD Physical Room pada Schedule Tool dan dampaknya pada session, CBT, dan booking.

## Route

- GET /api/v1/admin/physical-rooms
- POST /api/v1/admin/physical-rooms
- PUT/PATCH /api/v1/admin/physical-rooms/{id}
- DELETE /api/v1/admin/physical-rooms/{id}

Permission: schedule-physical-room.view/manage.

## Aksi UI

Cari, filter cabang/type, pagination, tambah, edit, detail, dan hapus tersedia.

Backend membatasi list dan mutation ke cabang admin. Admin lintas cabang tidak boleh dipindahkan branch melalui update.

## Peran

- Member/Student tidak mengelola room.
- Mentor perlu room yang branch-nya sama dengan operational branch/session.
- Admin cabang hanya dapat mengelola room cabangnya.

## Bukti

AdminRouteAuthorizationTest membuktikan view/manage permission dan branch scope.

Penghapusan room aktif diblokir saat masih dipakai oleh MentorSchedule atau ScheduledClassSession (409); implementasi regresi pada ScheduleAndLinkFlowTest.

Belum diuji: capacity race, browser, dan deployment.
