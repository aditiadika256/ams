# Audit Component Tool - Schedule

> Status: Aktif lokal
> Tanggal: 2 Januari 2027
> Rujukan: [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa Schedule Component Definition, class sessions, attendance, QR/PIN, dokumentasi, dan reschedule.

## Route utama

- /api/v1/learning/components/schedules
- /api/v1/learning/class-sessions
- /api/v1/learning/sessions/{sessionId}/start
- /check-in, /reschedule, /feedback
- /override-attendance, /documentation

## Aksi UI

UI memiliki tab definition/session, create/edit schedule, create/start session, room/mentor/student, QR/PIN, attendance, documentation, dan reschedule.

## Peran

- Student melakukan check-in, reschedule, dan feedback menurut ownership rule.
- Mentor mengelola session/attendance sesuai active assignment.
- Admin mengelola definition dan session.

## Bukti

ScheduleAndLinkFlowTest lulus untuk lifecycle, PIN, H-1 policy, attendance, dan link.

Gap utama: source-of-truth jadwal masih perlu disatukan antara available time, schedule component, booking, dan physical room.
