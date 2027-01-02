# To-Do Admin Menu AMS — 1 Januari 2027

> **Status dokumen:** Aktif
>
>
>
> Dokumen lama [to-do-list-31des.md](./to-do-list-31des.md) dinyatakan **expired/historis**.
> Dokumen ini adalah ringkasan eksekusi. Detail audit per child menu berada pada folder
> [docs/plan](./plan/) dengan seluruh nama file bertanda `roni-*`.

## 1. Keputusan sebelum implementasi

Selesaikan sebelum fitur baru:

- [ ] Canonical role dan entitlement: `member` adalah role registrasi; hak Workspace ditentukan oleh `ProgramAccess`.
- [ ] Canonical branch: global hanya `superadmin`, `super_admin`, dan `direktur`; role cabang dibatasi cabangnya.
- [ ] Canonical lifecycle untuk Program, Batch, Session, Access, refund, archive/unpublish, dan certificate.
- [ ] Source of truth tunggal untuk mentor availability, schedule component, booking, session, dan physical room.
- [ ] Certificate blocking: payment, seluruh installment paid, attendance, assessment, passing grade, dan approval.

## 2. Urutan eksekusi

1. **P0:** permission, ownership, branch scope, dan route duplicate.
2. **P0:** finance race/state dan PostgreSQL terisolasi.
3. **P1:** lifecycle/booking/jadwal dan source of truth tunggal.
4. **P1:** installment, entitlement, Certificate blocking.
5. **P1:** CBT end-to-end, offline recovery, dan proctoring.
6. **P1:** browser/responsive smoke 1440/1024/390/360.
7. **P2:** hold/split, point ledger, Store, report, dan cleanup.

## 3. P0 — Keamanan dan route

- [x] Tutup boundary `/admin`; menu tidak menggantikan kontrol backend.
- [x] Pastikan guest/role negatif/owner/cabang asing mendapat 401/403/200 yang benar.
- [x] Pastikan branch scope konsisten untuk user, mentor, program, batch, room, order, access, finance, dan report.
- [ ] Hapus atau lindungi route duplicate dan cocokkan matrix API/menu.
- [x] Jalankan audit mutation controller/policy/Form Request.
- [x] Tambahkan regression test untuk setiap aksi sensitif.

## 4. P0 — User

Dokumen: [roni-user.md](./plan/roni-user.md)

- [x] Perbaiki branch scope di seluruh method UserController.
- [x] Hapus `branch_id` dari payload edit detail; gunakan Branch Change Request.
- [x] Implementasikan route verifikasi profil dan reset password.
- [x] Sinkronkan phone, profil tambahan, dan status verifikasi.
- [ ] Putuskan hard delete atau soft delete.
- [x] Implementasikan status/verified/inactive/sort server-side.

## 5. P0 — Mentor

Dokumen: [roni-mentor.md](./plan/roni-mentor.md)

- [x] Sinkronkan filter, sorting, branch scope, dan pagination.
- [ ] Sinkronkan specialization/topic/employment/phone/CV/status.
- [x] Tutup route aktif/nonaktif atau hilangkan endpoint status dari frontend.
- [ ] Putuskan hard delete atau soft delete.
- [ ] Tutup lifecycle recruitment guest dan registered sampai role/workspace tersedia.
- [ ] Uji CV/sertifikat/video, booking, attendance, payslip, dan workspace mentor.

## 6. P0/P1 — Admin menu per sidebar

### Dashboard

- [ ] Cocokkan statistik dashboard dengan branch scope dan permission.
- [ ] Uji loading, empty/error, guest, role cabang, dan global.

### Personal

- [ ] Uji Role Permission, Branch, User, dan Mentor.
- [ ] Tutup data pribadi lintas branch dan recruitment mentor.

### Material Tool

- [Learning Topic](./plan/roni-material-learning-topic.md) — CRUD aktif lokal; browser dan database terbuka.
- [Classification Support](./plan/roni-material-classification-support.md) — placeholder.
- [Support for Learning Topic](./plan/roni-material-topic-support.md) — placeholder.
- [Educational](./plan/roni-material-educational.md) — placeholder.
- [ ] Buat mini-PRD untuk tiga placeholder sebelum implementasi.

