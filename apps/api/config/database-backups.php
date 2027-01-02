<?php

return [
    'connection' => env('DATABASE_BACKUP_CONNECTION'),
    'disk' => env('DATABASE_BACKUP_DISK', 'cloudflare-r2-private'),
    'encryption_key' => env('DB_BACKUP_ENCRYPTION_KEY'),
    'pg_dump_binary' => env('DATABASE_BACKUP_PG_DUMP', 'pg_dump'),
    'pg_restore_binary' => env('DATABASE_BACKUP_PG_RESTORE', 'pg_restore'),
    'timeout_seconds' => (int) env('DATABASE_BACKUP_TIMEOUT_SECONDS', 3600),
];
