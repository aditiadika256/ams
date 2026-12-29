# Developer Guide — Participant Rules

## Data model

- `participant_rules` menyimpan satu `max_group_size` per `program_batch_id`.
- `cohort_groups` menyimpan nama grup dan satu `leader_program_access_id` opsional.
- `cohort_group_members` menghubungkan grup dengan `ProgramAccess`; unique constraint pada `program_access_id` mencegah satu enrollment masuk ke lebih dari satu grup.
- Tabel baru memiliki `row_status`, audit stamps, timestamps, foreign keys, dan index sesuai standar database proyek.

`ProgramBatch` memiliki satu `ParticipantRule`; aturan memiliki banyak `CohortGroup`; grup memiliki banyak membership. Relasi ini tidak mengganti atau mengubah status `ProgramAccess`.

## Validasi dan akses

`ParticipantRuleController` menggunakan route bersarang Program/Batch dan memeriksa scope batch. Penempatan mengunci grup dan akses dalam transaksi, lalu memeriksa bahwa akses:

1. berasal dari Program dan Batch pada route;
2. aktif menurut periode `ProgramAccess::active()`;
3. tidak diarsipkan;
4. belum berada di grup lain; dan
5. masih dalam kuota.

Kelayakan tidak diturunkan dari role akun. `component-participant.manage` mengizinkan pengelolaan; `component-definition.view` hanya mengizinkan pembacaan endpoint roster. `RolesSeeder` memberi permission manage kepada `admin_akademik`.

## Workspace projection

`WorkspaceQuery` memproyeksikan nama grup dan status ketua/anggota lewat subquery, sehingga daftar Workspace tidak menambah round-trip query per enrollment. `WorkspaceAccessResource` hanya mengirim nama grup dan peran milik enrollment tersebut; data anggota lain tidak dikirim. Assignment mentor tetap memakai `SessionMentorAssignment` dan tidak diperluas oleh roster.

## Frontend dan dokumentasi

- Admin view: `admin://view/component-participants`, dipetakan di `AdminLayout`.
- Client API: `apiClient.admin.programs.participants`.
- Endpoint dan payload: [Participant Rules API](../api/participant-rules.md).
- Migration `2026_12_29_000409_create_participant_rule_tables.php` membuat schema; `2026_12_29_000410_rename_participant_menu.php` menyelaraskan label menu yang sudah tersimpan.
- Seeder memberi `component-participant.manage` ke role `admin_akademik`; untuk database yang sudah ada, jalankan prosedur seed role proyek atau berikan permission melalui Role Permission.

Migration belum diterapkan ke database aktif. Jalankan migrasi melalui prosedur deployment normal setelah backup dan persetujuan operasional.
