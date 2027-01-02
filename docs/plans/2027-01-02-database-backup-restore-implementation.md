# Database Backup & Restore Implementation Plan

> **For Claude:** Implement this plan task-by-task with TDD; do not commit unless requested.

**Goal:** Build an admin Backup & Restore page with verified encrypted PostgreSQL backups, recoverable restore, and controlled Excel-compatible CSV transfer for users and branches.

**Architecture:** Keep database archives separate from the editable spreadsheet workflow. Store encrypted PostgreSQL custom dumps and their verified metadata on the configured private R2 disk; preserve audit/index rows after an archive is manually deleted. Stream CSV exports and validate/import only allowlisted Users and Branches fields, with a preview before applying any changes.

**Tech Stack:** Laravel 11, PostgreSQL `pg_dump`/`pg_restore`, PHP Sodium secretstream, Laravel private S3-compatible filesystem, Pest, Next.js/React, TypeScript, Excel-compatible UTF-8 CSV.

---

### Task 1: Database backup metadata and secured API — implemented locally

**Files:**
- Create: `apps/api/database/migrations/*_create_database_backups_table.php`
- Create: `apps/api/app/Models/DatabaseBackup.php`
- Create: `apps/api/app/Domain/System/DatabaseBackupService.php`
- Modify: `apps/api/app/Domain/System/DatabaseManagerController.php`
- Modify: `apps/api/routes/api.php`
- Modify: `apps/api/database/seeders/RolesSeeder.php`
- Test: `apps/api/tests/Feature/DatabaseBackupTest.php`

**Steps:** Add a reversible metadata migration and authorization-first API tests. Implement PostgreSQL-only archive creation with process arguments (no shell interpolation), private R2 persistence, dedicated encryption key, SHA-256, read-back/size verification, decryption and `pg_restore --list` validation. Add list/download/manual-delete and restore endpoints; restore only verified application-generated archives, create and verify a pre-restore snapshot, require explicit confirmation, and run a single-transaction restore. Retain metadata and audit history after deletion. Reject unsupported drivers, missing keys, and missing storage/tooling explicitly.

**Verify:** Focused backup and cipher feature tests pass locally with SQLite and mocked process runners. PostgreSQL/R2 remain unverified.

### Task 2: Validated Users and Branches CSV transfer — implemented locally

**Files:**
- Create: `apps/api/app/Domain/System/DatabaseSpreadsheetService.php`
- Create: `apps/api/app/Http/Requests/Admin/*DatabaseSpreadsheet*.php`
- Modify: `apps/api/app/Domain/System/DatabaseBackupController.php`
- Modify: `apps/api/routes/api.php`
- Modify: `apps/api/database/seeders/RolesSeeder.php`
- Test: `apps/api/tests/Feature/DatabaseSpreadsheetTest.php`

**Steps:** Add CSV template/export and upload-preview/apply endpoints. Use stable user IDs plus email verification and branch codes; expose only approved fields. User imports update existing users only and never accept credentials, roles, PINs, or tokens. Branch import validates unique codes and references and does not delete rows; deactivation is explicit. Validate file type/size, exact headers, row limits, duplicate identifiers, and every row before applying a transaction. Record actor, counts, and outcomes without storing PII or file contents in logs.

**Verify:** Focused import/export tests pass locally, including authorization, allowlisted columns, formula-safe export, and rejecting a changed file after preview.

### Task 3: Admin UI and typed API client — implemented locally

**Files:**
- Modify: `apps/api/database/seeders/MenuSeeder.php`
- Modify: `apps/web/src/components/admin/layout/AdminLayout.tsx`
- Create: `apps/web/src/components/admin/views/DatabaseBackup/view.tsx`
- Modify: `apps/web/src/lib/api.ts`
- Modify: `apps/web/tests/program-contract.test.mjs`

**Steps:** Rename the menu to “Backup & Restore”, map the view, and enforce view/create/download/delete/restore and spreadsheet permissions in the UI and API. Add a backup index with verification badge, size and checksum; direct authenticated download; manual deletion; import preview/results; explicit confirmation before creating a backup or restoring. Keep restore disabled for unverified archives and show the retained pre-restore point.

**Verify:** Frontend contract suite and TypeScript validation pass locally; TypeScript reused the existing workspace dependencies without adding packages or lockfiles. No deployment/browser smoke is included.

### Task 4: API contract, user guidance, and backlog — implemented locally

**Files:**
- Modify: `apps/api/storage/api-docs/api-docs.json`
- Modify: `docs/api/database-manager.md`
- Create: `docs/api/database-backup.md`
- Create: `docs/user-guide/database-backup-restore.md`
- Create: `docs/dev-guide/database-backup-restore.md`
- Modify: `docs/plans/PRD-ams-admin-menus.md`
- Modify: `docs/plans/TODO-ams-admin-menus.md`
- Modify: `docs/to-do-list-31des.md`

**Steps:** Document setup requirements, permissions, endpoint shapes, CSV columns, key/storage configuration, validation states, recovery procedure, and PostgreSQL tooling. Mark only locally implemented and locally tested behavior complete; deployment verification remains open.

**Verify:** OpenAPI JSON regenerated and parses with all seven backup/spreadsheet paths; focused API tests, frontend contracts, TypeScript, Pint, and `git diff --check` pass. Tests are local-only; do not test against deployment or a live database.
