# Developer Guide: Data Manager
# Arkanin Management System (AMS)

## API and authorization

- `GET /api/v1/admin/database/metrics` requires `database-manager.view` or `database-manager.execute`; `manage_global_settings` remains an override.
- `POST /api/v1/admin/database/execute` requires `database-manager.execute` or `manage_global_settings`.
- Actions are allowlisted in `DatabaseManagerController`; clients cannot supply table names or SQL.

## Metrics

`DatabaseManagerService::metrics()` probes the configured connection and returns latency and recent audit records. PostgreSQL table estimates and relation sizes come from `pg_stat_user_tables`, `pg_class`, and `pg_total_relation_size` for the active schema. These are catalog estimates, not exact counts. Other drivers retain metrics for the fixed core-table list and do not support PostgreSQL maintenance actions.

## Maintenance safety

- `clear_cache` rotates the menu, program-catalog, and mentor cache versions and forgets the active theme cache. It deliberately does not flush the shared cache store, so authentication tokens and unrelated applications' keys remain untouched.
- `reindex_transactions` runs `REINDEX TABLE CONCURRENTLY "wallet_transactions"`; `vacuum_analyze` runs `VACUUM (ANALYZE) "wallet_transactions"`. Both are PostgreSQL-only, use fixed identifiers, and run outside a transaction.
- A cache-backed lock rejects simultaneous Data Manager actions, and a PostgreSQL session-level advisory lock serializes long PostgreSQL maintenance without expiring mid-operation. Each accepted action records actor, duration, status, and a sanitized result in `database_maintenance_logs`; internal exception details go to the server log.
- Backup and restore use a separate module; see the [Backup & Restore developer guide](./database-backup-restore.md).

The focused feature tests run with:

```bash
cd apps/api
composer test -- tests/Feature/DatabaseManagerTest.php
```