### Assessment Tool

- [Context Bank](./plan/roni-assessment-context-bank.md) — sinkronkan media/topic/content format/filter/stats.
- [Question Bank](./plan/roni-assessment-question-bank.md) — sinkronkan topic/tag; pisahkan submit-review dari approve/reject.
- [ ] Tutup answer-key security pada attempt Student.
- [ ] Uji reward, bank archive/restore, branch scope, dan browser wizard.

### Schedule Tool

- [Available Time](./plan/roni-schedule-available-time.md)
- [Physical Room](./plan/roni-schedule-physical-room.md)
- [ ] Satukan source of truth jadwal/booking/room.
- [ ] Uji overlap, capacity, branch, bulk generate, edit/delete, dan race.

### Component Tool

- [Media Library](./plan/roni-component-media-library.md)
- [Assessment Blueprint](./plan/roni-component-assessment-blueprint.md)
- [Certificate](./plan/roni-component-certificate.md)
- [Forum](./plan/roni-component-forum.md)
- [Participant Rules](./plan/roni-component-participant-rules.md)
- [Schedule](./plan/roni-component-schedule.md)
- [Link](./plan/roni-component-link.md)
- [x] Tutup certificate blocking.
- [ ] Tutup QR/PIN, reschedule, media, forum, participant, dan link.

### Workspace

- [Component](./plan/roni-workspace-component.md)
- [Tag](./plan/roni-workspace-tags.md)
- [Program](./plan/roni-workspace-program.md)
- [Enrollment](./plan/roni-workspace-enrollment.md)
- [ ] Tutup lifecycle Program/Batch/Session/Access.
- [x] Tutup certificate eligibility untuk payment, CBT, attendance, dan approval.
- [ ] Uji grant/activate/suspend/restore/revoke/extend serta installment.

### Monitor

- [Live Proctoring](./plan/roni-monitor-live-proctoring.md)
- [Assessment Sessions](./plan/roni-monitor-assessment-sessions.md)
- [Assessment Result](./plan/roni-monitor-assessment-result.md)
- [Assessment Analysis](./plan/roni-monitor-assessment-analysis.md)
- [Certificate Validation](./plan/roni-monitor-certificate-validation.md)
- [Schedule Evaluation](./plan/roni-monitor-schedule-evaluation.md)
- [ ] Uji proctor live, tab switch, token, roster, IRT, export, certificate, dan schedule.

### Finance

- [Voucher](./plan/roni-finance-voucher.md)
- [Order](./plan/roni-finance-order.md)
- [Invoice](./plan/roni-finance-invoice.md)
- [Transaction](./plan/roni-finance-transaction.md)
- [Hold Balances](./plan/roni-finance-hold-balance.md)
- [Report](./plan/roni-finance-report.md)
- [Rekening Pembayaran](./plan/roni-finance-payment-account.md)
- [ ] Sahkan ledger available/hold/disbursed, split, refund/reversal, dan point expiry.
- [ ] Uji race, retry, idempotency, branch report, invoice, withdrawal, dan payment account.

### Landing Page

- [Content Page](./plan/roni-landing-content-page.md)
- [Layout Page](./plan/roni-landing-layout-page.md)
- [ ] Verifikasi browser, SEO, custom code, permission, responsive, dan deployment.

### Store

- [E-Catalog](./plan/roni-store-catalog.md)
- [Point](./plan/roni-store-point.md)
- [Shipment](./plan/roni-store-shipment.md)
- [ ] Tutup stok/refund/expiry, payment Store, shipment, cancellation, concurrency, dan flash sale.

### System

- [Menu Management](./plan/roni-system-menu-management.md)
- [Color Palette](./plan/roni-system-color-palette.md)
- [Documentation](./plan/roni-system-documentation.md)
- [Telescope](./plan/roni-system-telescope.md)
- [ ] Buat mini-PRD Documentation.
- [ ] Verifikasi cache menu/theme, Telescope production, dan permission.

### Database

