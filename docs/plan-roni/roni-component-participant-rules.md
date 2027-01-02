# Audit Component Tool - Participant Rules

> Status: Aktif lokal
> Tanggal: 2 Januari 2027
> Rujukan: [to-do-list-31des.md](../to-do-list-31des.md)

## Tujuan

Memeriksa aturan peserta per batch: max group, tipe single/double, leader/member, invitation, dan access lifetime.

## Route

Route Admin nested per Program/Batch pada /api/v1/admin/programs/{program}/batches/{batch}/participants, mencakup list, rule, groups, members, dan leader.

## Aksi UI

UI mencakup search/filter, tambah/edit peserta, group, leader, code regeneration, dan delete.

Backend mengelola active ProgramAccess, group capacity, dan membership consistency.

## Peran

- Student menjadi participant berdasarkan enrollment/ProgramAccess.
- Mentor hanya melihat participant melalui assignment/session yang sah.
- Admin mengelola roster dengan permission component-participant.manage.

## Bukti

ParticipantRulesTest lulus untuk roster, group limit, read/manage permission, dan reject tanpa permission.

Belum diuji: invitation redeem lifecycle dan race concurrent group assignment.
