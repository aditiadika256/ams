# Developer Guide: Backup & Restore

## Runtime configuration

Set these in the API environment; do not commit real credentials or encryption keys:

| Variable | Purpose |
| --- | --- |
| `DATABASE_BACKUP_CONNECTION` | Laravel database connection to back up; blank uses the default connection. Must use PostgreSQL. |
| `DATABASE_BACKUP_DISK` | Private filesystem disk; defaults to `cloudflare-r2-private`. |
| `DB_BACKUP_ENCRYPTION_KEY` | Base64-encoded random 32-byte Sodium secretstream key. |
| `DATABASE_BACKUP_PG_DUMP` | `pg_dump` executable name or absolute path. |
| `DATABASE_BACKUP_PG_RESTORE` | `pg_restore` executable name or absolute path. |
| `DATABASE_BACKUP_TIMEOUT_SECONDS` | Process timeout; defaults to 3600. |

Generate a key in a trusted environment with:

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Store it in the runtime secret manager and retain a separately protected recovery copy. Losing the key makes existing encrypted archives unrecoverable. Rotate only with a documented migration/re-encryption plan; old archives require their original key.

The default R2 disk uses `CLOUDFLARE_R2_ACCESS_KEY_ID`, `CLOUDFLARE_R2_SECRET_ACCESS_KEY`, `CLOUDFLARE_R2_PRIVATE_BUCKET`, `CLOUDFLARE_R2_ENDPOINT`, and the region/path-style options from `config/filesystems.php`. Restrict the bucket to private access. Install PostgreSQL client binaries compatible with the server and grant the API database account only the permissions required by `pg_dump`/`pg_restore`.

Run the metadata migration through the normal deployment process. Do not run backup or restore against a production database as a test.

## Implementation and safety

- `DatabaseBackupService` owns archive creation, storage read-back verification, deletion, download verification, pre-restore snapshots, transactional restore, and audit records.
- `DatabaseBackupCipher` uses Sodium secretstream; `DatabaseBackupProcessRunner` passes arguments without shell interpolation and places the database password only in `PGPASSWORD`.
- Database metadata and maintenance logs are excluded from dump/restore so local index and audit records survive.
- Only generated custom PostgreSQL archives with status `verified` are actionable.
- Spreadsheet endpoints use strict per-entity permissions, fixed CSV headers, a 5 MB/5,000-row cap, preview HMAC, source snapshot checks, and an allowlist of editable fields. Audit records omit PII and file content.
- Exports are streamed and formula-like text cells are neutralized. Imports never create/delete rows or change user credentials/access.
- The frontend is a client of the API; route middleware and controller/FormRequest authorization remain the security boundary.

## Recovery and verification

Restore is issued with `pg_restore --single-transaction --exit-on-error` after a verified `pre_restore` archive exists. On failure, the transaction aborts and the API returns a generic error; internal command/storage exceptions are logged server-side. The operator should inspect server logs, retain the pre-restore archive, and use an isolated PostgreSQL recovery procedure before authorizing another attempt.

Focused local verification:

```bash
cd apps/api
composer test -- tests/Feature/DatabaseBackupTest.php tests/Feature/DatabaseBackupCipherTest.php tests/Feature/DatabaseSpreadsheetTest.php tests/Feature/DatabaseManagerTest.php

cd ../web
npm run test:program-contract
./node_modules/.bin/tsc --noEmit
```

SQLite/mocked process tests validate endpoint behavior, encryption integrity, and error handling; they do not prove a real PostgreSQL restore, R2 access policy, deployment configuration, or disaster-recovery readiness. Those require an isolated PostgreSQL/R2 test environment and an approved operational runbook.