- [Data Manager](./plan/roni-database-data-manager.md)
- [Backup & Restore](./plan/roni-database-backup-restore.md)
- [ ] Uji PostgreSQL/R2 terisolasi, checksum, recovery key, restore, dan runbook.
- [ ] Jangan menjalankan restore/maintenance/deployment tanpa target aman dan persetujuan.

## 7. CBT dan ketahanan

- [ ] Selesaikan 4-layer CBT: Context/Question -> Blueprint -> Enrollment -> Attempt -> Proctor -> Submit -> IRT -> Publish -> Certificate.
- [x] Uji section timer, scoring, IRT, drop question, dan preservation attempt historis.
- [ ] Uji publish end-to-end.
- [ ] Uji browser restart, stale cache, tab duplikat, partial sync, reconnect P95/P99, dan offline queue.
- [x] Backend tetap menjadi source of truth; jangan andalkan timestamp/HMAC browser.

## 8. Browser dan responsive smoke

- [x] Jalankan server API dan Next.js pada environment terisolasi.
- [ ] Uji public, login, Admin, Workspace, Store, CBT untuk role positif Member/Student/Mentor.
- [x] Uji guest, loading, empty/error, dan console/network pada route utama.
- [ ] Uji role negatif/positif, owner, branch asing, dan error lane autentikasi.
- [x] Uji 1440, 1024, 390, dan 360 px pada 6 route utama.
- [x] Simpan screenshot atau bukti reproduktif yang dapat diperiksa di session browser-smoke.

## 9. CI dan gate rilis

- [ ] CI menjalankan Laravel suite, TypeScript, frontend contract, dan build.
- [ ] Permission/ownership P0 lulus.
- [ ] PostgreSQL race suite dan migration review lulus.
- [ ] Browser/responsive smoke lulus.
- [ ] Backup/restore PostgreSQL/R2 teruji.
- [ ] PRD, TODO lama, inventory, API, dan panduan sinkron dengan bukti aktual.
- [ ] Deployment hanya melalui prosedur resmi.

## 10. Bukti lokal yang sudah ada

| Pekerjaan | Bukti |
| --- | --- |
| P0 User/Mentor/Branch | 41 test / 205 assertion lulus untuk authorization, branch, user, dan mentor |
| P1 Schedule/Room/Booking | 25 test / 218 assertion lulus pada suite Schedule, booking, dan route authorization |
| P1 Certificate Eligibility | 14 test / 122 assertion lulus pada suite certificate, installment, participant, dan progress |
| P1 CBT/Assessment/Answer-Key | 39 test / 300 assertion lulus pada suite offline, answer-key, authorization, branch, dan blueprint |
| P1 Browser Guest Smoke | 24 route/viewport pada 1440/1024/390/360: 0 horizontal overflow; Next MCP session/compile issues bersih |
| User/Mentor/Role | Target suite lulus; bukti route dan role assignment tersedia |
| Material/Forum | Learning menu dan forum test lulus |
| Assessment | 29 test / 244 assertion lulus untuk authorization, branch, blueprint, dan bank |
| Schedule/Component | 36 test / 249 assertion lulus |
| Landing/Store/Database/Menu/Workspace | 77 test / 489 assertion lulus pada suite target |
| Frontend | Production build lulus; 33 contract test lulus pada pemeriksaan sebelumnya |
| P0 Frontend build | Next.js 33 route berhasil build dan TypeScript lulus pada 2 Januari 2027 |
| P0 Migration | `2027_01_02_113442_add_admin_profile_fields_to_users_table` terdaftar pada migration status |

Status di atas adalah bukti lokal, bukan bukti deployment.

## 11. Gate selesai

Backlog dianggap selesai hanya jika:

- [ ] Semua status terbuka memiliki route, test, UI, dan evidence aktual.
- [ ] Tidak ada aksi UI yang memanggil route tanpa controller.
- [ ] Tidak ada branch/ownership bypass.
- [ ] Tidak ada destructive action pada deployment tanpa approval.
- [ ] PostgreSQL dan browser smoke selesai.
- [ ] Dokumen lama ditandai expired dan tidak dipakai sebagai status aktif.
