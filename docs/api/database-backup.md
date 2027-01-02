# API: Backup & Restore Database

Base path: `/api/v1/admin/database`

All routes require Sanctum authentication. Archive operations require the named `database-backup.*` permission; `manage_global_settings` is an override. CSV routes additionally check `manage_users_global` for Users or `manage_branches` for Branches.

## Backup index and operations

| Method and path | Permission | Purpose |
| --- | --- | --- |
| `GET /backups` | `database-backup.view` | Return configured driver, last 100 backup records, and last 50 operation log entries. |
| `POST /backups` | `database-backup.create` | Create, encrypt, persist, and verify a PostgreSQL archive. |
| `GET /backups/{backup}/download` | `database-backup.download` | Verify stored size and SHA-256, then stream the private encrypted archive. |
| `POST /backups/{backup}/restore` | `database-backup.restore` | Create a verified pre-restore snapshot, then restore in one PostgreSQL transaction. |
| `DELETE /backups/{backup}` | `database-backup.delete` | Delete the archive while retaining the index and audit log. |

Creation requires an explicit confirmation:

```json
{ "confirmation": "CREATE BACKUP" }
```

Restore requires the selected record ID:

```json
{ "confirmation": "RESTORE 42" }
```

Delete requires:

```json
{ "confirmation": "DELETE 42" }
```

The index record includes `id`, `type`, `status`, `file_name`, `database_driver`, `size_bytes`, `sha256`, `verified_at`, `deleted_at`, `created_at`, `created_by`, and `source_backup_id`. Only `verified` records can be downloaded or restored. Successful restore responses include both `backup_id` and `recovery_backup_id`.

## Spreadsheet transfer

| Method and path | Permission | Purpose |
| --- | --- | --- |
| `GET /spreadsheets/{entity}/export` | Users/Branches permission | Download the current entity as UTF-8 CSV. |
| `POST /spreadsheets/{entity}/preview` | Users/Branches permission | Validate one CSV (multipart `file`) and show a bounded preview. |
| `POST /spreadsheets/{entity}/apply` | Users/Branches permission | Revalidate and apply the exact previewed file. |

`entity` is exactly `users` or `branches`. Uploads are CSV/TXT only, max 5 MB and 5,000 data rows. The expected CSV columns are:

- `users`: `id,email,name`. IDs and email addresses are identity checks; only `name` can change.
- `branches`: `id,code,name,address,phone,email,is_active`. IDs and branch codes are identity checks; the remaining listed fields are editable.

Preview returns `file_sha256`, an HMAC `preview_token`, `total_rows`, `valid_rows`, `error_count`, at most 100 validation errors, and at most 25 preview rows. Apply submits the same multipart file plus `file_sha256`, `preview_token`, and `confirmation=APPLY IMPORT`. It returns `409` if the file or source snapshot has changed, and `422` if validation errors remain.

No spreadsheet endpoint creates or deletes Users or Branches. User password, PIN, role, token, and email cannot be changed through this transfer. Audit events record entity and counts, not CSV contents or personal data.

## Operational responses

- `403`: missing permission.
- `409`: concurrent operation or changed source/file after preview.
- `422`: unsupported database driver, unverified backup, or invalid CSV.
- `500`: operation failed; internal process/storage details remain in server logs.
- `503`: backup encryption key is missing or invalid.

See the [user guide](../user-guide/database-backup-restore.md) and [developer guide](../dev-guide/database-backup-restore.md) for setup and recovery limitations.
