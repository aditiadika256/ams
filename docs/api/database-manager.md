# Dokumentasi API: Data Manager
# Arkanin Management System (AMS)

Base path: `/api/v1/admin/database`

## Otorisasi

- Autentikasi menggunakan Sanctum.
- `GET /metrics` memerlukan `database-manager.view` atau `database-manager.execute`.
- `POST /execute` memerlukan `database-manager.execute`.
- `manage_global_settings` tetap menjadi izin global untuk kedua endpoint.

## `GET /metrics`

Mengembalikan driver, hasil pemeriksaan koneksi, statistik tabel, dukungan maintenance, dan sepuluh log terbaru.

Contoh bentuk response:

```json
{
  "success": true,
  "message": "Database metrics retrieved successfully",
  "data": {
    "engine": "PostgreSQL",
    "connection": { "status": "connected", "latency_ms": 3 },
    "maintenance_supported": true,
    "tables": [
      {
        "table_name": "wallet_transactions",
        "row_count": 1200,
        "row_count_estimated": true,
        "size_bytes": 196608,
        "changes_since_analyze": 14,
        "last_analyzed_at": "2027-01-02T01:00:00.000000Z",
        "status": "AVAILABLE"
      }
    ],
    "recent_logs": [],
    "timestamp": "2027-01-02T10:00:00+08:00"
  }
}
```

PostgreSQL mengembalikan tabel pada schema aktif dan estimasi katalog, bukan `COUNT(*)` yang memindai tabel. Driver selain PostgreSQL mengembalikan statistik tabel inti yang tersedia; `maintenance_supported` bernilai `false`.

## `POST /execute`

Request body hanya menerima salah satu aksi berikut; kolom tabel dan SQL tidak diterima dari klien:

```json
{ "action": "reindex_transactions" }
```

- `clear_cache`: invalidate cache menu, katalog program, daftar mentor, dan tema; tidak melakukan flush seluruh cache store.
- `reindex_transactions`: `REINDEX TABLE CONCURRENTLY` pada `wallet_transactions` (PostgreSQL saja).
- `vacuum_analyze`: `VACUUM (ANALYZE)` pada `wallet_transactions` (PostgreSQL saja).

Status response: `200` jika berhasil, `409` jika aksi lain sedang berjalan, `422` jika aksi PostgreSQL dipanggil pada driver lain, dan `500` jika aksi gagal. Setiap aksi yang diterima dicatat pada `database_maintenance_logs`; error internal tidak dikirimkan ke client.

Backup, snapshot, dan restore dikelola terpisah pada endpoint [Backup & Restore](./database-backup.md).
